<?php
// blockdoc.php -- HotCRP maintenance script
// Copyright (c) 2026 Eddie Kohler; see LICENSE.

if (realpath($_SERVER["PHP_SELF"]) === __FILE__) {
    require_once(dirname(__DIR__) . "/src/init.php");
    exit(BlockDoc_Batch::make_args($argv)->run());
}

class BlockDoc_Batch {
    /** @var Conf */
    public $conf;
    /** @var Contact */
    public $user;
    /** @var string */
    public $q;
    /** @var list<int> */
    public $dids = [];
    /** @var bool */
    public $same_content;
    /** @var bool */
    public $unblock;
    /** @var bool */
    public $quiet;

    function __construct(Contact $user, $arg) {
        $this->conf = $user->conf;
        $this->user = $user;
        $this->q = join(" ", $arg["_"] ?? []);
        foreach ($arg["d"] ?? [] as $d) {
            if (!ctype_digit($d) || ($did = intval($d)) <= 1) {
                throw new CommandLineException("`{$d}`: Invalid document ID");
            }
            $this->dids[] = $did;
        }
        if ($this->q === "" && empty($this->dids)) {
            throw new CommandLineException("Nothing to do");
        }
        $this->same_content = isset($arg["same-content"]);
        $this->unblock = isset($arg["unblock"]);
        $this->quiet = isset($arg["quiet"]);
        if ($this->conf->sversion < 337) {
            throw new CommandLineException("Database schema too old");
        }
    }

    /** Return the IDs of the requested documents.
     * @return list<int> */
    function document_ids() {
        $dids = [];
        if ($this->q !== "") {
            $search = new PaperSearch($this->user, ["t" => "all", "q" => $this->q]);
            $pids = $search->paper_ids();
            if ($search->has_problem()) {
                fwrite(STDERR, $search->full_feedback_text());
            }
            if (empty($pids)) {
                throw new CommandLineException("No matching submissions");
            }
            $result = $this->conf->qe("select paperStorageId from PaperStorage where paperId?a and paperStorageId>1", $pids);
            while (($row = $result->fetch_row())) {
                $dids[(int) $row[0]] = true;
            }
            Dbl::free($result);
        }
        if (!empty($this->dids)) {
            $result = $this->conf->qe("select paperStorageId from PaperStorage where paperStorageId?a", $this->dids);
            while (($row = $result->fetch_row())) {
                $dids[(int) $row[0]] = true;
            }
            Dbl::free($result);
            foreach ($this->dids as $did) {
                if (!isset($dids[$did])) {
                    throw new CommandLineException("Document {$did} not found");
                }
            }
        }
        return array_keys($dids);
    }

    /** Return the IDs of the documents related to `$dids` that are not in
     * `$known`. These are the filtered documents derived from `$dids`, plus,
     * with `--same-content`, every document with the same content.
     * @param list<int> $dids
     * @param list<int> $known
     * @return list<int> */
    private function related_document_ids($dids, $known) {
        $qf = "originalStorageId?a or paperStorageId in (select outDocId from FilteredDocument where inDocId?a)";
        $qv = [$known, $dids, $dids];
        if ($this->same_content) {
            $qf .= " or sha1 in (select sha1 from PaperStorage where paperStorageId?a and sha1!='')";
            $qv[] = $dids;
        }
        $result = $this->conf->qe_apply("select paperStorageId from PaperStorage
            where paperStorageId>1 and paperStorageId?A and ({$qf})", $qv);
        $rdids = [];
        while (($row = $result->fetch_row())) {
            $rdids[] = (int) $row[0];
        }
        Dbl::free($result);
        return $rdids;
    }

    /** @return int */
    function run() {
        $next = $this->document_ids();
        if (empty($next)) {
            fwrite(STDERR, "No documents\n");
            return 1;
        }
        // Block each document before looking for its filtered documents. A
        // blocked document gains no filtered documents, so none are missed.
        $dids = [];
        while (!empty($next)) {
            if ($this->unblock) {
                $this->conf->qe("update PaperStorage set dflags=dflags&~? where paperStorageId?a", DocumentInfo::DF_BLOCKED, $next);
            } else {
                $this->conf->qe("update PaperStorage set dflags=dflags|? where paperStorageId?a", DocumentInfo::DF_BLOCKED, $next);
            }
            array_push($dids, ...$next);
            $next = $this->related_document_ids($next, $dids);
        }
        $verb = $this->unblock ? "unblocked" : "blocked";
        $result = $this->conf->qe("select " . $this->conf->document_query_fields() . " from PaperStorage where paperStorageId?a order by paperId, paperStorageId", $dids);
        while (($doc = DocumentInfo::fetch($result, $this->conf))) {
            $this->conf->log_for($this->user, null, "Document {$doc->paperStorageId} {$verb}", $doc->paperId);
            if (!$this->quiet) {
                fwrite(STDOUT, ucfirst($verb) . " #{$doc->paperId} document {$doc->paperStorageId}: {$doc->export_filename()}\n");
            }
        }
        Dbl::free($result);
        return 0;
    }

    /** @param list<string> $argv
     * @return BlockDoc_Batch */
    static function make_args($argv) {
        $arg = (new Getopt)->long(
            "name:,n: !",
            "config: !",
            "help,h !",
            "d[],doc[] =DOCID Select document DOCID",
            "same-content,s Also select other documents with the same content",
            "unblock,u Unblock documents instead of blocking them",
            "quiet,q Do not list affected documents"
        )->description("Block or unblock documents. Blocked documents cannot be downloaded.
Selects all documents for the submissions matching SEARCH, plus any documents
given with `-d`. Also affects filtered documents derived from the selected
documents.
Usage: php batch/blockdoc.php [-n CONFID|--config CONFIG] [-u] [-s] [-d DOCID]... [SEARCH...]")
         ->helpopt("help")
         ->parse($argv);

        $conf = initialize_conf($arg["config"] ?? null, $arg["name"] ?? null);
        return new BlockDoc_Batch($conf->root_user(), $arg);
    }
}
