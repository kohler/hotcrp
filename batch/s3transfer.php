<?php
// s3transfer.php -- HotCRP maintenance script
// Copyright (c) 2006-2024 Eddie Kohler; see LICENSE.

if (realpath($_SERVER["PHP_SELF"]) === __FILE__) {
    require_once(dirname(__DIR__) . "/src/init.php");
    exit(S3Transfer_Batch::make_args($argv)->run());
}

class S3Transfer_Batch {
    /** @var Conf */
    public $conf;
    /** @var bool */
    public $active;
    /** @var bool */
    public $kill;
    /** @var string */
    public $match;
    /** @var bool */
    public $verbose;
    /** @var ?list<int> */
    public $pids;
    /** @var resource */
    public $out = STDOUT;

    function __construct(Conf $conf, $arg) {
        $this->conf = $conf;
        $this->active = isset($arg["active"]);
        $this->kill = isset($arg["kill"]);
        $this->match = $arg["match"] ?? "";
        $this->verbose = isset($arg["V"]);
        if (isset($arg["q"])) {
            $this->pids = (new PaperSearch($conf->root_user(), ["t" => "all", "q" => $arg["q"]]))->paper_ids();
        }
    }

    /** @return int */
    function run() {
        $s3 = $this->conf->s3_client();
        $activedocs = $this->active ? DocumentInfo::active_document_map($this->conf) : null;
        $matcher = $this->match !== "" ? new DocumentHashMatcher($this->match) : null;

        $result = $this->conf->qe_raw("select paperId, paperStorageId, sha1 from PaperStorage where paperStorageId>1");
        $dids = [];
        while (($row = $result->fetch_row())) {
            if ((!$matcher || $matcher->test_hash(HashAnalysis::hash_as_text($row[2])))
                && ($this->pids === null || in_array((int) $row[0], $this->pids)))
                $dids[] = (int) $row[1];
        }
        Dbl::free($result);

        Docstore::$no_touch = true;
        $ijo = $this->conf->sversion >= 335 ? ", infoJsonOverflow" : "";
        $dfo = $this->conf->sversion >= 337 ? ", dflags" : "";
        $failures = 0;
        foreach ($dids as $did) {
            if ($activedocs !== null && !isset($activedocs[$did])) {
                continue;
            }

            $result = $this->conf->qe_raw("select paperStorageId, paperId, timestamp, mimetype,
                compression{$dfo}, sha1, documentType, filename, infoJson{$ijo}, paper
                from PaperStorage where paperStorageId={$did}");
            // blocked documents are transferred too
            $doc = DocumentInfo::fetch($result, $this->conf)->with_override_blocked();
            Dbl::free($result);
            if (!$doc->content_available_locally()) {
                continue;
            }

            $front = "[" . $this->conf->unparse_time_log($doc->timestamp) . "] "
                . $doc->export_filename(null, DocumentInfo::ANY_MEMBER_FILENAME) . " ({$did})";

            $chash = $doc->content_binary_hash($doc->binary_hash());
            if ($chash !== $doc->binary_hash()) {
                $saved = $checked = false;
                error_log("{$front}: S3 upload canceled: data claims checksum {$doc->text_hash()}"
                          . ", has checksum " . HashAnalysis::hash_as_text($chash));
            } else {
                // explicit user data: upload now, never via the work queue
                $saved = $checked = $doc->check_s3();
                if (!$saved) {
                    $saved = $doc->store_s3($doc->s3_user_data()) > 0;
                }
                if (!$saved) {
                    usleep(500000);
                    $saved = $doc->store_s3($doc->s3_user_data()) > 0;
                }
            }

            if ($checked) {
                if ($this->verbose) {
                    fwrite($this->out, "{$front}: " . $s3->arn($doc->s3_key()) . " exists\n");
                }
            } else if ($saved) {
                fwrite($this->out, "{$front}: " . $s3->arn($doc->s3_key()) . " saved\n");
            } else {
                fwrite($this->out, "{$front}: SAVE FAILED\n");
                ++$failures;
            }
            if ($saved && $this->kill) {
                $this->conf->qe_raw("update PaperStorage set paper=null where paperStorageId={$did}");
            }
        }
        if ($failures) {
            fwrite(STDERR, "Failed to save " . plural($failures, "document") . ".\n");
            return 1;
        } else {
            return 0;
        }
    }

    /** @param list<string> $argv
     * @return S3Transfer_Batch */
    static function make_args($argv) {
        $arg = (new Getopt)->long(
            "help,h !",
            "name:,n: !",
            "config: !",
            "active,a Only transfer active documents (current versions)",
            "kill,k Remove transferred documents from database",
            "match:,m: =MATCH Transfer documents matching MATCH",
            "q:,query: =SEARCH Check papers matching SEARCH",
            "V,verbose Be verbose"
        )->description("Transfer submissions from local HotCRP storage to S3.
Usage: php batch/s3transfer.php [--active] [--kill] [-m MATCH]")
         ->helpopt("help")
         ->maxarg(0)
         ->parse($argv);

        $conf = initialize_conf($arg["config"] ?? null, $arg["name"] ?? null);
        if (!$conf->s3_client()) {
            throw new ErrorException("S3 is not configured for this conference");
        }
        return new S3Transfer_Batch($conf, $arg);
    }
}
