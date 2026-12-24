<?php
// t_blockeddocuments.php -- HotCRP tests
// Copyright (c) 2026 Eddie Kohler; see LICENSE.

class BlockedDocuments_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
    }

    /** @param int $pid
     * @param string $content
     * @return DocumentInfo */
    private function save_submission($pid, $content) {
        $doc = DocumentInfo::make_content($this->conf, $content, "application/pdf")
            ->set_paper_id($pid)
            ->set_document_type(DTYPE_SUBMISSION);
        xassert($doc->save());
        $this->conf->qe("update Paper set paperStorageId=?, finalPaperStorageId=0, size=?, sha1=?, mimetype=? where paperId=?",
            $doc->paperStorageId, $doc->size(), $doc->binary_hash(), $doc->mimetype, $pid);
        return $doc;
    }

    /** @param array<string,mixed> $arg */
    private function run_blockdoc($arg) {
        $arg["quiet"] = true;
        xassert_eqq((new BlockDoc_Batch($this->conf->root_user(), $arg))->run(), 0);
    }

    /** @return Downloader */
    private function make_dopt() {
        $qreq = new Qrequest("GET", []);
        $qreq->set_user($this->u_chair);
        $dopt = (new Downloader)->parse_qreq($qreq);
        $dopt->no_accel = true;
        return $dopt;
    }

    /** @param int $pid
     * @param int $since_logid
     * @return list<string> */
    private function log_actions($pid, $since_logid) {
        return Dbl::fetch_first_columns($this->conf->dblink, "select action from ActionLog where paperId=? and logId>? order by logId", $pid, $since_logid);
    }

    /** @return int */
    private function max_logid() {
        return Dbl::fetch_ivalue($this->conf->dblink, "select coalesce(max(logId),0) from ActionLog");
    }

    function test_block() {
        $logid = $this->max_logid();
        $content = "%PDF-1.4\n" . str_repeat("blocked contents\n", 100);
        $d4 = $this->save_submission(4, $content);
        $d5 = $this->save_submission(5, $content);
        $d6 = $this->save_submission(6, "%PDF-1.4\n" . str_repeat("other contents\n", 100));
        xassert_neqq($d4->paperStorageId, $d5->paperStorageId);

        // by default, documents with the same content are not blocked
        $this->run_blockdoc(["_" => ["4"]]);
        $dflags = Dbl::fetch_iimap($this->conf->dblink, "select paperStorageId, dflags from PaperStorage where paperStorageId?a", [$d4->paperStorageId, $d5->paperStorageId]);
        xassert_eqq($dflags[$d4->paperStorageId], DocumentInfo::DF_BLOCKED);
        xassert_eqq($dflags[$d5->paperStorageId], 0);
        xassert_in_eqq("Document {$d4->paperStorageId} blocked", $this->log_actions(4, $logid));
        xassert_eqq($this->log_actions(5, $logid), []);

        // with `--same-content`, they are
        $this->run_blockdoc(["_" => ["4"], "same-content" => false]);
        $dflags = Dbl::fetch_iimap($this->conf->dblink, "select paperStorageId, dflags from PaperStorage where paperStorageId?a", [$d4->paperStorageId, $d5->paperStorageId, $d6->paperStorageId]);
        xassert_eqq($dflags[$d4->paperStorageId], DocumentInfo::DF_BLOCKED);
        xassert_eqq($dflags[$d5->paperStorageId], DocumentInfo::DF_BLOCKED);
        xassert_eqq($dflags[$d6->paperStorageId], 0);
    }

    function test_blocked_document() {
        $prow = $this->conf->checked_paper_by_id(4);
        $doc = $prow->document(DTYPE_SUBMISSION, 0, true);
        xassert(!$doc->is_stub());
        xassert($doc->is_blocked());
        xassert_eqq($doc->content(), false);
        xassert_eqq($doc->content_file(), null);
        xassert(!$doc->prepare_download($this->make_dopt()));

        // an overriding copy allows access; the original stays blocked
        $odoc = $doc->with_override_blocked();
        xassert(!$odoc->is_blocked());
        xassert_eqq($odoc->content(), "%PDF-1.4\n" . str_repeat("blocked contents\n", 100));
        xassert($odoc->prepare_download($this->make_dopt()));
        xassert($doc->is_blocked());
        xassert(!$doc->prepare_download($this->make_dopt()));

        // stub documents look up their flags
        $prow = $this->conf->checked_paper_by_id(5);
        $doc = $prow->document(DTYPE_SUBMISSION);
        xassert($doc->is_stub());
        xassert($doc->is_blocked());
        xassert(!$doc->prepare_download($this->make_dopt()));

        $prow = $this->conf->checked_paper_by_id(6);
        $doc = $prow->document(DTYPE_SUBMISSION);
        xassert(!$doc->is_blocked());
        xassert($doc->prepare_download($this->make_dopt()));
    }

    function test_blocked_document_api() {
        $jr = call_api_result("document", $this->u_chair, ["p" => "4"]);
        xassert($jr instanceof JsonResult);
        xassert_eqq($jr->status, 403);
        $jr = call_api_result("document", $this->u_chair, ["p" => "6"]);
        xassert($jr instanceof Downloader);
    }

    function test_blocked_document_set() {
        $docset = new DocumentInfoSet("papers.zip");
        foreach ($this->u_chair->paper_set(["paperId" => [4, 6]]) as $prow) {
            $doc = $prow->document(DTYPE_SUBMISSION);
            $docset->add_as($doc, $doc->export_filename());
        }
        xassert(!$docset->prepare_download($this->make_dopt()));
        xassert_eqq($docset->make_zip_document(), null);
    }

    function test_blocked_document_list_action() {
        $qreq = TestQreq::get(["p" => "4 5 6"]);
        $ssel = SearchSelection::make_papers($qreq, $this->u_chair);
        $la = ListAction::lookup("get/paper", $this->u_chair, $qreq, $ssel);
        xassert($la instanceof ListAction);
        $dopt = $la->run($this->u_chair, $qreq, $ssel);
        // warnings about blocked documents make this a zip
        xassert($dopt instanceof Downloader);
        $zip = $dopt->content_string();
        xassert(str_starts_with($zip, "PK"));
        xassert_str_contains($zip, "paper6.pdf");
        xassert(!str_contains($zip, "paper4.pdf"));
        xassert(!str_contains($zip, "paper5.pdf"));

        $qreq = TestQreq::get(["p" => "4 5"]);
        $ssel = SearchSelection::make_papers($qreq, $this->u_chair);
        $la = ListAction::lookup("get/paper", $this->u_chair, $qreq, $ssel);
        $jr = $la->run($this->u_chair, $qreq, $ssel);
        xassert($jr instanceof JsonResult);
        xassert_str_contains(json_encode($jr->content), "unavailable");
    }

    function test_blocked_document_jsonattach() {
        $qreq = TestQreq::get(["p" => "4 6"]);
        $ssel = SearchSelection::make_papers($qreq, $this->u_chair);
        $la = ListAction::lookup("get/jsonattach", $this->u_chair, $qreq, $ssel);
        xassert($la instanceof ListAction);
        $dopt = $la->run($this->u_chair, $qreq, $ssel);
        xassert($dopt instanceof Downloader);
        $zc = self::zip_contents($dopt->content_string());
        $pfx = $this->conf->download_prefix;
        xassert(isset($zc["{$pfx}paper6.pdf"]));
        xassert(!isset($zc["{$pfx}paper4.pdf"]));
        // the missing document is reported
        xassert_str_contains($zc["README-warnings.txt"] ?? "", "{$pfx}paper4.pdf: Document unavailable");
    }

    /** @param string $zipdata
     * @return array<string,string> */
    static private function zip_contents($zipdata) {
        $fn = tempnam(sys_get_temp_dir(), "hctz");
        file_put_contents($fn, $zipdata);
        $zip = new ZipArchive;
        xassert_eqq($zip->open($fn), true);
        $zc = [];
        for ($i = 0; $i !== $zip->numFiles; ++$i) {
            $zc[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($fn);
        return $zc;
    }

    function test_blocked_document_export_content() {
        $pex = (new PaperExport($this->u_chair))->set_include_document_content(true);
        $pj6 = $pex->paper_json(6);
        xassert_eqq(base64_decode($pj6->submission->content_base64 ?? ""), "%PDF-1.4\n" . str_repeat("other contents\n", 100));
        xassert_eqq($pex->message_list(), []);

        // a blocked document's content is omitted, and the omission reported
        $pj4 = $pex->paper_json(4);
        xassert(isset($pj4->submission->hash));
        xassert(!isset($pj4->submission->content_base64));
        $ml = $pex->message_list();
        xassert_eqq(count($ml), 1);
        xassert_eqq($ml[0]->message, "<0>Document unavailable");
        xassert_str_contains($ml[0]->landmark ?? "", "paper4.pdf");
    }

    function test_reupload_blocked_content() {
        $prow = $this->conf->checked_paper_by_id(4);
        $bdoc = $prow->document(DTYPE_SUBMISSION, 0, true);
        xassert($bdoc->is_blocked());
        $doc = DocumentInfo::make_content($this->conf, "%PDF-1.4\n" . str_repeat("blocked contents\n", 100), "application/pdf")
            ->set_paper_id(4)
            ->set_document_type(DTYPE_SUBMISSION);
        xassert($doc->save());
        xassert_eqq($doc->paperStorageId, $bdoc->paperStorageId);
        xassert($doc->is_blocked());
        xassert_eqq($doc->content(), false);
    }

    /** @param callable():void $f */
    private function with_offline_s3($f) {
        $old_clients = $this->conf->opt("s3Clients");
        S3_Tester::install($this->conf, S3_Tester::make_offline());
        $this->conf->refresh_settings();
        Offline_S3Result::$requests = [];
        Offline_S3Result::$responder = function ($method, $skey) {
            return $method === "PUT" ? null : [404, [], ""];
        };
        try {
            $f();
        } finally {
            Offline_S3Result::$responder = null;
            $this->conf->set_opt("s3Clients", $old_clients);
            $this->conf->refresh_settings();
        }
    }

    /** @return list<string|false> */
    private function s3_put_contents() {
        $puts = [];
        foreach (Offline_S3Result::$requests as $req) {
            if ($req[0] === "PUT")
                $puts[] = $req[2];
        }
        return $puts;
    }

    function test_blocked_document_store_s3() {
        $this->with_offline_s3(function () {
            $doc = $this->conf->checked_paper_by_id(4)->document(DTYPE_SUBMISSION, 0, true);
            xassert($doc->is_blocked());
            xassert_lt($doc->store_s3(), 0);
            xassert_eqq($this->s3_put_contents(), []);
        });
    }

    function test_s3transfer_blocked() {
        $content = "%PDF-1.4\n" . str_repeat("blocked contents\n", 100);
        $this->with_offline_s3(function () use ($content) {
            $s3t = new S3Transfer_Batch($this->conf, ["q" => "4"]);
            $s3t->out = fopen("php://memory", "w+");
            xassert_eqq($s3t->run(), 0);
            $puts = $this->s3_put_contents();
            xassert_in_eqq($content, $puts);
            xassert_not_in_eqq(false, $puts);
            xassert_not_in_eqq("", $puts);
        });
        // the document is still blocked
        $doc = $this->conf->checked_paper_by_id(4)->document(DTYPE_SUBMISSION, 0, true);
        xassert($doc->is_blocked());
    }

    function test_unblock() {
        $logid = $this->max_logid();
        $this->run_blockdoc(["_" => ["4"], "same-content" => false, "unblock" => false]);
        $prow = $this->conf->checked_paper_by_id(5);
        $doc = $prow->document(DTYPE_SUBMISSION);
        xassert(!$doc->is_blocked());
        xassert($doc->prepare_download($this->make_dopt()));
        xassert_eqq(Dbl::fetch_ivalue($this->conf->dblink, "select count(*) from PaperStorage where (dflags&?)!=0", DocumentInfo::DF_BLOCKED), 0);
        xassert_in_eqq("Document {$doc->paperStorageId} unblocked", $this->log_actions(5, $logid));

        // block a single document by ID; filtered documents derived from it
        // are blocked too
        $did = $this->conf->checked_paper_by_id(6)->paperStorageId;
        $fdoc = DocumentInfo::make_content($this->conf, "%PDF-1.4\nfiltered\n", "application/pdf")
            ->set_paper_id(6)
            ->set_document_type(DTYPE_SUBMISSION);
        $fdoc->filterType = 1;
        $fdoc->originalStorageId = $did;
        $fdoc->inactive = 1;
        xassert($fdoc->save());
        $this->run_blockdoc(["d" => [(string) $did]]);
        xassert_eqq(Dbl::fetch_first_columns($this->conf->dblink, "select paperStorageId from PaperStorage where (dflags&?)!=0 order by paperStorageId", DocumentInfo::DF_BLOCKED), [(string) $did, (string) $fdoc->paperStorageId]);
        $this->run_blockdoc(["d" => [(string) $did], "unblock" => false]);
        xassert_eqq(Dbl::fetch_ivalue($this->conf->dblink, "select count(*) from PaperStorage where (dflags&?)!=0", DocumentInfo::DF_BLOCKED), 0);
    }

    /** @return list<int> */
    private function blocked_ids() {
        $ids = Dbl::fetch_first_columns($this->conf->dblink, "select paperStorageId from PaperStorage where (dflags&?)!=0 order by paperStorageId", DocumentInfo::DF_BLOCKED);
        return array_map("intval", $ids);
    }

    /** @param int $did
     * @return list<int> */
    private function filtered_ids($did) {
        $ids = Dbl::fetch_first_columns($this->conf->dblink, "select paperStorageId from PaperStorage where originalStorageId=? order by paperStorageId", $did);
        return array_map("intval", $ids);
    }

    function test_block_filtered_documents() {
        $ff = new FileFilter;
        $ff->id = 1;
        $ff->name = "testfilter";
        $doc = $this->conf->checked_paper_by_id(6)->document(DTYPE_SUBMISSION, 0, true);
        $did = $doc->paperStorageId;
        xassert(!$doc->is_blocked());

        // filtered documents can be stored while their original is unblocked
        $fdoc1 = $doc->make_filtered($ff)->set_simple_content("%PDF-1.4\nfiltered 1\n")->analyze_content();
        xassert(!$fdoc1->is_blocked());
        xassert($fdoc1->save());
        xassert_eqq($fdoc1->originalStorageId, $did);
        xassert_eqq($fdoc1->content(), "%PDF-1.4\nfiltered 1\n");

        // a filtered document of a filtered document
        $fdoc2 = $fdoc1->make_filtered($ff)->set_simple_content("%PDF-1.4\nfiltered 2\n")->analyze_content();
        xassert($fdoc2->save());

        // a document recorded as filter output
        $fdoc3 = DocumentInfo::make_content($this->conf, "%PDF-1.4\nfiltered 3\n", "application/pdf")
            ->set_paper_id(6)
            ->set_document_type(DTYPE_SUBMISSION)
            ->set_prefer_inactive();
        xassert($fdoc3->save());
        $this->conf->qe("insert into FilteredDocument set inDocId=?, filterType=?, outDocId=?, createdAt=?", $did, 2, $fdoc3->paperStorageId, Conf::$now);

        // filtered documents made, but not stored, before the block
        $rdoc1 = $doc->make_filtered($ff)->set_simple_content("%PDF-1.4\nfiltered 4\n")->analyze_content();
        $rdoc2 = $fdoc1->make_filtered($ff)->set_simple_content("%PDF-1.4\nfiltered 5\n")->analyze_content();
        $filtered_ids = $this->filtered_ids($did);

        // blocking a document blocks all filtered documents derived from it
        $this->run_blockdoc(["d" => [(string) $did]]);
        $blocked_ids = $this->blocked_ids();
        foreach ([$did, $fdoc1->paperStorageId, $fdoc2->paperStorageId, $fdoc3->paperStorageId] as $id) {
            xassert_in_eqq($id, $blocked_ids);
        }
        xassert_eqq($this->conf->checked_paper_by_id(6)->document(DTYPE_SUBMISSION, $fdoc2->paperStorageId, true)->content(), false);

        // filtered documents of a blocked document cannot be stored
        xassert(!$rdoc1->is_blocked());
        xassert(!$rdoc1->save());
        xassert($rdoc1->paperStorageId <= 0);
        xassert(!$rdoc2->save());
        xassert($rdoc2->paperStorageId <= 0);
        xassert_eqq($this->filtered_ids($did), $filtered_ids);
        xassert_eqq($this->filtered_ids($fdoc1->paperStorageId), [$fdoc2->paperStorageId]);
        xassert_eqq($this->blocked_ids(), $blocked_ids);

        // filtered documents made from a blocked document are blocked
        $prow = $this->conf->checked_paper_by_id(6);
        $bdoc = $prow->document(DTYPE_SUBMISSION, 0, true);
        xassert($bdoc->is_blocked());
        foreach ([$bdoc, $bdoc->with_override_blocked(), $prow->document(DTYPE_SUBMISSION)] as $xdoc) {
            $bfdoc = $xdoc->make_filtered($ff)->set_simple_content("%PDF-1.4\nfiltered 6\n");
            xassert($bfdoc->is_blocked());
            xassert_eqq($bfdoc->content(), false);
            xassert(!$bfdoc->save());
            xassert($bfdoc->paperStorageId <= 0);
        }
        xassert_eqq($this->filtered_ids($did), $filtered_ids);

        // unblocking the document unblocks its filtered documents and allows
        // new ones
        $this->run_blockdoc(["d" => [(string) $did], "unblock" => false]);
        xassert_eqq($this->blocked_ids(), []);
        $doc = $this->conf->checked_paper_by_id(6)->document(DTYPE_SUBMISSION, 0, true);
        $fdoc4 = $doc->make_filtered($ff)->set_simple_content("%PDF-1.4\nfiltered 4\n")->analyze_content();
        xassert($fdoc4->save());
        xassert_eqq($fdoc4->content(), "%PDF-1.4\nfiltered 4\n");
        $filtered_ids[] = $fdoc4->paperStorageId;
        xassert_eqq($this->filtered_ids($did), $filtered_ids);

        $this->conf->qe("delete from FilteredDocument where inDocId=?", $did);
    }
}
