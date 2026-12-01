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

    /** Return the IDs of the requested documents, plus every filtered
     * document derived from them. With `--same-content`, also include every
     * document with the same content.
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
        while (!empty($dids)) {
            $known = array_keys($dids);
            if ($this->same_content) {
                $result = $this->conf->qe("select paperStorageId from PaperStorage
                    where paperStorageId>1 and paperStorageId?A
                    and (originalStorageId?a
                         or sha1 in (select sha1 from PaperStorage where paperStorageId?a and sha1!=''))",
                    $known, $known, $known);
            } else {
                $result = $this->conf->qe("select paperStorageId from PaperStorage
                    where paperStorageId>1 and paperStorageId?A and originalStorageId?a",
                    $known, $known);
            }
            $n = count($dids);
            while (($row = $result->fetch_row())) {
                $dids[(int) $row[0]] = true;
            }
            Dbl::free($result);
            if (count($dids) === $n) {
                break;
            }
        }
        $dids = array_keys($dids);
        sort($dids);
        return $dids;
    }

    /** @return int */
    function run() {
        $dids = $this->document_ids();
        if (empty($dids)) {
            fwrite(STDERR, "No documents\n");
            return 1;
        }
        if ($this->unblock) {
            $this->conf->qe("update PaperStorage set dflags=dflags&~? where paperStorageId?a", DocumentInfo::DF_BLOCKED, $dids);
        } else {
            $this->conf->qe("update PaperStorage set dflags=dflags|? where paperStorageId?a", DocumentInfo::DF_BLOCKED, $dids);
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
