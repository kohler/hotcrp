<?php
// t_paperstatus.php -- HotCRP tests
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

#[RequireDb(true)]
class PaperStatus_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_estrin;
    /** @var Contact
     * @readonly */
    public $u_varghese;
    /** @var Contact
     * @readonly */
    public $u_sally;
    /** @var Contact
     * @readonly */
    public $u_nobody;

    /** @var object */
    private $paper1a;
    /** @var PaperInfo */
    private $newpaper1;
    /** @var int */
    private $pid2;
    /** @var int */
    private $docid1;
    /** @var int */
    private $docid2;
    /** @var int */
    private $festrin_cid;
    /** @var int */
    private $gestrin_cid;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $conf->save_setting("sub_open", 1);
        $conf->save_setting("sub_sub", Conf::$now + 100);
        $conf->save_setting("opt.contentHashMethod", 1, "sha1");
        $conf->save_setting("rev_open", 1);
        $conf->save_setting("viewrev", null);
        $conf->refresh_settings();
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_estrin = $conf->checked_user_by_email("estrin@usc.edu"); // pc
        $this->u_varghese = $conf->checked_user_by_email("varghese@ccrc.wustl.edu"); // pc red
        $this->u_sally = $conf->checked_user_by_email("floyd@ee.lbl.gov"); // pc red blue
        $this->u_nobody = Contact::make($conf);
    }

    function test_paper_save_claims_contact() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->conflict_type($this->u_estrin), CONFLICT_AUTHOR);

        $this->paper1a = (new PaperExport($this->u_estrin))->paper_json(1);
        xassert_eqq($this->paper1a->title, "Scalable Timers for Soft State Protocols");
        $paper1a_pcc = $this->paper1a->pc_conflicts;
        '@phan-var-force object $paper1a_pcc';
        xassert_eqq($paper1a_pcc->{"estrin@usc.edu"}, "author");

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) ["id" => 1, "title" => "Scalable Timers? for Soft State Protocols"]);
        xassert_paper_status($ps);
        $paper1->invalidate_conflicts();
        xassert_eqq($paper1->conflict_type($this->u_estrin), CONFLICT_AUTHOR);

        $ps->save_paper_json(json_decode('{
            "id": 1, "title": "Scalable Timers? for Soft State Protocols",
            "authors": [
                {"name": "Puneet Sharma", "email": "puneet@catarina.usc.edu", "affiliation": "Information Sciences Institute, University of Southern California"},
                {"name": "Sally Floyd", "email": "floyd@ee.lbl.gov", "affiliation": "Lawrence Berkeley National Laboratory"},
                {"name": "Van Jacobson", "email": "van@ee.lbl.gov", "affiliation": "Lawrence Berkeley National Laboratory"}
            ]
        }'));
        xassert_paper_status($ps);
        $paper1->invalidate_conflicts();
        xassert_eqq($paper1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);

        $ps->save_paper_json(json_decode('{
            "id": 1, "title": "Scalable Timers? for Soft State Protocols",
            "authors": [
                {"name": "Puneet Sharma", "email": "puneet@catarina.usc.edu", "affiliation": "Information Sciences Institute, University of Southern California"},
                {"name": "Deborah Estrin", "email": "estrin@USC.edu", "affiliation": "Information Sciences Institute, University of Southern California"},
                {"name": "Sally Floyd", "email": "floyd@ee.lbl.gov", "affiliation": "Lawrence Berkeley National Laboratory"},
                {"name": "Van Jacobson", "email": "van@ee.lbl.gov", "affiliation": "Lawrence Berkeley National Laboratory"}
            ]
        }'));
        xassert_paper_status($ps);
        $paper1->invalidate_conflicts();
        xassert_eqq($paper1->conflict_type($this->u_estrin), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
    }

    function test_paper_json_identity() {
        $paper1b = (new PaperExport($this->u_estrin))->paper_json(1);
        xassert_eqq($paper1b->title, "Scalable Timers? for Soft State Protocols");
        $paper1b->title = $this->paper1a->title;
        $paper1b->submitted_at = $this->paper1a->submitted_at;
        $paper1b->modified_at = $this->paper1a->modified_at;
        $s1 = json_encode($this->paper1a);
        $s2 = json_encode($paper1b);
        xassert_eqq($s1, $s2);
        if ($s1 !== $s2) {
            while (substr($s1, 0, 30) === substr($s2, 0, 30)) {
                $s1 = substr($s1, 10);
                $s2 = substr($s2, 10);
            }
            error_log("   > {$s1}\n   > {$s2}");
        }
    }

    function test_paper_save_document() {
        $ps = new PaperStatus($this->u_estrin);
        $doc = DocumentInfo::make_uploaded_file($this->conf, QrequestFile::make_finfo([
                "error" => UPLOAD_ERR_OK, "name" => "amazing-sample.pdf",
                "tmp_name" => SiteLoader::resolve("etc/sample.pdf"),
                "type" => "application/pdf"
            ]))->set_document_type(DTYPE_SUBMISSION);
        xassert_eqq($doc->content_text_signature(), "starts with “%PDF-1.2”");
        $ps->save_paper_json((object) ["id" => 1, "submission" => $doc]);
        xassert_paper_status($ps);
        $paper1c = (new PaperExport($this->u_estrin))->paper_json(1);
        xassert_eqq($paper1c->submission->hash, "2f1bccbf1e0e98004c01ef5b26eb9619f363e38e");
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq(sha1($paper1->primary_document()->content()), "2f1bccbf1e0e98004c01ef5b26eb9619f363e38e");
    }

    function test_document_structural_npages() {
        $doc = DocumentInfo::make_uploaded_file($this->conf, QrequestFile::make_finfo([
                "error" => UPLOAD_ERR_OK, "name" => "linear.pdf",
                "tmp_name" => SiteLoader::resolve("test/sample-linearized.pdf"),
                "type" => "application/pdf"
            ]))->set_document_type(DTYPE_SUBMISSION);
        // page count comes from the PDF structure, no banal run
        xassert_eqq($doc->npages(new CheckFormat($this->conf, CheckFormat::RUN_NEVER)), 2);
    }

    function test_import_max_upload_size() {
        // A ZIP-imported document (and a CLI `savepapers.php x.zip`) is bounded
        // by the upload-API limit, not the raw `upload_max_filesize` ini value
        // (2M on the CLI), so normal PDFs are accepted.
        $paper1 = $this->conf->checked_paper_by_id(1);
        $imp = new DocumentImporter($paper1, DTYPE_SUBMISSION, 0, new MessageSet);

        $save_api = $this->conf->opt("uploadApiMaxSize");
        $save_umf = $this->conf->opt("uploadMaxFilesize");
        $this->conf->set_opt("uploadApiMaxSize", null);
        $this->conf->set_opt("uploadMaxFilesize", null);

        // no field or deployment limit: the upload-API default applies
        xassert_eqq($imp->max_upload_size(), Upload_API::MAX_SIZE);

        // an explicit upload-API cap applies
        $this->conf->set_opt("uploadApiMaxSize", 50 << 20);
        xassert_eqq($imp->max_upload_size(), 50 << 20);

        // an explicit deployment upload cap constrains it, the ini value alone
        // does not
        $this->conf->set_opt("uploadApiMaxSize", null);
        $this->conf->set_opt("uploadMaxFilesize", "8M");
        xassert_eqq($imp->max_upload_size(), (int) $this->conf->upload_max_filesize(true));

        $this->conf->set_opt("uploadApiMaxSize", $save_api);
        $this->conf->set_opt("uploadMaxFilesize", $save_umf);
    }

    function test_import_content_stream() {
        // an import callback may replace `content_file` with a stream, as
        // `DocumentLocator` does for large ZIP entries
        $paper1 = $this->conf->checked_paper_by_id(1);
        $doc = $paper1->document(DTYPE_SUBMISSION, 0, true);
        $content = $doc->content();
        xassert(is_string($content) && $content !== "");
        $f = fopen("php://memory", "w+b");
        fwrite($f, $content);
        rewind($f);
        $imp = (new DocumentImporter($paper1, DTYPE_SUBMISSION, 0, new MessageSet))
            ->on_import(function ($docj) use ($f) {
                $docj->content_file = $f;
            });
        // (the stored hash's algorithm hashes the stream)
        $ndoc = $imp->upload_document((object) ["content_file" => "paper.pdf", "mimetype" => $doc->mimetype, "hash" => $doc->text_hash()]);
        // the same content finds the stored copy
        xassert($ndoc !== null);
        xassert_eqq($ndoc ? $ndoc->paperStorageId : null, $doc->paperStorageId);
    }

    function test_paper_replace_document() {
        $pex = new PaperExport($this->conf->root_user());
        $paper2a = $pex->paper_json(2);
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode("{\"id\":2,\"submission\":{\"content\":\"%PDF-hello\\n\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper2b = $pex->paper_json(2);
        xassert_eqq($paper2b->submission->hash, "24aaabecc9fac961d52ae62f620a47f04facc2ce");

        // final versions can’t be saved unless final versions are open
        $this->conf->qe("update Paper set outcome=1 where paperId=2");
        $this->conf->save_setting("final_open", 1);
        $this->conf->save_setting("au_seedec", 1);
        $this->conf->load_settings();

        $p2 = $this->conf->checked_paper_by_id(2);
        xassert_gt($p2->outcome_sign, 0);
        xassert_eqq($p2->phase(), PaperInfo::PHASE_FINAL);
        $hello_docid = $p2->paperStorageId;

        $ps->save_paper_json(json_decode("{\"id\":2,\"final\":{\"content\":\"%PDF-goodbye\\n\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper2 = $pex->paper_json(2);
        xassert_eqq($paper2->submission->hash, "24aaabecc9fac961d52ae62f620a47f04facc2ce");
        xassert_eqq($paper2->final->hash, "e04c778a0af702582bb0e9345fab6540acb28e45");

        $ps->save_paper_json(json_decode("{\"id\":2,\"submission\":{\"content\":\"%PDF-again hello\\n\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $p2 = $this->u_estrin->checked_paper_by_id(2);
        xassert_eqq(bin2hex($p2->sha1), "e04c778a0af702582bb0e9345fab6540acb28e45");
        xassert_neqq($p2->paperStorageId, $hello_docid);
        $again_docid = $p2->paperStorageId;
        $doc = $p2->document(DTYPE_SUBMISSION, $hello_docid);
        xassert_eqq($doc->inactive, 1);
        $p2j = $pex->paper_json(2);
        xassert_eqq($p2j->submission->hash, "30240fac8417b80709c72156b7f7f7ad95b34a2b");
        xassert_eqq($p2j->final->hash, "e04c778a0af702582bb0e9345fab6540acb28e45");

        $this->conf->qe("delete from Settings where name='final_open' or name='au_seedec'");
        $this->conf->qe("update Paper set outcome=0 where paperId=2");

        $ps->save_paper_json(json_decode("{\"id\":2,\"submission\":{\"content\":\"%PDF-hello\\n\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $p2 = $this->conf->checked_paper_by_id(2);
        xassert_eqq($p2->paperStorageId, $hello_docid);
        $doc = $p2->document(DTYPE_SUBMISSION, $hello_docid);
        xassert_eqq($doc->inactive, 0);
        $doc = $p2->document(DTYPE_SUBMISSION, $again_docid);
        xassert_eqq($doc->inactive, 1);
    }

    function test_paper_new_document_after_deadline() {
        $p3 = $this->conf->checked_paper_by_id(3);
        $u_sclin = $this->conf->user_by_email("sclin@leland.stanford.edu");
        $p3did = $p3->paperStorageId;

        $deadline = $this->conf->setting("sub_sub");
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 3600);

        $ps = new PaperStatus($u_sclin);
        $ps->save_paper_json(json_decode("{\"id\":3,\"submission\":{\"content\":\"%PDF-fsanfndsakfndskajfndskjanfkjsdanfkjsdnafkjsnak\\n\",\"type\":\"application/pdf\"}}"));
        xassert($ps->has_error());

        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->paperStorageId, $p3did);
        $this->conf->save_refresh_setting("sub_sub", $deadline);
        xassert(ConfInvariants::test_document_inactive($this->conf));
    }

    function test_document_options_storage() {
        TestRunner::reset_options();
        $options = $this->conf->setting_json("options");
        xassert(!array_filter((array) $options, function ($o) { return $o->id === 2; }));
        if (array_filter((array) $options, function ($o) { return $o->id === 2; })) {
            error_log("! " . json_encode($options, JSON_PRETTY_PRINT));
        }
        $options[] = (object) ["id" => 2, "name" => "Attachments", "abbr" => "attachments", "type" => "attachments", "order" => 2];
        $this->conf->save_setting("options", 1, json_encode($options));
        $this->conf->invalidate_caches("options");

        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode("{\"id\":2,\"options\":{\"attachments\":[{\"content\":\"%PDF-1\", \"type\":\"application/pdf\"}, {\"content\":\"%PDF-2\", \"type\":\"application/pdf\"}]}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper2 = $this->u_estrin->checked_paper_by_id(2);
        $docs = $paper2->option(2)->documents();
        xassert_eqq(count($docs), 2);
        xassert($docs[0]->check_text_hash("4c18e2ec1d1e6d9e53f57499a66aeb691d687370"));
        $this->docid1 = $docs[0]->paperStorageId;
        xassert($docs[1]->check_text_hash("2e866582768e8954f55b974a2ad8503ef90717ab"));
        $this->docid2 = $docs[1]->paperStorageId;

        $ps->save_paper_json(json_decode("{\"id\":2,\"options\":{\"attachments\":[{\"content\":\"%PDF-1\", \"sha1\": \"4c18e2ec1d1e6d9e53f57499a66aeb691d687370\", \"type\":\"application/pdf\"}, {\"content\":\"%PDF-2\", \"sha1\": \"2e866582768e8954f55b974a2ad8503ef90717ab\", \"type\":\"application/pdf\"}, {\"content\":\"%PDF-2\", \"sha1\": \"2e866582768e8954f55b974a2ad8503ef90717ab\", \"type\":\"application/pdf\"}]}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper2 = $this->u_estrin->checked_paper_by_id(2);
        $docs = $paper2->option(2)->documents();
        xassert_eqq(count($docs), 3);
        xassert($docs[0]->check_text_hash("4c18e2ec1d1e6d9e53f57499a66aeb691d687370"));
        xassert_eqq($docs[0]->paperStorageId, $this->docid1);
        xassert($docs[1]->check_text_hash("2e866582768e8954f55b974a2ad8503ef90717ab"));
        xassert_eqq($docs[1]->paperStorageId, $this->docid2);
        xassert($docs[2]->check_text_hash("2e866582768e8954f55b974a2ad8503ef90717ab"));
        xassert_eqq($docs[2]->paperStorageId, $this->docid2);
    }

    function test_old_document_options_storage() {
        $this->conf->qe("delete from PaperOption where paperId=2 and optionId=2");
        $this->conf->qe("insert into PaperOption (paperId,optionId,value,data) values (2,2,{$this->docid1},'0'),(2,2,{$this->docid2},'1')");
        $paper2 = $this->u_estrin->checked_paper_by_id(2);
        $docs = $paper2->option(2)->documents();
        xassert_eqq(count($docs), 2);
        xassert($docs[0]->check_text_hash("4c18e2ec1d1e6d9e53f57499a66aeb691d687370"));
        xassert_eqq($docs[0]->paperStorageId, $this->docid1);
        xassert($docs[1]->check_text_hash("2e866582768e8954f55b974a2ad8503ef90717ab"));
        xassert_eqq($docs[1]->paperStorageId, $this->docid2);

        // new-style JSON representation
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode("{\"id\":2,\"attachments\":[{\"content\":\"%PDF-2\", \"type\":\"application/pdf\"}, {\"content\":\"%PDF-1\", \"type\":\"application/pdf\"}]}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper2 = $this->u_estrin->checked_paper_by_id(2);
        $docs = $paper2->option(2)->documents();
        xassert_eqq(count($docs), 2);
        xassert($docs[0]->check_text_hash("2e866582768e8954f55b974a2ad8503ef90717ab"));
        xassert($docs[1]->check_text_hash("4c18e2ec1d1e6d9e53f57499a66aeb691d687370"));
    }

    function test_sha256() {
        $this->conf->save_setting("opt.contentHashMethod", 1, "sha256");
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode("{\"id\":3,\"submission\":{\"content\":\"%PDF-whatever\\n\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        xassert_eqq($paper3->sha1, "sha2-" . hex2bin("38b74d4ab9d3897b0166aa975e5e00dd2861a218fad7ec8fa08921fff7f0f0f4"));
        xassert_eqq($paper3->document(DTYPE_SUBMISSION)->text_hash(), "sha2-38b74d4ab9d3897b0166aa975e5e00dd2861a218fad7ec8fa08921fff7f0f0f4");

        $paper3b = (new PaperExport($this->conf->root_user()))->paper_json(3);
        xassert_eqq($paper3b->submission->hash, "sha2-38b74d4ab9d3897b0166aa975e5e00dd2861a218fad7ec8fa08921fff7f0f0f4");
    }

    function test_document_time_referenced() {
        $u_root = $this->conf->root_user();
        $ps = new PaperStatus($u_root);
        $p3 = $u_root->checked_paper_by_id(3);
        $p3tm = $p3->timeModified;
        $p3abstract = $p3->abstract();
        $d3 = $p3->document(DTYPE_SUBMISSION, 0, true);
        $d3content = $d3->content();
        $d3ts = $d3->timestamp;
        $d3tr = $d3->timeReferenced;
        $d3id = $d3->paperStorageId;
        xassert($d3tr === null || ($d3tr >= $d3->timestamp && $d3tr <= $p3tm));

        $ps->save_paper_json(json_decode('{"id":3,"abstract":"Second try at an abstract"}'));
        xassert_paper_status($ps);
        $p3 = $u_root->checked_paper_by_id(3);
        $d3 = $p3->document(DTYPE_SUBMISSION, 0, true);
        xassert_gt($p3->timeModified, $p3tm);
        xassert_eqq($d3->paperStorageId, $d3id);
        xassert_eqq($d3->timestamp, $d3ts);
        xassert_eqq($d3->timeReferenced, $d3tr);
        $p3tm = $p3->timeModified;

        Conf::advance_current_time();
        $ps->save_paper_json((object) [
            "id" => 3,
            "submission" => (object) [ "content" => $d3content, "type" => "application/pdf" ]
        ]);
        xassert_paper_status($ps);
        $p3 = $u_root->checked_paper_by_id(3);
        $d3 = $p3->document(DTYPE_SUBMISSION, 0, true);
        xassert_eqq($p3->timeModified, $p3tm);
        xassert_eqq($d3->paperStorageId, $d3id);
        xassert_eqq($d3->timestamp, $d3ts);
        xassert_eqq($d3->timeReferenced, $d3tr);
        $p3tm = $p3->timeModified;

        Conf::advance_current_time();
        $d3newcontent = $d3content . "\nHello, friends\n";
        $ps->save_paper_json((object) [
            "id" => 3,
            "submission" => (object) [ "content" => $d3newcontent, "type" => "application/pdf" ]
        ]);
        xassert_paper_status($ps);
        $p3 = $u_root->checked_paper_by_id(3);
        $d3 = $p3->document(DTYPE_SUBMISSION, 0, true);
        xassert_gt($p3->timeModified, $p3tm);
        xassert_neqq($d3->paperStorageId, $d3id);
        xassert_gt($d3->timestamp, $d3ts);
        xassert_eqq($d3->content(), $d3newcontent);
        xassert($d3->timeReferenced === null || $d3->timeReferenced === $p3->timeModified);
        $p3tm = $p3->timeModified;

        Conf::advance_current_time();
        $ps->save_paper_json((object) [
            "id" => 3,
            "abstract" => $p3abstract,
            "submission" => (object) [ "content" => $d3content, "type" => "application/pdf" ]
        ]);
        xassert_paper_status($ps);
        $p3 = $u_root->checked_paper_by_id(3);
        $d3 = $p3->document(DTYPE_SUBMISSION, 0, true);
        xassert_gt($p3->timeModified, $p3tm);
        xassert_eqq($d3->paperStorageId, $d3id);
        xassert_eqq($d3->timestamp, $d3ts);
        xassert_eqq($d3->timeReferenced, $p3->timeModified);
        $p3tm = $p3->timeModified;
    }

    function test_document_image_dimensions() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Image",
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/type" => "document"
        ]);
        xassert($sv->execute());
        $opt = $this->conf->options()->find("Image");
        xassert(!!$opt);

        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode('{"id":3,"Image":{"content_base64":"R0lGODlhIAAeAPAAAP///wAAACH/C05FVFNDQVBFMi4wAwEAAAAh+QQEMgD/ACwAAAAAIAAeAAACHYSPqcvtD6OctNqLs968+w+G4kiW5omm6sq27isVADs="}}'));
        xassert_paper_status($ps);

        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document($opt->id);
        xassert(!!$doc);
        xassert_eqq($doc->mimetype, "image/gif");
        xassert_eqq($doc->width(), 32);
        xassert_eqq($doc->height(), 30);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Image",
            "sf/1/delete" => "1"
        ]);
        xassert($sv->execute());
        $opt = $this->conf->options()->find("Image");
        xassert(!$opt);
        xassert(ConfInvariants::test_document_inactive($this->conf));
    }

    function test_save_new_paper() {
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode("{\"id\":\"new\",\"submission\":{\"content\":\"%PDF-jiajfnbsaf\\n\",\"type\":\"application/pdf\"},\"title\":\"New paper J\",\"abstract\":\"This is a jabstract\\r\\n\",\"authors\":[{\"name\":\"Poopo\"}],\"pc_conflicts\":{\"mjh@isi.edu\":false,\"estrin@usc.edu\":false}}"));
        xassert_paper_status($ps);
        $newpaperj = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert(!!$newpaperj->primary_document());
        ConfInvariants::test_all($this->conf);

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com"]), null));
        xassert_paper_status($ps);
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->has_change_at("contacts"));
        xassert($ps->execute_save());
        xassert_paper_status($ps);

        $newpaper = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert($newpaper);
        xassert_eqq($newpaper->title, "New paper");
        xassert_eqq($newpaper->title(), "New paper");
        xassert_eqq($newpaper->abstract, "This is an abstract");
        xassert_eqq($newpaper->abstract(), "This is an abstract");
        xassert_eqq(count($newpaper->author_list()), 1);
        $aus = $newpaper->author_list();
        xassert_eqq($aus[0]->firstName, "Bobby");
        xassert_eqq($aus[0]->lastName, "Flay");
        xassert_eqq($aus[0]->email, "flay@_.com");
        xassert($newpaper->timeSubmitted <= 0);
        xassert($newpaper->timeWithdrawn <= 0);
        xassert_eqq($newpaper->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["status:submit" => 1]), $newpaper));
        xassert_array_eqq($ps->change_list(), [], true);
        xassert($ps->execute_save());
        xassert_paper_status_saved_nonrequired($ps, MessageSet::WARNING);

        $newpaper = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert($newpaper);
        xassert_eqq($newpaper->title, "New paper");
        xassert_eqq($newpaper->abstract, "This is an abstract");
        xassert_eqq($newpaper->abstract(), "This is an abstract");
        xassert_eqq(count($newpaper->author_list()), 1);
        $aus = $newpaper->author_list();
        xassert_eqq($aus[0]->firstName, "Bobby");
        xassert_eqq($aus[0]->lastName, "Flay");
        xassert_eqq($aus[0]->email, "flay@_.com");
        xassert($newpaper->timeSubmitted === 0);
        xassert($newpaper->timeWithdrawn <= 0);
        xassert_eqq($newpaper->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
    }

    function test_save_submit_new_paper() {
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", ["status:submit" => 1, "title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com", "has_submission" => 1]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert_paper_status($ps);
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->has_change_at("contacts"));
        xassert($ps->execute_save());
        xassert_paper_status_saved_nonrequired($ps);

        $newpaper = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert($newpaper);
        xassert_eqq($newpaper->title, "New paper");
        xassert_eqq($newpaper->abstract, "This is an abstract");
        xassert_eqq($newpaper->abstract(), "This is an abstract");
        xassert_eqq(count($newpaper->author_list()), 1);
        $aus = $newpaper->author_list();
        xassert_eqq($aus[0]->firstName, "Bobby");
        xassert_eqq($aus[0]->lastName, "Flay");
        xassert_eqq($aus[0]->email, "flay@_.com");
        xassert($newpaper->timeSubmitted > 0);
        xassert($newpaper->timeWithdrawn <= 0);
        xassert_eqq($newpaper->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        $this->newpaper1 = $newpaper;
    }

    function test_save_submit_new_paper_empty_contacts() {
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com", "has_contacts" => 1]), null));
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->has_change_at("contacts"));
        xassert($ps->execute_save());
        xassert_paper_status($ps);

        $newpaperx = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert($newpaperx);
        xassert_eqq($newpaperx->title, "New paper");
        xassert_eqq($newpaperx->abstract, "This is an abstract");
        xassert_eqq($newpaperx->abstract(), "This is an abstract");
        xassert_eqq(count($newpaperx->author_list()), 1);
        $aus = $newpaperx->author_list();
        xassert_eqq($aus[0]->firstName, "Bobby");
        xassert_eqq($aus[0]->lastName, "Flay");
        xassert_eqq($aus[0]->email, "flay@_.com");
        xassert($newpaperx->timeSubmitted <= 0);
        xassert($newpaperx->timeWithdrawn <= 0);
        xassert_eqq($newpaperx->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
    }

    function test_save_web_names_convert_to_utf8() {
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobb\xFD Fla\xFF", "authors:1:email" => "flay@_.com", "authors:1:affiliation" => "Caf\xE9", "authors:2:email" => "latin1contact@_.com"]), null));
        xassert($ps->execute_save());
        xassert_paper_status($ps);
        $aus = $this->u_estrin->checked_paper_by_id($ps->paperId)->author_list();
        xassert_eqq($aus[0]->firstName, "Bobbý");
        xassert_eqq($aus[0]->lastName, "Flaÿ");
        xassert_eqq($aus[0]->affiliation, "Café");

        // contact names fill in placeholder accounts
        $u = $this->conf->fresh_user_by_email("latin1contact@_.com");
        xassert($u->is_placeholder());
        xassert_eqq($u->firstName, "");
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com", "has_contacts" => 1, "contacts:1:email" => "latin1contact@_.com", "contacts:1:name" => "Ren\xE9e Contact", "contacts:1:affiliation" => "Caf\xE9", "contacts:1:active" => 1]), null));
        xassert($ps->execute_save());
        xassert_paper_status($ps);
        $u = $this->conf->fresh_user_by_email("latin1contact@_.com");
        xassert_eqq($u->firstName, "Renée");
        xassert_eqq($u->affiliation, "Café");
    }

    function test_save_draft_new_paper() {
        $ps = new PaperStatus($this->u_estrin);
        // NB old style of entries
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com", "has_submission" => 1]), null));
        xassert_paper_status($ps);
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->has_change_at("contacts"));
        xassert($ps->execute_save());
        xassert_paper_status_saved_nonrequired($ps);

        $newpaperx = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert($newpaperx);
        xassert($newpaperx->timeSubmitted <= 0);
    }

    function test_save_draft_new_paper_empty_title() {
        // A brand-new draft may be saved without a title (a missing required
        // field is only an "Entry required" problem that does not block a
        // draft save). The new-paper save path must still supply a value for
        // the `title` SQL column, otherwise it is left unset: with the bug the
        // saved title comes back as null rather than the empty string.
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com", "has_submission" => 1]), null));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->execute_save());
        xassert_paper_status_saved_nonrequired($ps);
        xassert($ps->paperId > 0);

        $newpaper = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert(!!$newpaper);
        xassert_eqq($newpaper->title, "");
        xassert_eqq($newpaper->abstract, "This is an abstract");
        xassert($newpaper->timeSubmitted <= 0);
    }

    function test_save_draft_new_paper_no_conflicts() {
        $u_bark = Contact::make_email($this->conf, "bark@_.com")->store();
        $ps = new PaperStatus($u_bark);
        // NB old style of entries
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Richard Attenborough", "authors:1:email" => "bark@_.com", "has_submission" => 1, "has_pc_conflicts" => 1, "has_pcconf:{$this->u_estrin->contactId}" => 1]), null));
        xassert_paper_status($ps);
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->has_change_at("contacts"));
        xassert($ps->execute_save());
        xassert_paper_status_saved_nonrequired($ps);

        $newpaperx = $u_bark->checked_paper_by_id($ps->paperId);
        xassert($newpaperx);
        xassert($newpaperx->timeSubmitted <= 0);
        ConfInvariants::test_all($this->conf);
    }

    function test_save_new_fail_deadline() {
        $old_sub_reg = $this->conf->setting("sub_reg");
        xassert($this->conf->setting("sub_sub") > Conf::$now);
        $this->conf->save_refresh_setting("sub_reg", Conf::$now - 1000);
        xassert(!$this->conf->unnamed_submission_round()->time_register(true));
        xassert($this->conf->unnamed_submission_round()->time_submit(true));

        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->user->privChair);
        xassert(!$ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "New paper", "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Bobby Flay", "authors:1:email" => "flay@_.com", "has_submission" => 1]), null));
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        try {
            $ok = $ps->execute_save();
        } catch (Exception $e) {
            $ok = false;
        }
        xassert(!$ok);

        // updating existing paper would succeed though
        $ps = new PaperStatus($this->u_estrin);
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert(!!$ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "Scalable Timers for Soft State Protocols???"]), $paper1));
        xassert($ps->has_change_at("title"));

        $this->conf->save_refresh_setting("sub_reg", $old_sub_reg);
    }

    function test_save_existing_fail_deadline() {
        $old_sub_reg = $this->conf->setting("sub_reg");
        $old_sub_sub = $this->conf->setting("sub_sub");
        $this->conf->save_setting("sub_reg", Conf::$now - 1000);
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 1000);
        xassert(!$this->conf->unnamed_submission_round()->time_register(true));
        xassert(!$this->conf->unnamed_submission_round()->time_submit(true));

        $ps = new PaperStatus($this->u_estrin);
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert(!$ps->user->privChair);
        xassert(!$ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "Scalable Timers for Soft State Protocols!!!!"]), $paper1));
        xassert($ps->has_change_at("title"));
        try {
            $ok = $ps->execute_save();
        } catch (Exception $e) {
            $ok = false;
        }
        xassert(!$ok);

        $this->conf->save_setting("sub_reg", $old_sub_reg);
        $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
    }

    // After the deadline, authors may still change contacts, but not PC
    // conflicts. A PC conflicts field that matches the current state, as the
    // form always sends, must not block a contact change.
    function test_save_existing_deadline_pc_conflicts() {
        $old_sub_sub = $this->conf->setting("sub_sub");
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 1000);
        xassert(!$this->conf->unnamed_submission_round()->time_submit(true));

        $u_diot = $this->conf->checked_user_by_email("christophe.diot@sophia.inria.fr");
        $u_kohler = $this->conf->checked_user_by_email("kohler@seas.harvard.edu");
        xassert($u_diot->isPC);
        xassert(!$u_kohler->isPC);
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert($paper1->has_author($this->u_estrin));
        xassert_eqq($paper1->conflict_type($u_diot), 0);
        xassert_eqq($paper1->conflict_type($u_kohler), 0);
        $pcc = (new PaperExport($this->u_estrin))->paper_json(1)->pc_conflicts;
        $contacts = [];
        foreach ($paper1->contact_list() as $au) {
            $contacts[] = (object) ["email" => $au->email];
        }
        $new_contacts = array_merge($contacts, [(object) ["email" => $u_kohler->email]]);

        // PC conflicts cannot change
        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) ["pid" => 1, "pc_conflicts" => [$u_diot->email => true]]));
        xassert_str_contains($ps->full_feedback_text(), "deadline has passed");
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->conflict_type($u_diot), 0);

        // not even alongside a contact change
        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) ["pid" => 1, "pc_conflicts" => [$u_diot->email => true], "contacts" => $new_contacts]));
        xassert_str_contains($ps->full_feedback_text(), "deadline has passed");
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->conflict_type($u_diot), 0);
        xassert_eqq($paper1->conflict_type($u_kohler), 0);

        // contacts remain editable, even with the unchanged PC conflicts field
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["pid" => 1, "pc_conflicts" => $pcc, "contacts" => $new_contacts]));
        xassert($ps->has_change_at("contacts"));
        xassert(!$ps->has_change_at("pc_conflicts"));
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->conflict_type($u_kohler), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($paper1->conflict_type($u_diot), 0);

        // restore
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 1, "contacts" => $contacts]));
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->conflict_type($u_kohler), 0);
        $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
    }

    function test_save_finalize_no_edit() {
        // Check that information is not leaked about papers by trying
        // to save them

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json(json_decode('{"pid":1,"draft":true,"title":"Scalable Timers for Soft State Protocols"}')));
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert($paper1->timeSubmitted === 0);

        $old_sub_sub = $this->conf->setting("sub_sub");
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 1000);
        xassert(!$this->conf->unnamed_submission_round()->time_submit(true));
        $nonpc = $this->conf->checked_user_by_email("waldvogel@tik.ee.ethz.ch");

        $ps = new PaperStatus($nonpc);
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert(!$ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "Scalable Timers for Soft State Protocols 2", "status:submit" => 1]), $paper1));
        xassert(!$ps->has_change_at("title"));
        xassert_eqq($ps->decorated_feedback_text(), "Submission #1 does not exist, or you’re not allowed to view it\n");

        $ps = new PaperStatus($nonpc);
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->title, "Scalable Timers for Soft State Protocols");
        xassert(!$ps->prepare_save_paper_web(new Qrequest("POST", ["title" => "Scalable Timers for Soft State Protocols", "status:submit" => 1]), $paper1));
        xassert(!$ps->has_change_at("title"));
        xassert_eqq($ps->decorated_feedback_text(), "Submission #1 does not exist, or you’re not allowed to view it\n");

        $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
    }

    function test_save_decision() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->outcome, 0);
        $modtime = $paper1->timeModified;

        // chair can change decision
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 1, "decision" => "accepted"]));

        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->outcome, 1);
        xassert_eqq($paper1->timeModified, $modtime);

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 1, "decision" => "unknown"]));

        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->outcome, 0);
        xassert_eqq($paper1->timeModified, $modtime);

        // author can’t change decision
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["pid" => 1, "decision" => "accepted"]));

        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->outcome, 0);
        xassert_eqq($paper1->timeModified, $modtime);
    }

    function test_save_final_phase_hidden_decision() {
        // A user who cannot see the decision must get the same feedback
        // from a final-phase form save whatever the decision is
        xassert(!$this->conf->setting("au_seedec"));
        xassert(!$this->conf->setting("seedec"));
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Camera-ready notes",
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/type" => "text",
            "sf/1/condition" => "phase:final"
        ]);
        xassert($sv->execute());
        $opt = $this->conf->options()->find("Camera-ready notes");
        xassert($opt && $opt->is_final());

        $u_puneet = $this->conf->checked_user_by_email("puneet@catarina.usc.edu"); // author, not PC
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert($paper1->has_author($u_puneet));
        xassert($paper1->has_author($this->u_estrin)); // PC author
        xassert_eqq($paper1->outcome, 0);

        $reqs = [
            ["status:phase" => "final", "has_final" => 1],
            ["status:phase" => "final", "has_{$opt->formid}" => 1, $opt->formid => "Thanks"]
        ];
        foreach ([$u_puneet, $this->u_estrin] as $user) {
            foreach ($reqs as $req) {
                $feedback = $changes = [];
                foreach (["accepted", "rejected", "unknown"] as $decision) {
                    $ps = new PaperStatus($this->u_chair);
                    xassert($ps->save_paper_json((object) ["pid" => 1, "decision" => $decision]));
                    $paper1 = $user->checked_paper_by_id(1);
                    xassert($user->allow_edit_paper($paper1));
                    xassert(!$user->can_view_decision($paper1));
                    $ps = new PaperStatus($user);
                    $ps->prepare_save_paper_web(new Qrequest("POST", $req), $paper1);
                    $feedback[$decision] = $ps->decorated_feedback_text();
                    $changes[$decision] = $ps->change_list();
                    xassert_not_str_contains($feedback[$decision], "unknown field");
                    xassert(!$ps->has_change_at("final"));
                    xassert(!$ps->has_change_at($opt));
                    $ps->abort_save();
                }
                xassert_eqq($feedback["accepted"], $feedback["unknown"]);
                xassert_eqq($feedback["rejected"], $feedback["unknown"]);
                xassert_eqq($changes["accepted"], $changes["unknown"]);
                xassert_eqq($changes["rejected"], $changes["unknown"]);
            }
        }

        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($paper1->outcome, 0);
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $opt->id,
            "sf/1/delete" => 1
        ]);
        xassert($sv->execute());
        xassert(!$this->conf->options()->find("Camera-ready notes"));
    }

    function test_save_final_phase_visible_decision() {
        // ...but an author who can see the decision can upload a final version
        $old_final_open = $this->conf->setting("final_open");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $prow = $this->make_author_paper("Final-phase form save");
        $pid = $prow->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => $pid, "decision" => "accepted"]));
        $this->conf->save_setting("final_open", 1);
        $this->conf->save_refresh_setting("au_seedec", 1);

        $prow = $this->u_estrin->checked_paper_by_id($pid);
        xassert($this->u_estrin->can_view_decision($prow));
        xassert_eqq($prow->phase(), PaperInfo::PHASE_FINAL);
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", ["status:phase" => "final", "has_final" => 1]))->set_file_content("final:file", "%PDF-final\n", null, "application/pdf"), $prow));
        xassert($ps->has_change_at("final"));
        xassert_not_str_contains($ps->decorated_feedback_text(), "unknown field");
        xassert($ps->execute_save());
        $prow = $this->u_estrin->checked_paper_by_id($pid);
        xassert_gt($prow->finalPaperStorageId, 1);

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => $pid, "decision" => "unknown"]));
        $this->conf->save_setting("final_open", $old_final_open);
        $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
    }

    function test_save_final_field_exempt_after_final_deadline() {
        // A final-phase field with its own edit window can be saved after
        // the final deadline, when the form offers only “Save changes”
        $old_final_open = $this->conf->setting("final_open");
        $old_final_done = $this->conf->setting("final_done");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Final video URL",
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/type" => "text",
            "sf/1/condition" => "phase:final",
            "sf/1/edit_condition" => "before:2099-01-01"
        ]);
        xassert($sv->execute());
        $opt = $this->conf->options()->find("Final video URL");
        xassert($opt && $opt->is_final() && $opt->deadline_exempt());

        $prow = $this->make_author_paper("Final field after final deadline");
        $pid = $prow->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => $pid, "decision" => "accepted"]));
        $this->conf->save_setting("final_open", Conf::$now - 86400 * 10);
        $this->conf->save_setting("final_done", Conf::$now - 86400);
        $this->conf->save_refresh_setting("au_seedec", 1);
        $opt = $this->conf->checked_option_by_id($opt->id);

        $prow = $this->u_estrin->checked_paper_by_id($pid);
        xassert($this->u_estrin->can_view_decision($prow));
        xassert(!$this->u_estrin->can_edit_paper($prow));
        xassert($this->u_estrin->can_edit_option($prow, $opt));
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["status:phase" => "contacts", "has_{$opt->formid}" => 1, $opt->formid => "https://example.com/v"]), $prow));
        xassert(!$ps->has_error_at($opt->field_key()));
        xassert($ps->has_change_at($opt));
        xassert($ps->execute_save());
        $prow = $this->u_estrin->checked_paper_by_id($pid);
        xassert_eqq($prow->option($opt)->data(), "https://example.com/v");

        // non-exempt final fields are still not saved
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", ["status:phase" => "contacts", "has_final" => 1]))->set_file_content("final:file", "%PDF-final\n", null, "application/pdf"), $prow));
        xassert(!$ps->has_change_at("final"));
        $ps->abort_save();

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => $pid, "decision" => "unknown"]));
        $this->conf->save_setting("final_open", $old_final_open);
        $this->conf->save_setting("final_done", $old_final_done);
        $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $opt->id,
            "sf/1/delete" => 1
        ]);
        xassert($sv->execute());
    }

    function test_submission_document_with_final_version() {
        // A paper with a final version still has its submission document:
        // loaded alone, and batched across a list of papers.
        $root = $this->conf->root_user();
        $old_final_open = $this->conf->setting("final_open");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $this->conf->save_setting("final_open", 1);
        $this->conf->save_refresh_setting("au_seedec", 1);
        $pids = [];
        foreach (["Final A", "Final B"] as $title) {
            $pid = $this->make_author_paper($title)->paperId;
            $ps = new PaperStatus($root);
            xassert($ps->save_paper_json((object) ["pid" => $pid, "decision" => "accepted"]));
            $ps = new PaperStatus($root);
            xassert($ps->save_paper_json((object) ["pid" => $pid, "final" => (object) ["content" => "%PDF-final {$title}\n"]]));
            $pids[] = $pid;
        }

        $prow = $this->conf->checked_paper_by_id($pids[0]);
        xassert_gt($prow->finalPaperStorageId, 1);
        $sub = $prow->document(DTYPE_SUBMISSION);
        xassert($sub && $sub->documentType === DTYPE_SUBMISSION);
        xassert_eqq($sub->content(), "%PDF-2");
        xassert_eqq($prow->document(DTYPE_FINAL)->content(), "%PDF-final Final A\n");
        // still there after invalidation (as after a save)
        $prow->invalidate_documents();
        $sub = $prow->document(DTYPE_SUBMISSION);
        xassert($sub && $sub->documentType === DTYPE_SUBMISSION);

        $prows = $root->paper_set(["paperId" => $pids]);
        $nq = Dbl::$nqueries;
        foreach ($prows as $prow) {
            xassert_eqq($prow->document(DTYPE_SUBMISSION)->paperStorageId, $prow->paperStorageId);
        }
        xassert_eqq(Dbl::$nqueries - $nq, 1);

        foreach ($pids as $pid) {
            $ps = new PaperStatus($root);
            xassert($ps->save_paper_json((object) ["pid" => $pid, "decision" => "unknown"]));
        }
        $this->conf->save_setting("final_open", $old_final_open);
        $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
    }

    /** @return PaperInfo */
    private function make_author_paper($title) {
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", ["status:submit" => 1, "title" => $title, "abstract" => "This is an abstract", "has_authors" => "1", "authors:1:name" => "Deborah Estrin", "authors:1:email" => "estrin@usc.edu", "has_submission" => 1]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert($ps->execute_save());
        return $this->conf->checked_paper_by_id($ps->paperId);
    }

    function test_time_submitted_reviewable() {
        // a brand-new paper saved by its author records timeSubmittedReviewable
        $prow = $this->make_author_paper("Reviewable timing");
        $pid = $prow->paperId;
        xassert_gt($prow->timeSubmitted, 0);
        xassert_gt($prow->timeSubmittedReviewable, 0);
        xassert_eqq($prow->timeSubmittedReviewable, $prow->timeModified);
        $v1 = $prow->timeSubmittedReviewable;

        // a further author edit (no reviews yet) bumps it
        Conf::advance_current_time();
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["id" => $pid, "abstract" => "Revised abstract"]));
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_gt($prow->timeSubmittedReviewable, $v1);
        xassert_eqq($prow->timeSubmittedReviewable, $prow->timeModified);
        $v2 = $prow->timeSubmittedReviewable;

        // an administrative edit (chair, not an author) does NOT update it
        Conf::advance_current_time();
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "abstract" => "Admin-revised abstract"]));
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($prow->timeSubmittedReviewable, $v2);
        xassert_gt($prow->timeModified, $prow->timeSubmittedReviewable);

        // once a review exists, author edits no longer update it
        xassert_assign($this->u_chair, "paper,action,email\n{$pid},primary,varghese@ccrc.wustl.edu\n");
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert(!empty($prow->all_reviews()));
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["id" => $pid, "abstract" => "Post-review abstract"]));
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($prow->timeSubmittedReviewable, $v2);
    }

    function test_time_accept_notified_reset() {
        $prow = $this->make_author_paper("Acceptance reset");
        $pid = $prow->paperId;

        // accept (assignment) + simulate that authors were notified
        xassert_assign($this->u_chair, "paper,action,decision\n{$pid},decision,yes\n");
        $this->conf->qe("update Paper set timeAcceptNotified=? where paperId=?", Conf::$now, $pid);
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_gt($prow->outcome, 0);
        xassert_gt($prow->timeAcceptNotified, 0);

        // moving to a reject decision (assignment) resets the field
        xassert_assign($this->u_chair, "paper,action,decision\n{$pid},decision,no\n");
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_lt($prow->outcome, 0);
        xassert_eqq($prow->timeAcceptNotified, 0);

        // re-accept (JSON) + notify, then clear the decision via a JSON save: also resets
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "accepted"]));
        $this->conf->qe("update Paper set timeAcceptNotified=? where paperId=?", Conf::$now, $pid);
        xassert_gt($this->conf->checked_paper_by_id($pid)->timeAcceptNotified, 0);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "unknown"]));
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($prow->outcome, 0);
        xassert_eqq($prow->timeAcceptNotified, 0);
    }

    function test_time_accept_notified_view() {
        $prow = $this->make_author_paper("Acceptance view");
        $pid = $prow->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "accepted"]));
        $this->conf->save_refresh_setting("au_seedec", 1);
        $this->conf->qe("update Paper set timeAcceptNotified=0 where paperId=?", $pid);

        // a non-author PC viewer does NOT set the field
        $prow = $this->u_varghese->checked_paper_by_id($pid);
        $prow->viewable_decision($this->u_varghese);
        xassert_eqq($this->conf->checked_paper_by_id($pid)->timeAcceptNotified, 0);

        // the author viewing the visible accept decision sets the field
        $prow = $this->u_estrin->checked_paper_by_id($pid);
        $dec = $prow->viewable_decision($this->u_estrin);
        xassert_gt($dec->id, 0);
        xassert_gt($this->conf->checked_paper_by_id($pid)->timeAcceptNotified, 0);

        // clean up: clear decision so no papers remain accepted
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "unknown"]));
        xassert_eqq($this->conf->checked_paper_by_id($pid)->outcome, 0);
        $this->conf->save_refresh_setting("au_seedec", null);
    }

    function test_decision_json_paperacc() {
        $prow = $this->make_author_paper("Paperacc tracking");
        $pid = $prow->paperId;

        // accepting via a JSON save must keep the `paperacc` setting consistent
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "accepted"]));
        xassert_gt($this->conf->checked_paper_by_id($pid)->outcome, 0);
        xassert_gt((int) $this->conf->setting("paperacc"), 0);
        xassert(ConfInvariants::test_summary_settings($this->conf));

        // clearing the decision via JSON keeps it consistent too
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "unknown"]));
        xassert_eqq($this->conf->checked_paper_by_id($pid)->outcome, 0);
        xassert(ConfInvariants::test_summary_settings($this->conf));
    }

    function test_decision_paperacc_submit_state() {
        // an accepted, submitted paper counts toward `paperacc`
        $prow = $this->make_author_paper("Paperacc submit state");
        $pid = $prow->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "accepted"]));
        xassert_gt((int) $this->conf->setting("paperacc"), 0);
        xassert(ConfInvariants::test_summary_settings($this->conf));

        // withdrawing changes the submission state, so paperacc must update even
        // though the outcome (still accepted) does not change
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));
        $p = $this->conf->checked_paper_by_id($pid);
        xassert($p->timeWithdrawn > 0);
        xassert($p->timeSubmitted <= 0);
        xassert_gt($p->outcome, 0);
        xassert(ConfInvariants::test_summary_settings($this->conf));

        // reviving + resubmitting restores the accepted+submitted state
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => false, "submitted" => true]]));
        $p = $this->conf->checked_paper_by_id($pid);
        xassert($p->timeSubmitted > 0);
        xassert_gt($p->outcome, 0);
        xassert_gt((int) $this->conf->setting("paperacc"), 0);
        xassert(ConfInvariants::test_summary_settings($this->conf));

        // cleanup
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "decision" => "unknown"]));
        xassert(ConfInvariants::test_summary_settings($this->conf));
    }

    /** @param int $pid */
    private function add_contact_to_withdrawn_paper($pid) {
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) [
            "id" => $pid,
            "contacts" => [(object) ["email" => "estrin@usc.edu"], (object) ["email" => "floyd@ee.lbl.gov"]]
        ]));
        $p = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($p->conflict_type($this->u_sally), CONFLICT_CONTACTAUTHOR);
        xassert_gt($p->timeWithdrawn, 0);
        // the paper's status did not change, so the save must not report one
        xassert(!$ps->has_change_at("status"));
        return $p;
    }

    function test_withdrawn_contact_save() {
        // a withdrawn paper that had been submitted accepts contact changes,
        // and remembers that it was submitted
        $prow = $this->make_author_paper("Withdrawn contact save, was submitted");
        $pid = $prow->paperId;
        xassert_gt($prow->timeSubmitted, 0);
        $submitted_at = $prow->timeSubmitted;

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));
        xassert_eqq($this->conf->checked_paper_by_id($pid)->timeSubmitted, -$submitted_at);

        $p = $this->add_contact_to_withdrawn_paper($pid);
        xassert_eqq($p->timeSubmitted, -$submitted_at);

        // reviving restores the submitted state
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => false]]));
        xassert_eqq($this->conf->checked_paper_by_id($pid)->timeSubmitted, $submitted_at);
    }

    function test_withdrawn_draft_contact_save() {
        // same, for a withdrawn paper that was never submitted
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", [
            "title" => "Withdrawn contact save, never submitted",
            "abstract" => "This is an abstract",
            "has_authors" => "1",
            "authors:1:name" => "Deborah Estrin",
            "authors:1:email" => "estrin@usc.edu",
            "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert($ps->execute_save());
        $pid = $ps->paperId;
        xassert_eqq($this->conf->checked_paper_by_id($pid)->timeSubmitted, 0);

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));

        $p = $this->add_contact_to_withdrawn_paper($pid);
        xassert_eqq($p->timeSubmitted, 0);
    }

    /** @param int $pid */
    private function reject_field_edit_on_withdrawn_paper($pid) {
        $p = $this->conf->checked_paper_by_id($pid);
        $submitted = $p->timeSubmitted;
        $withdrawn = $p->timeWithdrawn;

        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) ["id" => $pid, "abstract" => "Edited while withdrawn"]));
        xassert_str_contains($ps->full_feedback_text(), "has been withdrawn");

        $p = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($p->abstract(), "This is an abstract");
        xassert_eqq($p->timeSubmitted, $submitted);
        xassert_eqq($p->timeWithdrawn, $withdrawn);
    }

    function test_withdrawn_field_edit() {
        // a withdrawn paper does not accept field edits, whether or not it
        // had been submitted; contact edits still work
        $prow = $this->make_author_paper("Withdrawn field edit, was submitted");
        $pid = $prow->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));
        $this->reject_field_edit_on_withdrawn_paper($pid);
        $this->add_contact_to_withdrawn_paper($pid);

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", [
            "title" => "Withdrawn field edit, never submitted",
            "abstract" => "This is an abstract",
            "has_authors" => "1",
            "authors:1:name" => "Deborah Estrin",
            "authors:1:email" => "estrin@usc.edu",
            "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert($ps->execute_save());
        $pid = $ps->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));
        $this->reject_field_edit_on_withdrawn_paper($pid);
        $this->add_contact_to_withdrawn_paper($pid);
    }

    function test_revive_denied_rejects_whole_save() {
        // a never-submitted paper, then withdrawn
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", [
            "title" => "Revive denied save",
            "abstract" => "This is an abstract",
            "has_authors" => "1",
            "authors:1:name" => "Deborah Estrin",
            "authors:1:email" => "estrin@usc.edu",
            "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert($ps->execute_save());
        $pid = $ps->paperId;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));

        // close the submission deadline so the author cannot revive
        $old_sub_sub = $this->conf->setting("sub_sub");
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 1000);
        xassert(!$this->u_estrin->can_revive_paper($this->conf->checked_paper_by_id($pid)));

        // a revive the author may not perform is an ESTOP: even on its own,
        // with nothing else to change, the save reports failure (a lesser error
        // would let this no-op save succeed silently)
        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => false]]));
        xassert($ps->has_error());
        xassert_gt($this->conf->checked_paper_by_id($pid)->timeWithdrawn, 0);

        // and a field change bundled with the denied revive is not applied
        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) [
            "id" => $pid,
            "status" => (object) ["withdrawn" => false],
            "abstract" => "Changed by denied revive"
        ]));

        $p = $this->conf->checked_paper_by_id($pid);
        xassert_gt($p->timeWithdrawn, 0);
        xassert_eqq($p->abstract(), "This is an abstract");

        $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
    }

    function test_freeze_revive_as_draft_denied() {
        // under sub_freeze, withdrawing a submitted paper and reviving it as
        // a draft is an unsubmit, and is refused like a direct unsubmit
        $prow = $this->make_author_paper("Frozen revive as draft");
        $pid = $prow->paperId;
        $submitted_at = $prow->timeSubmitted;
        xassert_gt($submitted_at, 0);

        $old_sub_freeze = $this->conf->setting("sub_freeze");
        $this->conf->save_refresh_setting("sub_freeze", 1);
        xassert($this->conf->unnamed_submission_round()->freeze);
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert(!$this->u_estrin->can_edit_paper($prow));
        xassert(!$this->u_estrin->can_unsubmit_paper($prow));
        xassert($this->u_estrin->can_withdraw_paper($prow));

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => true]]));
        xassert_eqq($this->conf->checked_paper_by_id($pid)->timeSubmitted, -$submitted_at);

        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => false, "submitted" => false]]));
        xassert($ps->has_error());
        $p = $this->conf->checked_paper_by_id($pid);
        xassert_gt($p->timeWithdrawn, 0);
        xassert_eqq($p->timeSubmitted, -$submitted_at);

        // reviving as submitted restores the frozen submission unchanged
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["id" => $pid, "status" => (object) ["withdrawn" => false]]));
        $p = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($p->timeWithdrawn, 0);
        xassert_eqq($p->timeSubmitted, $submitted_at);
        xassert(!$this->u_estrin->can_edit_paper($p));

        $this->conf->save_refresh_setting("sub_freeze", $old_sub_freeze);
    }

    function test_resubmission_deadline() {
        // a submitted paper and a draft, both created before any deadline passes
        $submitted = $this->make_author_paper("Resubmission window, submitted");
        $spid = $submitted->paperId;
        xassert_gt($submitted->timeSubmitted, 0);

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", [
            "title" => "Resubmission window, draft",
            "abstract" => "This is an abstract",
            "has_authors" => "1",
            "authors:1:name" => "Deborah Estrin",
            "authors:1:email" => "estrin@usc.edu",
            "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert($ps->execute_save());
        $dpid = $ps->paperId;
        xassert_eqq($this->conf->checked_paper_by_id($dpid)->timeSubmitted, 0);

        // submission deadline past, resubmission deadline still open
        $old_sub_sub = $this->conf->setting("sub_sub");
        $old_sub_resub = $this->conf->setting("sub_resub");
        $this->conf->save_setting("sub_sub", Conf::$now - 1000);
        $this->conf->save_refresh_setting("sub_resub", Conf::$now + 1000);
        $sr = $this->conf->unnamed_submission_round();
        xassert(!$sr->time_submit(true));
        xassert($sr->time_edit(true, true));    // submitted papers editable
        xassert(!$sr->time_edit(false, true));  // drafts are not

        // the author may revise the submitted paper...
        xassert($this->u_estrin->can_edit_paper($this->conf->checked_paper_by_id($spid)));
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["id" => $spid, "abstract" => "Revised in the resubmission window"]));
        xassert_eqq($this->conf->checked_paper_by_id($spid)->abstract(), "Revised in the resubmission window");
        // ...but may not unsubmit it back to a draft
        xassert(!$this->u_estrin->can_unsubmit_paper($this->conf->checked_paper_by_id($spid)));

        // the draft cannot be edited or finalized past the submission deadline
        xassert(!$this->u_estrin->can_edit_paper($this->conf->checked_paper_by_id($dpid)));
        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->save_paper_json((object) ["id" => $dpid, "abstract" => "Too late for the draft"]));
        xassert_eqq($this->conf->checked_paper_by_id($dpid)->abstract(), "This is an abstract");

        // with no resubmission deadline set, it is inferred equal to the
        // submission deadline: submitted papers are frozen too
        $this->conf->save_refresh_setting("sub_resub", null);
        $sr = $this->conf->unnamed_submission_round();
        xassert($sr->inferred_resubmit);
        xassert_eqq($sr->resubmit, $sr->submit);
        xassert(!$sr->time_edit(true, true));
        xassert(!$this->u_estrin->can_edit_paper($this->conf->checked_paper_by_id($spid)));

        $this->conf->save_setting("sub_resub", $old_sub_resub);
        $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
    }

    function test_save_options() {
        $this->newpaper1 = $this->newpaper1->reload();
        xassert($this->newpaper1->timeSubmitted > 0);

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["opt1" => "10", "has_opt1" => "1", "has_status:submit" => 1]), $this->newpaper1));
        xassert_array_eqq($ps->change_list(), ["Calories", "status"], true);
        xassert($ps->execute_save());
        xassert_paper_status($ps);

        $ps = new PaperStatus($this->u_estrin);
        xassert(!$ps->prepare_save_paper_web(new Qrequest("POST", ["opt1" => "10xxxxx", "has_opt1" => "1"]), $this->newpaper1));
        xassert_array_eqq($ps->change_list(), [], true);
        xassert($ps->has_error_at("opt1"));

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["opt1" => "none", "has_opt1" => "1"]), $this->newpaper1));
        xassert_array_eqq($ps->change_list(), ["Calories"], true);
        xassert_paper_status($ps);
        // ...but do not save!!

        $newpaper = $this->u_estrin->checked_paper_by_id($this->newpaper1->paperId);
        xassert($newpaper);
        xassert_eqq($newpaper->title, "New paper");
        xassert_eqq($newpaper->abstract, "This is an abstract");
        xassert_eqq($newpaper->abstract(), "This is an abstract");
        xassert_eqq(count($newpaper->author_list()), 1);
        $aus = $newpaper->author_list();
        xassert_eqq($aus[0]->firstName, "Bobby");
        xassert_eqq($aus[0]->lastName, "Flay");
        xassert_eqq($aus[0]->email, "flay@_.com");
        xassert($newpaper->timeSubmitted <= 0);
        xassert($newpaper->timeWithdrawn <= 0);
        xassert_eqq($newpaper->option(1)->value, 10);
    }

    function test_save_collaborators_length_limit() {
        $this->conf->save_setting("sub_collab", 1);
        $this->conf->refresh_settings();
        $paper1 = $this->conf->checked_paper_by_id(1);

        // an oversized Collaborators value is rejected and not stored: unbounded
        // collaborators text drives per-request, per-PC-member conflict matching
        $big = str_repeat("University of California, Berkeley\n", 2000);
        xassert_gt(strlen($big), 32768);
        $ps = new PaperStatus($this->u_chair);
        xassert(!$ps->prepare_save_paper_web(new Qrequest("POST", ["has_collaborators" => 1, "collaborators" => $big]), $paper1));
        xassert($ps->has_error_at("collaborators"));
        xassert_array_eqq($ps->change_list(), [], true);

        // a value under the limit is accepted
        $ok = str_repeat("University of California, Berkeley\n", 100);
        xassert_lt(strlen($ok), 32768);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_web(new Qrequest("POST", ["has_collaborators" => 1, "collaborators" => $ok]), $paper1));
        xassert(!$ps->has_error_at("collaborators"));
        // ...but do not save, to leave paper 1 unchanged for later tests

        $this->conf->save_setting("sub_collab", null);
        $this->conf->refresh_settings();
    }

    function test_save_new_authors() {
        $qreq = new Qrequest("POST", ["status:submit" => 1, "has_opt2" => "1", "opt2:1" => "new", "title" => "Paper about mantis shrimp", "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com", "authors:1:affiliation" => "BBC", "abstract" => "They see lots of colors.", "has_submission" => "1"]);
        $qreq->set_file("submission:file", ["name" => "amazing-sample.pdf", "tmp_name" => SiteLoader::resolve("etc/sample.pdf"), "type" => "application/pdf", "error" => UPLOAD_ERR_OK]);
        $qreq->set_file("opt2:1:file", ["name" => "attachment1.pdf", "type" => "application/pdf", "content" => "%PDF-whatever\n", "error" => UPLOAD_ERR_OK]);
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web($qreq, null));
        xassert($ps->has_change_at("title"));
        xassert($ps->has_change_at("abstract"));
        xassert($ps->has_change_at("authors"));
        xassert($ps->has_change_at("submission"));
        xassert($ps->execute_save());
        xassert_paper_status($ps);
        $this->pid2 = $ps->paperId;
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert($nprow1);
        xassert_eqq($nprow1->title, "Paper about mantis shrimp");
        xassert_eqq($nprow1->abstract, "They see lots of colors.");
        xassert_eqq($nprow1->abstract(), "They see lots of colors.");
        xassert_eqq(count($nprow1->author_list()), 1);
        $aus = $nprow1->author_list();
        xassert_eqq($aus[0]->firstName, "David");
        xassert_eqq($aus[0]->lastName, "Attenborough");
        xassert_eqq($aus[0]->email, "atten@_.com");
        $attenu = $this->conf->user_by_email("atten@_.com");
        xassert_eqq($nprow1->conflict_type($attenu), CONFLICT_AUTHOR);
        xassert_eqq($attenu->roles & Contact::ROLE_DBMASK, 0);
        xassert_eqq($attenu->disabled_flags(), Contact::CF_PLACEHOLDER);
        xassert($nprow1->timeSubmitted > 0);
        xassert($nprow1->timeWithdrawn <= 0);
        xassert(!$nprow1->option(1));
        xassert(!!$nprow1->option(2));
        xassert(count($nprow1->force_option(0)->documents()) === 1);
        xassert_eqq($nprow1->force_option(0)->document(0)->text_hash(), "sha2-d16c7976d9081368c7dca2da3a771065c3222069a1ad80dcd99d972b2efadc8b");
        xassert(count($nprow1->option(2)->documents()) === 1);
        xassert_eqq($nprow1->option(2)->document(0)->text_hash(), "sha2-38b74d4ab9d3897b0166aa975e5e00dd2861a218fad7ec8fa08921fff7f0f0f4");
        xassert($nprow1->has_author($this->u_estrin));
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "estrin@usc.edu");
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu");
        xassert(ConfInvariants::test_document_inactive($this->conf));
    }

    function test_save_missing_required_fields() {
        $np = $this->conf->fetch_ivalue("select count(*) from Paper");

        $qreq = new Qrequest("POST", ["status:submit" => 1, "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com", "authors:1:affiliation" => "BBC", "abstract" => "They see lots of colors.", "has_submission" => "1"]);
        $qreq->set_file("submission:file", ["name" => "amazing-sample.pdf", "tmp_name" => SiteLoader::resolve("etc/sample.pdf"), "type" => "application/pdf", "error" => UPLOAD_ERR_OK]);
        $ps = new PaperStatus($this->u_estrin);
        $ps->prepare_save_paper_web($qreq, null);
        xassert($ps->has_error_at("title"));
        xassert_eqq(count($ps->error_fields()), 1);
        xassert_eqq($ps->feedback_text($ps->error_list()), "Entry required\n");
        $ps->abort_save();
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $np1 = $this->conf->fetch_ivalue("select count(*) from Paper");
        xassert_eqq($np, $np1);

        $qreq = new Qrequest("POST", ["status:submit" => 1, "title" => "", "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com", "authors:1:affiliation" => "BBC", "abstract" => "They see lots of colors.", "has_submission" => "1"]);
        $qreq->set_file("submission:file", ["name" => "amazing-sample.pdf", "tmp_name" => SiteLoader::resolve("etc/sample.pdf"), "type" => "application/pdf", "error" => UPLOAD_ERR_OK]);
        $ps = new PaperStatus($this->u_estrin);
        $ps->prepare_save_paper_web($qreq, null);
        xassert($ps->has_error_at("title"));
        xassert_eqq(count($ps->error_fields()), 1);
        xassert_eqq($ps->feedback_text($ps->error_list()), "Entry required\n");
        $ps->abort_save();
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $qreq = new Qrequest("POST", ["status:submit" => 1, "title" => "Another Mantis Shrimp Paper", "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com", "authors:1:affiliation" => "BBC", "has_submission" => "1"]);
        $qreq->set_file("submission:file", ["name" => "amazing-sample.pdf", "tmp_name" => SiteLoader::resolve("etc/sample.pdf"), "type" => "application/pdf", "error" => UPLOAD_ERR_OK]);
        $ps = new PaperStatus($this->u_estrin);
        $ps->prepare_save_paper_web($qreq, null);
        xassert($ps->has_error_at("abstract"));
        xassert_eqq(count($ps->error_fields()), 1);
        xassert_eqq($ps->feedback_text($ps->error_list()), "Entry required\n");
        $ps->abort_save();
        xassert(ConfInvariants::test_document_inactive($this->conf));
    }

    function test_save_no_abstract_submit_ok() {
        $this->conf->set_opt("noAbstract", 1);
        $this->conf->invalidate_caches("options");

        $qreq = new Qrequest("POST", ["status:submit" => 1, "title" => "Another Mantis Shrimp Paper", "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com", "authors:1:affiliation" => "BBC", "has_submission" => "1"]);
        $qreq->set_file("submission:file", ["name" => "amazing-sample.pdf", "tmp_name" => SiteLoader::resolve("etc/sample.pdf"), "type" => "application/pdf", "error" => UPLOAD_ERR_OK]);
        $ps = new PaperStatus($this->u_estrin);
        $ps->prepare_save_paper_web($qreq, null);
        xassert(!$ps->has_error_at("abstract"));
        xassert_eqq(count($ps->error_fields()), 0);
        xassert_eqq($ps->feedback_text($ps->error_list()), "");
        $ps->abort_save();

        $this->conf->set_opt("noAbstract", null);
        $this->conf->invalidate_caches("options");
    }

    function test_save_abstract_format() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->abstract, "They see lots of colors.");

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "abstract" => " They\nsee\r\nlots of\n\n\ncolors. \n\n\n"]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["abstract"], true);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->abstract, "They\nsee\nlots of\n\n\ncolors.");
    }

    function test_save_collaborators() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->collaborators(), "");
        $this->conf->save_refresh_setting("sub_collab", 1);

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "collaborators" => "  John Fart\rMIT\n\nButt Man (UCLA)"]), $nprow1);
        xassert_paper_status($ps, MessageSet::WARNING);
        xassert_array_eqq($ps->change_list(), ["collaborators"], true);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->collaborators(), "John Fart\nAll (MIT)\n\nButt Man (UCLA)");
    }

    function test_save_collaborators_normalization() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "collaborators" => "Sal Stolfo, Guofei Gu, Manos Antonakakis, Roberto Perdisci, Weidong Cui, Xiapu Luo, Rocky Chang, Kapil Singh, Helen Wang, Zhichun Li, Junjie Zhang, David Dagon, Nick Feamster, Phil Porras."]), $nprow1);
        xassert_paper_status($ps, MessageSet::WARNING);
        xassert_array_eqq($ps->change_list(), ["collaborators"], true);

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->collaborators(), "Sal Stolfo
Guofei Gu
Manos Antonakakis
Roberto Perdisci
Weidong Cui
Xiapu Luo
Rocky Chang
Kapil Singh
Helen Wang
Zhichun Li
Junjie Zhang
David Dagon
Nick Feamster
Phil Porras.");
    }

    function test_save_collaborators_too_long() {
        $long_collab = [];
        for ($i = 0; $i !== 1000; ++$i) {
            $long_collab[] = "Collaborator $i (MIT)";
        }
        $long_collab = join("\n", $long_collab);
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "collaborators" => $long_collab]), $this->u_estrin->checked_paper_by_id($this->pid2));
        xassert_paper_status($ps);
        xassert_array_eqq($ps->change_list(), ["collaborators"], true);

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->collaborators, null);
        xassert_eqq($nprow1->dataOverflow, '{"collaborators":' . json_encode_db($long_collab) . '}');
        xassert_eqq($nprow1->collaborators(), $long_collab);

        // the collaborators are short again
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "collaborators" => "One guy (MIT)"]), $nprow1);
        xassert_paper_status($ps);
        xassert_array_eqq($ps->change_list(), ["collaborators"], true);

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->collaborators(), "One guy (MIT)");
        xassert_eqq($nprow1->dataOverflow, null);

        $this->conf->save_refresh_setting("sub_collab", null);
    }

    function test_save_topics() {
        $this->conf->qe("insert into TopicArea (topicName) values ('Cloud computing'), ('Architecture'), ('Security'), ('Cloud networking')");
        $this->conf->save_refresh_setting("has_topics", 1);

        $tset = $this->conf->topic_set();
        xassert_eqq($tset[1], "Cloud computing");
        xassert_eqq($tset[2], "Architecture");
        xassert_eqq($tset[3], "Security");
        xassert_eqq($tset[4], "Cloud networking");

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($nprow1->topic_list(), []);

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => ["Cloud computing"]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["topics"]);
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [1]);

        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => (object) ["Cloud computing" => true, "Security" => true]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["topics"]);
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [1, 3]);

        xassert_search($this->u_chair, "topic:\"cloud computing\"", "{$this->pid2}");

        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => [2, 4]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["topics"]);
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [2, 4]);

        // repeated topics are saved once
        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => [1, 4, 1, "Cloud computing", "cloud computing"]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["topics"]);
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [1, 4]);

        // extended topic saves
        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => ["architecture", "security"]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["topics"]);
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [2, 3]);

        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => ["fartchitecture"]
        ]);
        xassert_paper_status($ps, MessageSet::WARNING);
        xassert($ps->has_problem());
        xassert_eqq($ps->feedback_text_at("topics"), "Topic ‘fartchitecture’ not found\n");
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), []); // XXX should be unchanged

        $this->conf->topic_set()->set_auto_add(true);
        $this->conf->options()->refresh_topics();
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "topics" => ["fartchitecture", "architecture", "fartchitecture"]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["topics"]);
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [2, 5]);

        $qreq = new Qrequest("POST", ["status:submit" => 1, "has_topics" => 1, "topics:1" => 1, "topics:5" => 1]);
        $ps->save_paper_web($qreq, $nprow1);
        xassert(!$ps->has_problem());
        $nprow1->invalidate_topics();
        xassert_eqq($nprow1->topic_list(), [1, 5]);
        $this->conf->topic_set()->set_auto_add(false);

        // rendering uses topic order, not value order
        $topt = $this->conf->option_by_id(PaperOption::TOPICSID);
        $ov = PaperValue::make_multi($nprow1, $topt, [3, 1, 2], [null, null, null]);
        $fr = new FieldRender(FieldRender::CFTEXT, $this->u_estrin);
        $topt->render($fr, $ov);
        xassert_eqq($fr->value, "Architecture\nCloud computing\nSecurity");
        $fr = new FieldRender(FieldRender::CFHTML, $this->u_estrin);
        $topt->render($fr, $ov);
        xassert_eqq(preg_replace('/<[^>]*>/', "|", $fr->value), "|||Architecture||||Cloud computing||||Security|||");
        xassert_eqq($topt->value_export_json($ov, new PaperExport($this->u_estrin)),
                    ["Architecture", "Cloud computing", "Security"]);
    }

    function test_auto_add_topics_existing() {
        $prow = $this->u_estrin->checked_paper_by_id($this->pid2);
        $old_topics = $prow->topic_list();
        $old_tids = Dbl::fetch_first_columns($this->conf->dblink, "select topicId from TopicArea");
        $topicnames = function () use ($old_tids) {
            $names = Dbl::fetch_first_columns($this->conf->dblink, "select topicName from TopicArea where topicId?A", $old_tids);
            sort($names, SORT_STRING | SORT_FLAG_CASE);
            return $names;
        };

        // a topic added by a concurrent request is not added again
        $ts = $this->conf->topic_set();
        $ts->set_auto_add(true);
        $ts->mark_auto_add("Concurrent Topic");
        $ts->mark_auto_add("Whitespace  Topic");
        $ts->mark_auto_add("whitespace topic");
        $this->conf->qe("insert into TopicArea (topicName) values ('concurrent topic')");
        $ts->commit_auto_add();
        xassert_eqq($topicnames(), ["concurrent topic", "Whitespace Topic"]);
        xassert_eqq($ts->find_exact("Concurrent Topic"), $ts->find_exact("concurrent topic"));

        // ambiguous names are not added
        $this->conf->qe("insert into TopicArea (topicName) values ('Ambiguous Topic'), ('ambiguous topic')");
        $this->conf->invalidate_caches("options");
        $this->conf->topic_set()->set_auto_add(true);
        $this->conf->options()->refresh_topics();
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "topics" => ["AMBIGUOUS TOPIC", "Concurrent topic"]
        ]);
        xassert_eqq($ps->feedback_text_at("topics"), "Topic ‘AMBIGUOUS TOPIC’ not found\n");
        xassert_eqq($topicnames(), ["Ambiguous Topic", "ambiguous topic", "concurrent topic", "Whitespace Topic"]);
        $prow = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->topic_list(), [$this->conf->topic_set()->find_exact("concurrent topic")]);

        // restore
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) ["id" => $this->pid2, "topics" => $old_topics]);
        $this->conf->qe("delete from TopicArea where topicId?A", $old_tids);
        $this->conf->invalidate_caches("options");
    }

    /** @param PaperInfo $prow
     * @return list<int> */
    static function pc_conflict_keys($prow) {
        $uids = [];
        foreach ($prow->conflict_list() as $cu) {
            if ($cu->user->is_pc_member())
                $uids[] = $cu->contactId;
        }
        return $uids;
    }

    /** @param PaperInfo $prow
     * @return associative-array<int,int> */
    static function pc_conflict_types($prow) {
        $ctypes = [];
        foreach ($prow->conflict_list() as $cu) {
            if ($cu->user->is_pc_member())
                $ctypes[$cu->contactId] = $cu->conflictType;
        }
        return $ctypes;
    }

    function test_prop_with_overflow() {
        $p = $this->u_estrin->checked_paper_by_id($this->pid2);
        $ab1 = $p->abstract;
        xassert_eqq($p->abstract, "They\nsee\nlots of\n\n\ncolors.");
        xassert_eqq($p->abstract(), "They\nsee\nlots of\n\n\ncolors.");
        xassert_eqq($p->prop_with_overflow("abstract"), "They\nsee\nlots of\n\n\ncolors.");

        $p->set_prop("abstract", null);
        $p->set_overflow_prop("abstract", "Paper about eating mantis shrimp");

        xassert_eqq($p->abstract, null);
        xassert_eqq($p->abstract(), "Paper about eating mantis shrimp");
        xassert_eqq($p->prop_with_overflow("abstract"), "Paper about eating mantis shrimp");
        xassert_eqq($p->base_prop("abstract"), "They\nsee\nlots of\n\n\ncolors.");
        xassert_eqq($p->base_prop_with_overflow("abstract"), "They\nsee\nlots of\n\n\ncolors.");

        $this->conf->qe("update Paper set abstract=?, dataOverflow=? where paperId=?",
            $p->abstract, $p->dataOverflow, $p->paperId);

        $p = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq($p->abstract, null);
        xassert_eqq($p->abstract(), "Paper about eating mantis shrimp");
        xassert_eqq($p->prop_with_overflow("abstract"), "Paper about eating mantis shrimp");

        $p->set_prop("abstract", "Mother");
        xassert_eqq($p->abstract, "Mother");
        xassert_eqq($p->abstract(), "Paper about eating mantis shrimp");
        xassert_eqq($p->prop_with_overflow("abstract"), "Paper about eating mantis shrimp");
        xassert_eqq($p->base_prop_with_overflow("abstract"), "Paper about eating mantis shrimp");

        $p->set_overflow_prop("abstract", "Assbutt");
        xassert_eqq($p->abstract(), "Assbutt");
        xassert_eqq($p->prop_with_overflow("abstract"), "Assbutt");
        xassert_eqq($p->base_prop_with_overflow("abstract"), "Paper about eating mantis shrimp");

        $this->conf->qe("update Paper set abstract=?, dataOverflow=? where paperId=?",
            $ab1, null, $p->paperId);
    }

    function test_save_pc_conflicts() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId]);
        xassert_eqq(self::pc_conflict_types($nprow1), [$this->u_estrin->contactId => CONFLICT_CONTACTAUTHOR]);

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => []
        ]);
        xassert(!$ps->has_problem());
        xassert(!$ps->has_change());
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId]);

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => true, $this->u_sally->email => true]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["pc_conflicts"], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1),
            [$this->u_estrin->contactId, $this->u_varghese->contactId, $this->u_sally->contactId]);

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => []
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["pc_conflicts"], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId]);

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["pc_conflicts"], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email, "notpc@no.com"]
        ]);
        xassert($ps->has_problem());
        xassert_paper_status($ps, MessageSet::WARNING);
        xassert_array_eqq($ps->change_list(), [], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_varghese), Conflict::CT_DEFAULT);

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "advisor"]
        ]);
        xassert(!$ps->has_problem()); // XXX should have problem
        xassert_array_eqq($ps->change_list(), ["pc_conflicts"], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_varghese), 4);

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "advisor", $this->u_estrin->email => false, $this->u_chair->email => false]
        ]);
        xassert(!$ps->has_problem()); // XXX should have problem
        xassert_array_eqq($ps->change_list(), [], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_varghese), 4);
    }

    function test_save_pinned_pc_conflicts() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);

        // non-chair cannot pin conflicts
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "pinned collaborator"]
        ]);
        xassert(!$ps->has_problem()); // XXX should have problem

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_varghese), 2);

        // chair can pin conflicts
        $psc = new PaperStatus($this->u_chair);
        $psc->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "pinned advisor"]
        ]);
        xassert(!$psc->has_problem());
        xassert_eqq($psc->full_feedback_text(), "");

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_varghese), 5);

        // non-chair cannot change pinned conflicts
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "pinned collaborator"]
        ]);
        xassert(!$ps->has_problem()); // XXX should have problem

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_varghese), 5);
    }

    function test_save_pc_conflicts_disabled() {
        xassert_eqq($this->conf->setting("sub_pcconf"), 1);
        $this->conf->save_refresh_setting("sub_pcconf", null);

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);

        // chair can change conflicts
        $psc = new PaperStatus($this->u_chair);
        $psc->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_sally->email => "collaborator", $this->u_varghese->email => "pinned collaborator"]
        ]);
        xassert(!$psc->has_problem());
        xassert_eqq($psc->decorated_feedback_text(), "");

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId, $this->u_sally->contactId]);

        // author cannot change conflicts
        $ps = (new PaperStatus($this->u_estrin))->set_ignore_unwritable_fields(false);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "pinned collaborator"]
        ]);
        xassert($ps->has_problem());
        xassert_str_contains($ps->decorated_feedback_text(), "PC conflicts:");

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId, $this->u_sally->contactId]);

        // author can list conflicts without warning if no change
        $ps = (new PaperStatus($this->u_estrin))->set_ignore_unwritable_fields(false);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "pinned collaborator", $this->u_sally->email => "collaborator"]
        ]);
        xassert(!$ps->has_problem());

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId, $this->u_sally->contactId]);

        // restore expected conflicts
        $this->conf->save_refresh_setting("sub_pcconf", 1);
        $psc = new PaperStatus($this->u_chair);
        $psc->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => [$this->u_varghese->email => "pinned collaborator"]
        ]);
        xassert(!$psc->has_problem());
    }

    function test_save_contacts_no_remove_self() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "estrin@usc.edu");
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu");
        xassert_eqq(count($nprow1->author_list()), 1);
        xassert_eqq(($nprow1->author_list())[0]->email, "atten@_.com");

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "contacts" => []
        ]);
        xassert($ps->has_problem());
        xassert_eqq($ps->feedback_text_at("contacts"), "You can’t remove yourself from the submission’s contacts
    (Ask another contact to remove you.)\n");

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "estrin@usc.edu");
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu");

        // old style of request
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => 1, "contacts:1:email" => "estrin@usc.edu", "has_contacts:1:active" => 1]), $nprow1);
        xassert($ps->has_problem());
        xassert_eqq($ps->feedback_text_at("contacts"), "You can’t remove yourself from the submission’s contacts
    (Ask another contact to remove you.)\n");

        $ps->save_paper_json((object) [
            "id" => $this->pid2, "contacts" => ["estrin@usc.edu"]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), [], true);

        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "estrin@usc.edu");
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu");
    }

    /** A bot account is conference-owned and reviewer-capable. An author who
     * could make one a contact would give its agent author access to their own
     * submission, and — because a contact is a conflict — could keep that bot
     * from ever reviewing it. */
    function test_save_contacts_bot_is_admin_only() {
        $conf = $this->conf;
        $bemail = "papercontactbot@" . Contact::BOT_EMAIL_DOMAIN;
        $conf->qe("delete from ContactInfo where email=?", $bemail);
        $conf->invalidate_caches("users", "pc");
        $bot = (new UserStatus($conf->root_user()))->save_user((object) [
            "email" => $bemail, "bot" => true, "name" => "Contactbot"
        ]);
        xassert(!!$bot);

        $web = function ($user, $extra) {
            $prow = $user->checked_paper_by_id($this->pid2);
            $ps = new PaperStatus($user);
            $ps->save_paper_web(TestQreq::user_post($user, [
                "status:submit" => 1, "has_contacts" => 1,
                "contacts:1:email" => "estrin@usc.edu", "contacts:1:active" => 1
            ] + $extra), $prow);
            return $ps;
        };

        // an author cannot add one. The refusal names the address rather than
        // the rule: it must not advertise that bot accounts exist here
        $ps = $web($this->u_estrin, ["contacts:2:email" => $bemail, "contacts:2:active" => 1]);
        xassert($ps->has_problem());
        xassert_str_contains($ps->feedback_text_under("contacts", ":"), "Invalid email address");
        // the address it echoes is the one this user typed; what it must not
        // do is explain the rule, which would confirm the account exists
        xassert(!str_contains($ps->full_feedback_text(), "administrator"));
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->conflict_type($bot), 0);

        // a chair can
        $ps = $web($this->u_chair, ["contacts:2:email" => $bemail, "contacts:2:active" => 1]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $conf->invalidate_caches("users", "pc");
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert(($prow->conflict_type($bot) & CONFLICT_CONTACTAUTHOR) !== 0);

        // and once it is one, an author cannot take it away either. (In a web
        // save a contact is removed by posting its row unchecked; a row simply
        // left out is untouched.)
        $drop = ["contacts:2:email" => $bemail, "has_contacts:2:active" => 1];
        // removing one is refused in so many words: a bot already listed on
        // the submission is no secret from the people who can see it
        $ps = $web($this->u_estrin, $drop);
        xassert($ps->has_problem());
        xassert_str_contains($ps->feedback_text_under("contacts", ":"), "Only administrators");
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert(($prow->conflict_type($bot) & CONFLICT_CONTACTAUTHOR) !== 0);

        // an author editing other contacts, leaving the bot alone, is fine
        $ps = $web($this->u_estrin, ["contacts:2:email" => $bemail, "contacts:2:active" => 1]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());

        // the chair can remove it again
        $ps = $web($this->u_chair, $drop);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->conflict_type($bot), 0);

        // the JSON path answers the same way, in both directions: refused for
        // an author, allowed for an administrator
        $psj = new PaperStatus($this->u_estrin);
        $psj->save_paper_json((object) [
            "id" => $this->pid2, "contacts" => ["estrin@usc.edu", $bemail]
        ]);
        xassert($psj->has_problem());
        xassert_str_contains($psj->feedback_text_under("contacts", ":"), "Invalid email address");
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->conflict_type($bot), 0);

        $psj = new PaperStatus($this->u_chair);
        $psj->save_paper_json((object) [
            "id" => $this->pid2, "contacts" => ["estrin@usc.edu", $bemail]
        ]);
        xassert(!$psj->has_problem(), $psj->full_feedback_text());
        $conf->invalidate_caches("users", "pc");
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert(($prow->conflict_type($bot) & CONFLICT_CONTACTAUTHOR) !== 0);

        $psj = new PaperStatus($this->u_chair);
        $psj->save_paper_json((object) [
            "id" => $this->pid2, "contacts" => ["estrin@usc.edu"]
        ]);
        xassert(!$psj->has_problem(), $psj->full_feedback_text());
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->conflict_type($bot), 0);

        $conf->qe("delete from PaperConflict where contactId=?", $bot->contactId);
        $conf->qe("delete from ContactInfo where contactId=?", $bot->contactId);
        $conf->invalidate_caches("users", "pc");
    }

    /** Naming a bot in the *author* list links the account too, so it is the
     * same administrator’s call as a contact. */
    function test_save_authors_bot_is_admin_only() {
        $conf = $this->conf;
        $bemail = "paperauthorbot@" . Contact::BOT_EMAIL_DOMAIN;
        $conf->qe("delete from ContactInfo where email=?", $bemail);
        $conf->invalidate_caches("users", "pc");
        $bot = (new UserStatus($conf->root_user()))->save_user((object) [
            "email" => $bemail, "bot" => true, "name" => "Authorbot"
        ]);
        xassert(!!$bot);

        $authors = function ($extra) {
            return (object) ["id" => $this->pid2, "authors" => $extra];
        };
        $base = [(object) ["email" => "atten@_.com", "name" => "Diane Atten"]];
        $withbot = array_merge($base, [(object) ["email" => $bemail, "name" => "Authorbot"]]);

        // an author cannot add one: to them the address is simply not one an
        // author list may name
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json($authors($withbot));
        xassert($ps->has_problem());
        // the message lands on the author row, not on the field as a whole
        xassert_str_contains($ps->full_feedback_text(), "Invalid email address");
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->conflict_type($bot), 0);

        // a chair can, and doing so links the account
        $ps = new PaperStatus($this->u_chair);
        $ps->save_paper_json($authors($withbot));
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $conf->invalidate_caches("users", "pc");
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert(($prow->conflict_type($bot) & CONFLICT_AUTHOR) !== 0);

        // and an author cannot take it out again
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json($authors($base));
        xassert($ps->has_problem());
        xassert_str_contains($ps->feedback_text_under("authors", ":"), "administrator");

        // the chair can
        $ps = new PaperStatus($this->u_chair);
        $ps->save_paper_json($authors($base));
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $prow = $conf->checked_paper_by_id($this->pid2);
        xassert_eqq($prow->conflict_type($bot), 0);

        $conf->qe("delete from PaperConflict where contactId=?", $bot->contactId);
        $conf->qe("delete from ContactInfo where contactId=?", $bot->contactId);
        $conf->invalidate_caches("users", "pc");
    }

    function test_save_contacts_ignore_empty() {
        $ps = new PaperStatus($this->u_estrin);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => 1, "contacts:1:email" => "estrin@usc.edu", "contacts:1:active" => 1, "contacts:2:email" => "", "contacts:2:active" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), [], true);
    }

    function test_save_contacts_creates_user() {
        $ps = new PaperStatus($this->u_estrin);
        xassert(!$this->conf->fresh_user_by_email("festrin@fusc.fedu"));
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "contacts" => ["estrin@usc.edu", (object) ["email" => "festrin@fusc.fedu", "name" => "Feborah Festrin"]]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["contacts"], true);

        $new_user = $this->conf->fresh_user_by_email("festrin@fusc.fedu");
        xassert(!!$new_user);
        xassert_eqq($new_user->firstName, "Feborah");
        xassert_eqq($new_user->lastName, "Festrin");
        $this->festrin_cid = $new_user->contactId;
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert($nprow1->has_author($new_user));
    }

    function test_save_contacts_creates_user_2() {
        $ps = new PaperStatus($this->u_estrin);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert(!$this->conf->fresh_user_by_email("gestrin@gusc.gedu"));
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => 1, "contacts:1:email" => "estrin@usc.edu", "contacts:1:active" => 1, "contacts:2:email" => "festrin@fusc.fedu", "has_contacts:2:active" => 1, "contacts:3:email" => "gestrin@gusc.gedu", "contacts:3:name" => "Geborah Gestrin", "contacts:3:active" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["contacts"], true);

        $new_user2 = $this->conf->fresh_user_by_email("gestrin@gusc.gedu");
        xassert(!!$new_user2);
        $this->gestrin_cid = $new_user2->contactId;
        xassert_eqq($new_user2->firstName, "Geborah");
        xassert_eqq($new_user2->lastName, "Gestrin");

        $nprow1->invalidate_conflicts();
        xassert(!$nprow1->has_author($this->festrin_cid));
        xassert($nprow1->has_author($new_user2));
    }

    function test_save_contacts_partial_update() {
        $ps = new PaperStatus($this->u_estrin);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), [], true);

        $nprow1->invalidate_conflicts();
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu gestrin@gusc.gedu");
        $u_atten = $this->conf->checked_user_by_email("atten@_.com");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR);

        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => 1, "contacts:1:email" => "atten@_.com", "contacts:1:active" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["contacts"], true);

        $nprow1->invalidate_conflicts();
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu gestrin@gusc.gedu");
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu gestrin@gusc.gedu");
        $u_atten = $this->conf->checked_user_by_email("ATTEN@_.coM");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);

        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => 1, "contacts:1:email" => "gestrin@gusc.gedu", "has_contacts:1:active" => 1, "contacts:2:email" => "atten@_.com", "has_contacts:2:active" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["contacts"], true);
        $nprow1->invalidate_conflicts();
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu");
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
    }

    function test_resolve_primary() {
        $this->conf->qe("update ContactInfo set primaryContactId=? where contactId=?", $this->festrin_cid, $this->gestrin_cid);
        $this->conf->qe("update ContactInfo set cflags=cflags|? where contactId=?", Contact::CF_PRIMARY, $this->festrin_cid);
        $this->conf->qe("insert into ContactPrimary set contactId=?, primaryContactId=?", $this->gestrin_cid, $this->festrin_cid);
        $this->conf->invalidate_caches("users");
        xassert_eqq($this->conf->resolve_primary_emails(["Gestrin@GUSC.gedu", "festrin@fusc.fedu"]), ["festrin@fusc.fedu", "festrin@fusc.fedu"]);
    }

    function test_save_authors_resolve_primary() {
        $u_atten = $this->conf->user_by_email("atten@_.com");

        // input: gestrin -linksto-> festrin
        $ps = new PaperStatus($this->u_estrin);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com", "authors:2:name" => "Géborah Géstrin", "authors:2:email" => "gestrin@gusc.gedu"]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["authors", "contacts"], true);

        // *primary* contacts are atten, estrin, festrin (not gestrin)
        $nprow1 = $this->conf->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS | TESTSC_DISABLED), "atten@_.com estrin@usc.edu festrin@fusc.fedu gestrin@gusc.gedu");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->festrin_cid), CONFLICT_AUTHOR);
        xassert_eqq($nprow1->conflict_type($this->gestrin_cid), CONFLICT_AUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);

        // primary gets mail, secondary doesn’t
        MailChecker::clear();
        $ps2 = (new PaperStatus($this->u_estrin))
            ->set_notify(true)
            ->set_notify_authors(true);
        $ps2->save_paper_web(new Qrequest("POST", ["abstract" => "They see lots and LOTS of colors."]), $nprow1);
        $ps2->notify_followers();
        xassert(!$ps2->has_problem());
        xassert_array_eqq($ps2->change_list(), ["abstract"], true);
        MailChecker::check_db("t_paperstatus-primary-01");

        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_authors" => "1", "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com"]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["authors", "contacts"], true);
        $nprow1 = $this->conf->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
    }

    /** `parse_qreq` and `parse_json_user` disagree on purpose. Each difference
     * below is contract rather than accident, so a change to either parser
     * should have to say which of these it means to alter. */
    function test_save_contacts_web_and_json_differ() {
        $nprow = $this->u_estrin->checked_paper_by_id($this->pid2);
        $before = sorted_conflicts($nprow, TESTSC_CONTACTS);
        xassert_str_contains($before, "estrin@usc.edu");

        // 1. OMISSION. A web save lists only the rows the form drew, so a
        // contact it does not mention is untouched; a JSON save is the whole
        // list, so a contact it does not mention is removed. Use a contact who
        // is not also an author: an author's contact status has its own rules.
        $extra = "wjcontact@example.edu";
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) ["id" => $this->pid2,
            "contacts" => array_merge(explode(" ", $before), [$extra])]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $nprow = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_str_contains(sorted_conflicts($nprow, TESTSC_CONTACTS | TESTSC_DISABLED), $extra);

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(TestQreq::user_post($this->u_estrin, ["status:submit" => 1, "has_contacts" => 1]), $nprow);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        xassert_array_eqq($ps->change_list(), [], true);
        $nprow = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_str_contains(sorted_conflicts($nprow, TESTSC_CONTACTS | TESTSC_DISABLED), $extra);

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) ["id" => $this->pid2, "contacts" => explode(" ", $before)]);
        xassert(!$ps->has_problem(), $ps->full_feedback_text());
        $nprow = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert(!str_contains(sorted_conflicts($nprow, TESTSC_CONTACTS | TESTSC_DISABLED), $extra));
        xassert_eqq(sorted_conflicts($nprow, TESTSC_CONTACTS), $before);

        // 2. VALIDATION. The two paths now agree, which is worth pinning
        // precisely because they did not: an address that is well formed but
        // cannot name a person is refused by both, rather than accepted by the
        // web path and quietly dropped later. `.invalid` is the case that
        // matters, since that is where bot addresses live.
        $ghost = "ghost@nowhere.invalid";
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(TestQreq::user_post($this->u_estrin, ["status:submit" => 1, "has_contacts" => 1,
            "contacts:1:email" => "estrin@usc.edu", "contacts:1:active" => 1,
            "contacts:2:email" => $ghost, "contacts:2:active" => 1]), $nprow);
        xassert($ps->has_problem());
        $nprow = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert(!str_contains(sorted_conflicts($nprow, TESTSC_CONTACTS | TESTSC_DISABLED), $ghost));

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) ["id" => $this->pid2, "contacts" => ["estrin@usc.edu", $ghost]]);
        xassert($ps->has_problem());
        xassert_str_contains($ps->full_feedback_text(), "Invalid email address");

        // a malformed address is refused by both, which is why the case above
        // has to use a well-formed one
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(TestQreq::user_post($this->u_estrin, ["status:submit" => 1, "has_contacts" => 1,
            "contacts:1:email" => "estrin@usc.edu", "contacts:1:active" => 1,
            "contacts:2:email" => "nobody@x", "contacts:2:active" => 1]), $nprow);
        xassert($ps->has_problem());

        // 3. WHERE THE MESSAGE LANDS. A web save can name the row that carries
        // the bad value; a JSON save has no rows, so it marks the field.
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_web(TestQreq::user_post($this->u_estrin, ["status:submit" => 1, "has_contacts" => 1,
            "contacts:1:email" => "estrin@usc.edu", "contacts:1:active" => 1,
            "contacts:2:email" => "not an email", "contacts:2:active" => 1]), $nprow);
        xassert($ps->has_problem());
        xassert_str_contains($ps->feedback_text_at("contacts:2"), "Invalid email address");

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) ["id" => $this->pid2, "contacts" => ["estrin@usc.edu", "not an email"]]);
        xassert($ps->has_problem());
        xassert_str_contains($ps->feedback_text_at("contacts"), "Invalid email address");

        $nprow = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow, TESTSC_CONTACTS), $before);
    }

    function test_save_contacts_resolve_primary() {
        $u_atten = $this->conf->user_by_email("atten@_.com");

        $ps = new PaperStatus($this->u_estrin);
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu");
        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => "1", "contacts:1:email" => "gestrin@gusc.gedu", "contacts:1:active" => "1"]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["contacts"], true);

        $nprow1->invalidate_conflicts();
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu festrin@fusc.fedu");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->festrin_cid), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->gestrin_cid), 0);

        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => "1", "contacts:1:email" => "gestrin@gusc.gedu", "has_contacts:1:active" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), [], true);

        $nprow1->invalidate_conflicts();
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu festrin@fusc.fedu");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->festrin_cid), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->gestrin_cid), 0);

        $ps->save_paper_web(new Qrequest("POST", ["status:submit" => 1, "has_contacts" => "1", "contacts:1:email" => "festrin@fusc.fedu", "has_contacts:1:active" => 1]), $nprow1);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["contacts"], true);

        $nprow1->invalidate_conflicts();
        xassert_eqq(sorted_conflicts($nprow1, TESTSC_CONTACTS), "atten@_.com estrin@usc.edu");
        xassert_eqq($nprow1->conflict_type($u_atten), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($nprow1->conflict_type($this->festrin_cid), 0);
        xassert_eqq($nprow1->conflict_type($this->gestrin_cid), 0);
    }

    function test_save_conflicts_resolve_primary() {
        $nprow1 = $this->u_estrin->checked_paper_by_id($this->pid2);
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId]);

        $this->conf->qe("update ContactInfo set roles=1 where contactId=?", $this->festrin_cid);
        $this->conf->invalidate_caches("pc");

        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2, "pc_conflicts" => ["gestrin@gusc.gedu" => true]
        ]);
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["pc_conflicts"], true);

        $nprow1->invalidate_conflicts();
        xassert_eqq(self::pc_conflict_keys($nprow1), [$this->u_estrin->contactId, $this->u_varghese->contactId, $this->festrin_cid]);
    }

    function test_resolve_secondary_contact() {
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", [
            "status:submit" => 1, "title" => "Fun in the sun with G",
            "abstract" => "This is an abstract\r\n",
            "has_authors" => "1", "authors:1:name" => "Ethan Iverson",
            "authors:1:email" => "estrin@usc.edu",
            "has_contacts" => "1", "contacts:1:email" => "gestrin@gusc.gedu",
            "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert_paper_status($ps);
        xassert($ps->execute_save());

        $prow = $this->conf->checked_paper_by_id($ps->paperId);
        xassert(!!$prow);
        xassert($prow->conflict_type($this->gestrin_cid) === 0);
        xassert($prow->conflict_type($this->festrin_cid) >= CONFLICT_CONTACTAUTHOR);
    }

    function test_preserve_secondary_contact() {
        $u_gestrin = $this->conf->user_by_id($this->gestrin_cid);
        $ps = new PaperStatus($u_gestrin);
        xassert($ps->prepare_save_paper_web((new Qrequest("POST", [
            "status:submit" => 1, "title" => "Fun in the sun with G",
            "abstract" => "This is an abstract\r\n",
            "has_authors" => "1", "authors:1:name" => "Ethan Iverson",
            "authors:1:email" => "estrin@usc.edu", "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
        xassert_paper_status($ps);
        xassert($ps->execute_save());

        $prow = $this->conf->checked_paper_by_id($ps->paperId);
        xassert(!!$prow);
        xassert($prow->conflict_type($u_gestrin) >= CONFLICT_CONTACTAUTHOR);
    }

    function test_change_primary_existing_authors() {
        $u_shenker = $this->conf->checked_user_by_email("shenker@parc.xerox.com");
        $u_shenker2 = Contact::make_email($this->conf, "shenker2@parc.xerox.com")->store();
        $u_shenker3 = Contact::make_email($this->conf, "shenker3@parc.xerox.com")->store();
        $u_bajaj = $this->conf->checked_user_by_email("bajaj@parc.xerox.com");
        $u_bajaj2 = Contact::make_email($this->conf, "bajaj2@xerox-parc.net")->store();
        $this->conf->qe("insert into PaperConflict set paperId=30, contactId=?, conflictType=?",
            $u_shenker2->contactId, CONFLICT_CONTACTAUTHOR);

        $p30 = $this->u_estrin->checked_paper_by_id(30);
        // no primaries
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker3), 0);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), 0);

        (new ContactPrimary)->link($u_bajaj, $u_bajaj2);
        // bajaj -> bajaj2
        $p30->invalidate_conflicts();
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker3), 0);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), CONFLICT_AUTHOR);

        (new ContactPrimary)->link($u_bajaj, null);
        // no primaries
        $p30->invalidate_conflicts();
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker3), 0);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), 0);

        (new ContactPrimary)->link($u_shenker, $u_shenker2);
        // shenker -> shenker2
        $p30->invalidate_conflicts();
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker3), 0);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), 0);

        (new ContactPrimary)->link($u_shenker2, $u_shenker3);
        // shenker -> shenker3, shenker2 -> shenker3
        $p30->invalidate_conflicts();
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), 0);
        xassert_eqq($p30->conflict_type($u_shenker3), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), 0);

        (new ContactPrimary)->link($u_shenker2, null);
        // shenker -> shenker3
        $p30->invalidate_conflicts();
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), 0);
        xassert_eqq($p30->conflict_type($u_shenker3), CONFLICT_AUTHOR | CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), 0);

        (new ContactPrimary)->link($u_shenker, null);
        // no primaries
        $p30->invalidate_conflicts();
        xassert_eqq($p30->conflict_type($u_shenker), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_shenker2), 0);
        xassert_eqq($p30->conflict_type($u_shenker3), CONFLICT_CONTACTAUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj), CONFLICT_AUTHOR);
        xassert_eqq($p30->conflict_type($u_bajaj2), 0);
    }

    function test_content_text_signature() {
        $doc = DocumentInfo::make_content($this->conf, "ABCdefGHIjklMNO");
        xassert_eqq($doc->content_text_signature(), "starts with “ABCdefGH”");
        $doc = DocumentInfo::make_content($this->conf, "\x02\x00A\x80BCdefGHIjklMN");
        xassert_eqq($doc->content_text_signature(), "starts with “\\x02\\x00A\\x80BCde”");
        $doc = DocumentInfo::make_content($this->conf, "");
        xassert_eqq($doc->content_text_signature(), "is empty");

        $doc = DocumentInfo::make_content_file($this->conf, "/tmp/this-file-is-expected-not-to-exist.png.zip");
        ++Xassert::$disabled;
        $s = $doc->content_text_signature();
        --Xassert::$disabled;
        xassert_eqq($s, "cannot be loaded");
    }

    function test_banal() {
        $spects = $this->conf->setting("sub_banal") ?? Conf::$now - 10;
        $spects = max($spects, @filemtime(SiteLoader::resolve("src/banal")));
        $this->conf->save_setting("sub_banal", $spects, "letter;30;;6.5x9in");
        $this->conf->invalidate_caches("options");
        xassert_eq($this->conf->format_spec(DTYPE_SUBMISSION)->timestamp, $spects);

        $ps = new PaperStatus($this->conf->root_user());
        $ps->on_document_import(function ($dj, $dt, $pstatus) {
            if (is_string($dj->content_file ?? null) && !($dj instanceof DocumentInfo)) {
                $dj->content_file = SiteLoader::$root . "/" . $dj->content_file;
            }
        });
        $ps->save_paper_json(json_decode("{\"id\":3,\"submission\":{\"content_file\":\"test/sample50pg.pdf\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);
        xassert(ConfInvariants::test_document_inactive($this->conf));

        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $cf = new CheckFormat($this->conf, CheckFormat::RUN_NEVER);
        xassert_eqq($doc->npages($cf), 50);    // page count from PDF structure; no banal run

        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        xassert_eqq($doc->npages($cf), 50);    // ...even on reload

        // format checker still needs banal
        $cf_nec = new CheckFormat($this->conf, CheckFormat::RUN_IF_NECESSARY);
        $cf_nec->check_document($doc);
        xassert_eqq(join(" ", $cf_nec->problem_fields()), "pagelimit textblock");
        xassert(!$cf_nec->need_recheck());
        xassert($cf_nec->run_attempted());
        xassert_eq($paper3->pdfFormatStatus, -$spects);
        xassert_eqq($doc->npages($cf), 50);

        // change the format spec
        ++$spects;
        $this->conf->save_setting("sub_banal", $spects, "letter;30;;7.5x9in");
        $this->conf->invalidate_caches("options");

        // that requires rerunning banal because cached result was truncated
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $cf_nec->check_document($doc);
        xassert_eqq(join(" ", $cf_nec->problem_fields()), "pagelimit");
        xassert(!$cf_nec->need_recheck());
        xassert($cf_nec->run_attempted());

        // but then the result is cached
        $paper3->invalidate_documents();
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $cf_nec->check_document($doc);
        xassert_eqq(join(" ", $cf_nec->problem_fields()), "pagelimit");
        xassert(!$cf_nec->need_recheck());
        xassert(!$cf_nec->run_attempted());

        // new, short document
        $ps->save_paper_json(json_decode("{\"id\":3,\"submission\":{\"content_file\":\"etc/sample.pdf\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);

        // once the format is checked
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $cf_nec->check_document($doc);
        xassert_eqq(join(" ", $cf_nec->problem_fields()), "");
        xassert(!$cf_nec->need_recheck());
        xassert($cf_nec->run_attempted());

        // we can reuse the banal JSON output on another spec
        ++$spects;
        $this->conf->save_setting("sub_banal", $spects, "letter;1;;7.5x9in");
        $this->conf->invalidate_caches("options");

        $paper3->invalidate_documents();
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $cf_nec->check_document($doc);
        xassert_eqq(join(" ", $cf_nec->problem_fields()), "pagelimit");
        xassert(!$cf_nec->need_recheck());
        xassert(!$cf_nec->run_attempted());

        ++$spects;
        $this->conf->save_setting("sub_banal", $spects, "letter;2;;7.5x9in");
    }

    // With no format spec configured, a truncated cached checker result (for a
    // document with more than 48 pages) still suffices for page and word counts,
    // so list rendering does not rerun the checker.
    function test_banal_nospec_cached_wordcount() {
        $old_spects = $this->conf->setting("sub_banal");
        $old_specdata = $this->conf->setting_data("sub_banal");
        $this->conf->save_setting("sub_banal", null);
        $this->conf->invalidate_caches("options");
        xassert_eqq($this->conf->format_spec(DTYPE_SUBMISSION)->timestamp, 0);

        $ps = new PaperStatus($this->conf->root_user());
        $ps->on_document_import(function ($dj, $dt, $pstatus) {
            if (is_string($dj->content_file ?? null) && !($dj instanceof DocumentInfo)) {
                $dj->content_file = SiteLoader::$root . "/" . $dj->content_file;
            }
        });
        $ps->save_paper_json(json_decode("{\"id\":3,\"submission\":{\"content_file\":\"test/sample50pg.pdf\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);

        // drop any cached checker result so the first word count runs the checker
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $doc->set_prop("banal", null);
        $doc->save_prop();
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $runcount = CheckFormat::$runcount;
        $cf = new CheckFormat($this->conf, CheckFormat::RUN_IF_NECESSARY);
        $nw = $doc->nwords($cf);
        xassert($cf->run_attempted());
        xassert_eqq(CheckFormat::$runcount, $runcount + 1);
        xassert_gt($nw, 0);
        xassert_eqq($doc->npages($cf), 50);

        // the cached result is truncated, but there is no spec to re-verify
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $cf = new CheckFormat($this->conf, CheckFormat::RUN_IF_NECESSARY);
        xassert_eqq($doc->nwords($cf), $nw);
        xassert(!$cf->run_attempted());
        xassert(!$cf->need_recheck());
        xassert_eqq(CheckFormat::$runcount, $runcount + 1);

        // a list showing word count does not rerun the checker either
        Conf::$blocked_time = 0.0;
        $col = PaperColumn::make($this->conf, $this->conf->paper_columns("wordcount", $this->u_chair)[0]);
        $pl = new PaperList("empty", new PaperSearch($this->u_chair, "3"));
        xassert($col->prepare($pl, FieldRender::CFLIST));
        xassert(!$col->content_empty($pl, $paper3));
        xassert_eqq($col->content($pl, $paper3), (string) $nw);
        xassert_eqq($col->json($pl, $paper3), $nw);
        xassert_eqq(CheckFormat::$runcount, $runcount + 1);

        $this->conf->save_setting("sub_banal", $old_spects, $old_specdata);
        $this->conf->invalidate_caches("options");
    }

    // Two format-checker runs on the same document must not proceed at once:
    // whoever claims the `__banal.PID.DOCID` lease runs `banal`, and the other
    // is refused. We widen the window by pointing the checker at a `pdftohtml`
    // wrapper that stalls for a few seconds (see test/slow-pdftohtml.sh), launch
    // a real second process that grabs the lease, then confirm an in-process run
    // on the same document is turned away.
    function test_banal_concurrent_lease() {
        $spects = max($this->conf->setting("sub_banal") ?? Conf::$now - 10,
                      @filemtime(SiteLoader::resolve("src/banal")));
        ++$spects;
        $this->conf->save_setting("sub_banal", $spects, "letter;30;;6.5x9in");
        $this->conf->invalidate_caches("options");

        // give paper 3 a fresh submission so `banal` must actually run (no cache)
        $ps = new PaperStatus($this->conf->root_user());
        $ps->on_document_import(function ($dj, $dt, $pstatus) {
            if (is_string($dj->content_file ?? null) && !($dj instanceof DocumentInfo)) {
                $dj->content_file = SiteLoader::$root . "/" . $dj->content_file;
            }
        });
        $ps->save_paper_json(json_decode("{\"id\":3,\"submission\":{\"content_file\":\"etc/sample.pdf\",\"type\":\"application/pdf\"}}"));
        xassert_paper_status($ps);

        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        $doc = $paper3->document(DTYPE_SUBMISSION);
        $sid = $doc->paperStorageId;
        $banal_key = "__banal.3.{$sid}";

        // drop any cached banal result so both runs actually invoke `banal`
        // (an earlier test may have checked this same document)
        $doc->set_prop("banal", null);
        $doc->save_prop();

        // point the checker at a slow `pdftohtml`; the DB override is visible to
        // the subprocess too
        $slow = SiteLoader::resolve("test/slow-pdftohtml.sh");
        $this->conf->save_setting("opt.pdftohtmlCommand", 1, $slow);
        $this->conf->refresh_settings();
        $this->conf->qe("delete from Settings where name=?", $banal_key);
        Conf::$blocked_time = 0.0; // ensure we can start new banals

        // launch a background format check on the same document; it runs on its
        // own until we drive it to completion below
        $subp = (new Subprocess([
            "php", "batch/checkformat.php",
            "--config", SiteLoader::resolve("test/options.php"),
            "-p", "3"
        ], SiteLoader::$root));
        $subp->start();

        // wait until that run has claimed the lease (it does so before running banal)
        $claimed = false;
        for ($i = 0; $i !== 100 && !$claimed; ++$i) {
            usleep(50000);
            $claimed = $this->conf->fetch_value("select value from Settings where name=?", $banal_key) !== null;
        }
        xassert($claimed);

        // an in-process check on the same document must now be refused
        $cf = new CheckFormat($this->conf, CheckFormat::RUN_ALWAYS);
        $cf->check_document($doc);
        xassert(!$cf->check_ok());
        xassert(!$cf->run_attempted());
        xassert_str_contains($cf->full_feedback_text(), "Concurrent format checker run in progress");

        // the background run should have won the lease and completed
        $bj = json_decode($subp->run()->stdout);
        xassert($bj !== null);
        if ($bj !== null) {
            xassert($bj->ok);
            xassert_eqq($bj->docid, $sid);
        }

        // the lease is released once the winning run finishes
        xassert_eqq($this->conf->fetch_value("select value from Settings where name=?", $banal_key), null);

        // restore configuration
        $this->conf->save_setting("opt.pdftohtmlCommand", null);
        $this->conf->refresh_settings();
    }

    function test_option_name_parens() {
        $options = $this->conf->setting_json("options");
        xassert(!array_filter((array) $options, function ($o) { return $o->id === 3; }));
        $options[] = (object) ["id" => 3, "name" => "Supervisor(s)", "type" => "text", "order" => 3];
        $this->conf->save_setting("options", 1, json_encode($options));
        $this->conf->invalidate_caches("options");

        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode("{\"id\":3,\"Supervisor(s)\":\"fart fart barf barf\"}"));
        xassert_paper_status($ps);
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        xassert(!!$paper3->option(3));
        xassert_eqq($paper3->option(3)->value, 1);
        xassert_eqq($paper3->option(3)->data(), "fart fart barf barf");

        $ps->save_paper_json(json_decode("{\"id\":3,\"Supervisor\":\"fart fart bark bark\"}"));
        xassert_paper_status($ps);
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        xassert(!!$paper3->option(3));
        xassert_eqq($paper3->option(3)->value, 1);
        xassert_eqq($paper3->option(3)->data(), "fart fart bark bark");

        $ps->save_paper_json(json_decode("{\"id\":3,\"Supervisors\":\"farm farm bark bark\"}"));
        xassert_paper_status($ps);
        $paper3 = $this->u_estrin->checked_paper_by_id(3);
        xassert(!!$paper3->option(3));
        xassert_eqq($paper3->option(3)->value, 1);
        xassert_eqq($paper3->option(3)->data(), "farm farm bark bark");
    }

    function test_author_mail_lacks_review_info() {
        // mail to authors does not include information that only reviewers can see
        // (this matters when an author is also a reviewer)
        MailChecker::clear();
        $estrin_14_rrow = save_review(14, $this->u_estrin, ["overAllMerit" => 5, "revexp" => 1, "papsum" => "Summary 1", "comaut" => "Comments 1", "ready" => false]);
        xassert($estrin_14_rrow);
        $estrin_14_rid = $estrin_14_rrow->reviewId;
        save_review(14, $this->u_varghese, ["ovemer" => 5, "revexp" => 2, "papsum" => "Summary V", "comaut" => "Comments V", "compc" => "PC V", "ready" => true]);
        $paper14 = $this->u_estrin->checked_paper_by_id(14);
        HotCRPMailer::send_contacts("@rejectnotify", $paper14);
        MailChecker::check_db("test05-reject14-1");
        xassert_assign($this->conf->root_user(), "action,paper,user\ncontact,14,varghese@ccrc.wustl.edu");
        $paper14 = $this->u_estrin->checked_paper_by_id(14);
        HotCRPMailer::send_contacts("@rejectnotify", $paper14);
        MailChecker::check_db("test05-reject14-2");
    }

    function test_paper_page_redirects() {
        $qreq = TestQreq::get_page("paper/0123")->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof Redirection);
        xassert_eqq($pr->url, "/paper/123");

        $qreq = TestQreq::get_page("paper", ["p" => "0123"])->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof Redirection);
        xassert_eqq($pr->url, "/paper/123");

        $qreq = TestQreq::get_page("review/0123")->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof Redirection);
        xassert_eqq($pr->url, "/review/123");

        $qreq = TestQreq::get_page("review", ["p" => "0123"])->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof Redirection);
        xassert_eqq($pr->url, "/review/123");

        $qreq = TestQreq::get_page("paper/3")->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof PaperRequest);
        $estrin_14_rid = $this->conf->checked_paper_by_id(14)->checked_review_by_user($this->u_estrin)->reviewId;

        $qreq = TestQreq::get_page("paper", ["r" => $estrin_14_rid])->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof Redirection);
        xassert_eqq($pr->url, "/paper/14?r={$estrin_14_rid}");

        $qreq = TestQreq::get_page("paper", ["r" => $estrin_14_rid])->set_user($this->u_varghese);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof Redirection);
        xassert_eqq($pr->url, "/paper/14?r={$estrin_14_rid}");

        $qreq = TestQreq::get_page("paper", ["r" => $estrin_14_rid])->set_user($this->u_nobody);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof FailureReason);
        xassert($pr["missingId"]);

        // unparseable id in path => 404, not silent fall-through
        $qreq = TestQreq::get_page("paper/abc")->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof FailureReason);
        xassert_eqq($pr["invalidId"], "paper");
        xassert_eqq($pr->response_code(), 404);

        $qreq = TestQreq::get_page("paper/10r0")->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof FailureReason);
        xassert_eqq($pr->response_code(), 404);

        // path conflicts with `p` parameter => 404, not a redirect to `p`
        $qreq = TestQreq::get_page("paper/3", ["p" => "4"])->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof FailureReason);
        xassert_eqq($pr["conflictingId"], "paper");
        xassert_eqq($pr->response_code(), 404);
        xassert_str_contains(MessageSet::feedback_text($pr->message_list()), "‘3’ and ‘4’");

        // agreeing path and `p` are fine
        $qreq = TestQreq::get_page("paper/3", ["p" => "3"])->set_user($this->u_estrin);
        $pr = PaperRequest::make($qreq, false);
        xassert($pr instanceof PaperRequest);
    }

    function test_conditional_fields() {
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
    "sf": [
        {
            "id": "new", "name": "Submission Type", "type": "radio",
            "order": 1,
            "values": [
                {"id": 1, "name": "First"},
                {"id": 2, "name": "Second"}
            ]
        },
        {
            "id": "new", "name": "First Text", "type": "text",
            "order": 2, "presence": "custom", "condition": "SubTyp:First",
            "required": "register"
        }
    ],
    "sf_abstract": "optional"
}');
        xassert($sv->execute());
        $o1 = $this->conf->options()->find("Submission Type");
        $o2 = $this->conf->options()->find("First Text");

        $ps = new PaperStatus($this->u_sally);
        $ps->save_paper_json((object) [
            "id" => "new",
            "title" => "Conditional Field Test",
            "abstract" => "This is my submission",
            "authors" => [
                (object) ["name" => "Deborah", "email" => $this->u_sally->email]
            ],
            "submission_type" => "First",
            "first_text" => "Feck"
        ]);
        xassert_paper_status($ps);
        $prow = $this->u_sally->checked_paper_by_id($ps->paperId);
        xassert_eqq($prow->title(), "Conditional Field Test");
        xassert_eqq($prow->option($o1)->value, 1);
        xassert_eqq($prow->option($o2)->data(), "Feck");

        // Value of non-included conditional field ignored
        $ps->save_paper_json((object) [
            "id" => $prow->paperId,
            "submission_type" => "Second",
            "first_text" => "Fick"
        ]);
        xassert_paper_status($ps);
        $prow = $this->u_sally->checked_paper_by_id($ps->paperId);
        xassert_eqq($prow->title(), "Conditional Field Test");
        xassert_eqq($prow->option($o1)->value, 2);
        xassert_eqq($prow->option($o2)->data(), "Feck");
    }

    function test_if_unmodified_since() {
        $p2 = $this->conf->checked_paper_by_id(2);
        $p2au = $this->conf->checked_user_by_email("micke@cdt.luth.se");
        $p2_title = $p2->title();
        $p2_abstract = $p2->abstract();
        $p2_modified_at = $p2->timeModified;

        $ps = new PaperStatus($p2au);
        $x = $ps->save_paper_web(new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "{$p2_title}?",
            "abstract" => $p2_abstract,
            "status:if_unmodified_since" => $p2_modified_at
        ]), $p2);
        xassert_eqq($x, 2);

        $p2b = $this->conf->checked_paper_by_id(2);
        xassert_eqq($p2b->title, "{$p2_title}?");
        xassert_eqq($p2b->abstract, $p2_abstract);
        xassert_neqq($p2b->timeModified, $p2_modified_at);

        $ps = new PaperStatus($p2au);
        $qreq = new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "{$p2_title}??",
            "abstract" => "{$p2_abstract}??",
            "status:if_unmodified_since" => $p2_modified_at
        ]);
        $x = $ps->save_paper_web($qreq, $p2b);
        xassert_eqq($x, false);
        xassert($ps->has_error_at("status:if_unmodified_since"));
        $fl = $ps->changed_fields_qreq($qreq, $p2b);
        xassert_eqq(count($fl), 2);
        xassert_eqq($fl[0]->formid, "title");
        xassert_eqq($fl[1]->formid, "abstract");

        $ps = new PaperStatus($p2au);
        $qreq = new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "{$p2_title}??",
            "abstract" => "{$p2_abstract}??",
            "status:if_unmodified_since" => $p2_modified_at,
            "status:changed" => "title",
            "status:unchanged" => "abstract"
        ]);
        $x = $ps->save_paper_web($qreq, $p2b);
        xassert_eqq($x, false);
        xassert($ps->has_error_at("status:if_unmodified_since"));
        $ps->strip_unchanged_fields_qreq($qreq, $p2b);
        $fl = $ps->changed_fields_qreq($qreq, $p2b);
        xassert_eqq(count($fl), 1);
        xassert_eqq($fl[0]->formid, "title");
    }

    function test_submit_noneditable_submission() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "submission",
            "sf/1/edit_condition" => "NONE"
        ]);
        xassert($sv->execute());

        $p2au = $this->conf->checked_user_by_email("micke@cdt.luth.se");
        $ps = new PaperStatus($p2au);
        $qreq = new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "This paper should not be submitted",
            "abstract" => "Though it has an abstract",
            "has_authors" => "1",
            "authors:1:name" => "David Attenborough", "authors:1:email" => "atten@_.com",
            "authors:2:name" => "Géborah Géstrin", "authors:2:email" => "gestrin@gusc.gedu"
        ]);
        xassert($ps->prepare_save_paper_web($qreq, null));
        xassert_eqq($ps->decorated_feedback_text(), "Submission: Entry required to complete submission\n");
        xassert($ps->execute_save());

        $newprow = $this->conf->checked_paper_by_id($ps->paperId);
        xassert(!!$newprow);
        xassert(!$this->conf->option_by_id(DTYPE_SUBMISSION)->test_editable($newprow));
        xassert_le($newprow->timeSubmitted ?? 0, 0);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "submission",
            "sf/1/edit_condition" => ""
        ]);
        xassert($sv->execute());

        $newprow = $this->conf->checked_paper_by_id($ps->paperId);
        xassert($this->conf->option_by_id(DTYPE_SUBMISSION)->test_editable($newprow));
    }

    function test_deadline_exempt_field() {
        $conf = $this->conf;
        $abstract = $conf->option_by_id(PaperOption::ABSTRACTID);
        $title = $conf->option_by_id(PaperOption::TITLEID);
        xassert(!$abstract->deadline_exempt());
        xassert(!$title->deadline_exempt());
        xassert($conf->option_by_id(PaperOption::CONTACTSID)->deadline_exempt());

        // register a draft and a submission while the deadline is open
        $old_sub_sub = $conf->setting("sub_sub");
        $conf->save_refresh_setting("sub_sub", Conf::$now + 100);
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", [
            "title" => "Draft that will miss the deadline",
            "abstract" => "Draft abstract",
            "has_authors" => "1",
            "authors:1:name" => "Deborah Estrin", "authors:1:email" => "estrin@usc.edu"
        ]);
        xassert($ps->prepare_save_paper_web($qreq, null));
        xassert($ps->execute_save());
        $draft_pid = $ps->paperId;
        $draft = $this->u_estrin->checked_paper_by_id($draft_pid);
        xassert_le($draft->timeSubmitted, 0);

        $ps = new PaperStatus($this->u_estrin);
        $qreq = (new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "Submission edited after the deadline",
            "abstract" => "Submitted abstract",
            "has_authors" => "1",
            "authors:1:name" => "Deborah Estrin", "authors:1:email" => "estrin@usc.edu",
            "has_submission" => 1
        ]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf");
        xassert($ps->prepare_save_paper_web($qreq, null));
        xassert_paper_status($ps);
        xassert($ps->execute_save());
        $sub_pid = $ps->paperId;
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert($prow->timeSubmitted > 0);

        // abstract becomes editable for a week after the resubmission deadline
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "abstract",
            "sf/1/edit_condition" => "before:resubmit+1w"
        ]);
        xassert($sv->execute());
        $abstract = $conf->option_by_id(PaperOption::ABSTRACTID);
        $title = $conf->option_by_id(PaperOption::TITLEID);
        xassert($abstract->deadline_exempt());
        xassert(!$title->deadline_exempt());

        // deadline passes
        $conf->save_refresh_setting("sub_sub", Conf::$now - 100);
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert(!$this->u_estrin->can_edit_paper($prow));
        xassert($this->u_estrin->can_edit_option($prow, $abstract));
        xassert($this->u_estrin->can_edit_option($prow, $title));

        // abstract can be changed
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["abstract" => "Abstract changed after the deadline"]);
        xassert($ps->prepare_save_paper_web($qreq, $prow));
        xassert(!$ps->has_error());
        xassert($ps->execute_save());
        xassert($ps->has_change_at("abstract"));
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert_eqq($prow->abstract(), "Abstract changed after the deadline");
        xassert($prow->timeSubmitted > 0);

        // title cannot
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["title" => "Title changed after the deadline"]);
        xassert(!$ps->prepare_save_paper_web($qreq, $prow));
        xassert($ps->has_error_at("status:submitted"));
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert_eqq($prow->title, "Submission edited after the deadline");

        // the draft has missed its own deadline, so the extension does not apply
        $draft = $this->u_estrin->checked_paper_by_id($draft_pid);
        xassert(!$this->u_estrin->can_edit_option($draft, $abstract));
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["abstract" => "Draft abstract changed after the deadline"]);
        xassert($ps->prepare_save_paper_web($qreq, $draft));
        xassert(!$ps->has_change());
        $ps = (new PaperStatus($this->u_estrin))->set_ignore_unwritable_fields(false);
        xassert(!$ps->prepare_save_paper_web($qreq, $draft));
        xassert($ps->has_error_at("abstract"));
        $draft = $this->u_estrin->checked_paper_by_id($draft_pid);
        xassert_eqq($draft->abstract(), "Draft abstract");

        // the extension expires
        $conf->save_refresh_setting("sub_sub", Conf::$now - 86400 * 8);
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert(!$this->u_estrin->can_edit_option($prow, $abstract));
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["abstract" => "Abstract changed too late"]);
        xassert($ps->prepare_save_paper_web($qreq, $prow));
        xassert(!$ps->has_change());
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert_eqq($prow->abstract(), "Abstract changed after the deadline");

        // an open-ended condition is editable indefinitely...
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "abstract",
            "sf/1/edit_condition" => "after:submit"
        ]);
        xassert($sv->execute());
        $abstract = $conf->option_by_id(PaperOption::ABSTRACTID);
        xassert($abstract->deadline_exempt());
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert($this->u_estrin->can_edit_option($prow, $abstract));
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["abstract" => "Abstract changed after submit"]);
        xassert($ps->prepare_save_paper_web($qreq, $prow));
        xassert(!$ps->has_error());
        xassert($ps->execute_save());
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert_eqq($prow->abstract(), "Abstract changed after submit");

        // ...but not on a frozen submission
        $old_sub_freeze = $conf->setting("sub_freeze");
        $conf->save_refresh_setting("sub_freeze", 1);
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert($this->u_estrin->perm_edit_paper_state($prow)["frozen"]);
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["abstract" => "Abstract changed while frozen"]);
        xassert(!$ps->prepare_save_paper_web($qreq, $prow));
        xassert($ps->has_error_at("status:submitted"));
        $conf->save_refresh_setting("sub_freeze", $old_sub_freeze);

        // ...or a withdrawn one
        $conf->qe("update Paper set timeWithdrawn=?, timeSubmitted=-timeSubmitted where paperId=?", Conf::$now, $sub_pid);
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert($prow->timeWithdrawn > 0);
        xassert($this->u_estrin->perm_edit_paper_state($prow)["withdrawn"]);
        $ps = new PaperStatus($this->u_estrin);
        $qreq = new Qrequest("POST", ["abstract" => "Abstract changed while withdrawn"]);
        xassert(!$ps->prepare_save_paper_web($qreq, $prow));
        xassert($ps->has_error_at("status:withdrawn"));
        $prow = $this->u_estrin->checked_paper_by_id($sub_pid);
        xassert_eqq($prow->abstract(), "Abstract changed after submit");

        // restore
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "abstract",
            "sf/1/edit_condition" => ""
        ]);
        xassert($sv->execute());
        xassert(!$conf->option_by_id(PaperOption::ABSTRACTID)->deadline_exempt());
        $conf->save_refresh_setting("sub_sub", $old_sub_sub);
        foreach ([$draft_pid, $sub_pid] as $pid) {
            $conf->qe("delete from Paper where paperId=?", $pid);
            $conf->qe("delete from PaperConflict where paperId=?", $pid);
            $conf->qe("delete from PaperOption where paperId=?", $pid);
            $conf->qe("delete from PaperStorage where paperId=?", $pid);
        }
    }

    function test_new_paper_random_pids() {
        $this->conf->save_refresh_setting("random_pids", 1);
        $next_pid = $this->conf->fetch_ivalue("select max(paperId)+1 from Paper");

        $ntries = 0;
        while ($ntries < 20) {
            // Try 20 times to insert a paper. It's very unlikely all 20 random
            // IDs will be sequentially assigned
            $ps = new PaperStatus($this->u_estrin);
            $title = "New paper with random ID #" . ($ntries + 1);

            xassert($ps->prepare_save_paper_web((new Qrequest("POST", ["status:submit" => 1, "title" => $title, "abstract" => "This is an abstract\r\n", "has_authors" => "1", "authors:1:name" => "Ethan Iverson", "authors:1:email" => "iverson@_.com", "has_submission" => 1]))->set_file_content("submission:file", "%PDF-2", null, "application/pdf"), null));
            xassert_paper_status($ps);
            xassert($ps->has_change_at("title"));
            xassert($ps->has_change_at("abstract"));
            xassert($ps->has_change_at("authors"));
            xassert($ps->has_change_at("contacts"));
            xassert($ps->execute_save());
            xassert_paper_status_saved_nonrequired($ps);

            $newpaper = $this->u_estrin->checked_paper_by_id($ps->paperId);
            xassert($newpaper);
            xassert_eqq($newpaper->title, $title);
            xassert_eqq($newpaper->abstract, "This is an abstract");
            xassert_eqq($newpaper->abstract(), "This is an abstract");
            xassert_eqq(count($newpaper->author_list()), 1);
            $aus = $newpaper->author_list();
            xassert_eqq($aus[0]->firstName, "Ethan");
            xassert_eqq($aus[0]->lastName, "Iverson");
            xassert_eqq($aus[0]->email, "iverson@_.com");
            xassert($newpaper->timeSubmitted > 0);
            xassert($newpaper->timeWithdrawn <= 0);
            xassert_eqq($newpaper->conflict_type($this->u_estrin), CONFLICT_CONTACTAUTHOR);

            if ($ps->paperId !== $next_pid) {
                break;
            }
            ++$next_pid;
        }

        xassert_lt($ntries, 20);
    }

    function test_adopt_author_nea() {
        $u_agnes = Contact::make_email($this->conf, "agnes@martin.ca")->store();
        xassert_eqq($u_agnes->firstName, "");
        xassert_eqq($u_agnes->lastName, "");
        xassert_eqq($u_agnes->affiliation, "");

        $cdb_agnes = $this->conf->cdb_user_by_email("agnes@martin.ca");
        xassert(!$cdb_agnes || $cdb_agnes->firstName === "");

        $ps = new PaperStatus($u_agnes);
        $ps->save_paper_web(new Qrequest("POST", [
            "title" => "I Love the Whole World",
            "abstract" => "Beauty and perfection are the same. They never occur without happiness.",
            "has_authors" => "1",
            "authors:1:name" => "Agnes Martin",
            "authors:1:email" => "agnes@martin.ca",
            "authors:1:affiliation" => "Taos Institute"
        ]), null);
        xassert_paper_status($ps);

        xassert_eqq($u_agnes->firstName, "Agnes");
        xassert_eqq($u_agnes->lastName, "Martin");
        xassert_eqq($u_agnes->affiliation, "Taos Institute");
        $u_agnes = $this->conf->fresh_user_by_email("agnes@martin.ca");
        xassert_eqq($u_agnes->firstName, "Agnes");
        xassert_eqq($u_agnes->lastName, "Martin");
        xassert_eqq($u_agnes->affiliation, "Taos Institute");
        $cdb_agnes = $this->conf->fresh_cdb_user_by_email("agnes@martin.ca");
        xassert(!$cdb_agnes || $cdb_agnes->firstName === "Agnes");
    }

    function test_newly_present_option() {
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "sf": [
                {"name": "Include thing", "id": "new", "order": 100, "type": "checkbox"},
                {"name": "Thing", "id": "new", "order": 101, "type": "checkbox", "required": "submit", "condition": "IncThi:yes"}
            ]
        }');
        xassert($sv->execute());
        $o1 = $this->conf->options()->option_by_key("Include thing");
        $o2 = $this->conf->options()->option_by_key("Thing");
        xassert($o1 && $o2);

        // can change submitted paper
        $p2 = $this->conf->checked_paper_by_id(2);
        $p2au = $this->conf->checked_user_by_email("micke@cdt.luth.se");
        $p2_title = $p2->title();
        xassert_gt($p2->timeSubmitted, 0);

        $ps = new PaperStatus($p2au);
        $x = $ps->save_paper_web(new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "{$p2_title}?"
        ]), $p2);
        xassert_eqq($x, 2);

        // make it so this submitted paper lacks a required field
        $this->conf->qe("insert into PaperOption set paperId=?, optionId=?, value=1", 2, $o1->id);

        // it should be OK to update the paper despite the missing field
        $p2 = $this->conf->checked_paper_by_id(2);
        $x = $ps->save_paper_web(new Qrequest("POST", [
            "status:submit" => 1,
            "title" => "{$p2_title}??"
        ]), $p2);
        xassert_eqq($x, 2);

        // remove the option
        $this->conf->qe("delete from PaperOption where paperId=? and optionId=?", 2, $o1->id);

        // but if the change we want to make *introduces* a new field that
        // isn't ready, reject the change altogether
        $p2 = $this->conf->checked_paper_by_id(2);
        $x = $ps->save_paper_web(new Qrequest("POST", [
            "status:submit" => 1,
            "title" => $p2_title,
            "has_opt{$o1->id}" => 1,
            "opt{$o1->id}" => 1
        ]), $p2);
        xassert_eqq($x, false);

        // remove newly-added options
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $o1->id,
            "sf/1/delete" => 1,
            "sf/2/id" => $o2->id,
            "sf/2/delete" => 1
        ]);
        xassert($sv->execute());
    }

    function test_missing_required_field_reported_once() {
        // add a required-for-submit field after paper 2 was submitted
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "sf": [
                {"name": "Count", "id": "new", "order": 100, "type": "numeric", "required": "submit"}
            ]
        }');
        xassert($sv->execute());
        $o = $this->conf->options()->option_by_key("Count");
        xassert(!!$o);

        $p2 = $this->conf->checked_paper_by_id(2);
        $p2au = $this->conf->checked_user_by_email("micke@cdt.luth.se");
        xassert_gt($p2->timeSubmitted, 0);
        xassert(!$p2->option($o));

        // the web form sends the field present but empty; the empty value is
        // refused and the missing old value is re-checked, and the field must
        // be reported as required exactly once
        $ps = new PaperStatus($p2au);
        $x = $ps->save_paper_web(new Qrequest("POST", [
            "status:submit" => 1,
            "title" => $p2->title(),
            "has_opt{$o->id}" => 1,
            "opt{$o->id}" => ""
        ]), $p2);
        xassert_eqq($x, 2);
        $n = 0;
        foreach ($ps->message_list() as $mi) {
            if (str_contains($mi->message, "Entry required to complete")) {
                ++$n;
            }
        }
        xassert_eqq($n, 1);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $o->id,
            "sf/1/delete" => 1
        ]);
        xassert($sv->execute());
    }

    function test_implausible_email_no_contact() {
        $bad_email = "implausible@test.invalid";
        xassert(validate_email($bad_email));
        xassert(!Contact::is_plausible_author_email($bad_email, true));
        xassert(!$this->conf->fresh_user_by_email($bad_email));

        // implausible email in author list should not create ContactInfo
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "authors" => [
                (object) ["name" => "Deborah Estrin", "email" => "estrin@usc.edu"],
                (object) ["name" => "Implausible Author", "email" => $bad_email]
            ]
        ]);
        xassert($ps->has_problem());
        xassert(!$this->conf->fresh_user_by_email($bad_email));

        // implausible email in contact list should not create ContactInfo
        $bad_email = "whatever@inria.f";
        $ps = new PaperStatus($this->u_estrin);
        $ps->save_paper_json((object) [
            "id" => $this->pid2,
            "contacts" => ["estrin@usc.edu", $bad_email]
        ]);
        xassert($ps->has_problem());
        xassert(!$this->conf->fresh_user_by_email($bad_email));
    }

    function test_freeze_create_and_submit() {
        $this->conf->save_refresh_setting("sub_freeze", 1);
        xassert($this->conf->unnamed_submission_round()->freeze);

        // The underlying model (PaperStatus) accepts a new paper that is created
        // and submitted in a single step, via both the web and JSON paths.
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json(json_decode('{
            "id": "new", "title": "Frozen JSON create-and-submit",
            "abstract": "Abstract.\n",
            "authors": [{"name": "Ethan Iverson", "email": "iverson@_.com"}],
            "submission": {"content": "%PDF-2.0\n", "type": "application/pdf"},
            "status": {"submitted": true}
        }')));
        xassert_paper_status($ps);
        xassert($ps->paperId > 0);
        $newpaper = $this->u_estrin->checked_paper_by_id($ps->paperId);
        xassert($newpaper->timeSubmitted > 0);

        // The paper-edit page must accept the same one-step create-and-submit.
        MailChecker::clear();
        $qreq = TestQreq::post([
            "update" => 1, "status:submit" => 1, "has_status:submit" => 1,
            "title" => "Frozen web create-and-submit", "abstract" => "Abstract\r\n",
            "has_authors" => "1", "authors:1:name" => "Ethan Iverson",
            "authors:1:email" => "iverson@_.com", "has_submission" => 1
        ])->set_file_content("submission:file", "%PDF-2", null, "application/pdf");
        $pp = new Paper_Page($this->u_estrin, $qreq);
        $pp->prow = PaperInfo::make_new($this->u_estrin, "");
        $qreq->set_paper($pp->prow);
        // On success `handle_update` redirects (throws Redirection); the bug
        // instead aborts the save and returns without redirecting.
        $redirected = false;
        try {
            $pp->handle_update();
        } catch (Redirection $redir) {
            $redirected = true;
        }
        xassert($redirected);
        xassert($pp->ps->paperId > 0);
        $newpaper = $this->u_estrin->checked_paper_by_id($pp->ps->paperId);
        xassert($newpaper->timeSubmitted > 0);
        MailChecker::clear();

        $this->conf->save_refresh_setting("sub_freeze", null);
    }

    function test_post_deadline_update_render() {
        $t0 = Conf::$now;
        $this->conf->save_refresh_setting("sub_freeze", null);
        $this->conf->save_refresh_setting("sub_open", 1);
        $this->conf->save_refresh_setting("sub_sub", $t0 + 1000);

        // create a draft paper while the deadline is open
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json(json_decode('{
            "id": "new", "title": "Original title", "abstract": "Original abstract.\n",
            "authors": [{"name": "Deborah Estrin", "email": "estrin@usc.edu"}],
            "submission": {"content": "%PDF-2.0\n", "type": "application/pdf"},
            "status": {"draft": true}
        }')));
        $pid = $ps->paperId;
        xassert($pid > 0);
        xassert_eqq($this->conf->checked_paper_by_id($pid)->conflict_type($this->u_estrin) & CONFLICT_AUTHOR, CONFLICT_AUTHOR);

        // advance time past the submission deadline
        Conf::advance_current_time($t0 + 2000);
        xassert(!$this->conf->unnamed_submission_round()->time_edit(false, true));
        $mtime = $this->conf->checked_paper_by_id($pid)->timeModified;
        xassert($mtime > 0 && $mtime < Conf::$now);

        // author attempts to change the title after the deadline
        MailChecker::clear();
        $qreq = TestQreq::post_page("paper", [
            "update" => 1, "p" => $pid, "m" => "edit", "has_authors" => 1,
            "title" => "Sneaky post-deadline title", "abstract" => "Original abstract.\r\n",
            "authors:1:name" => "Deborah Estrin", "authors:1:email" => "estrin@usc.edu"
        ])->set_user($this->u_estrin);
        $rc = RenderCapture::make($qreq);
        $html = Render_Batch::normalize($rc->content);
        MailChecker::clear();

        // (1) the rejected save did not modify the paper
        xassert_eqq($this->u_estrin->checked_paper_by_id($pid)->timeModified, $mtime);

        // (2) the page shows an error message blaming the deadline
        xassert_match($html, '/class="[^"]*is-error[^"]*">[^<]*deadline/i');

        // (3) post-deadline, the request is discarded: the fields show the stored
        // value, not the attempted one. (useRequest redisplay is exercised
        // separately, where editing is still possible.)
        xassert_str_contains($html, "Original title");
        xassert_not_str_contains($html, "Sneaky post-deadline title");

        $this->conf->save_refresh_setting("sub_sub", Conf::$now + 100);
    }

    function test_rejected_field_redisplays_request() {
        // a whole-number submission field
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1, "sf/1/name" => "Difficulty", "sf/1/id" => "new",
            "sf/1/order" => 100, "sf/1/type" => "numeric"
        ]);
        xassert($sv->execute());
        $opt = $this->conf->options()->find("Difficulty");
        xassert(!!$opt);
        $fid = "opt{$opt->id}";

        // deadline open so the paper is editable
        $this->conf->save_refresh_setting("sub_open", 1);
        $this->conf->save_refresh_setting("sub_sub", Conf::$now + 1000);

        // create a draft with a valid Difficulty
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->prepare_save_paper_web(Qrequest::make("POST", [
            "title" => "Rejected-field original", "abstract" => "Original abstract.\r\n",
            "has_authors" => 1, "authors:1:name" => "Deborah Estrin",
            "authors:1:email" => "estrin@usc.edu",
            "has_{$fid}" => 1, $fid => "5"
        ]), null));
        xassert($ps->execute_save());
        $pid = $ps->paperId;
        xassert($pid > 0);
        xassert_eqq($this->conf->checked_paper_by_id($pid)->option($opt->id)->value, 5);

        // author submits a new title AND an invalid (non-numeric) Difficulty
        MailChecker::clear();
        $qreq = TestQreq::post_page("paper", [
            "update" => 1, "p" => $pid, "m" => "edit",
            "title" => "Rejected-field attempted title",
            "abstract" => "Original abstract.\r\n",
            "has_authors" => 1, "authors:1:name" => "Deborah Estrin",
            "authors:1:email" => "estrin@usc.edu",
            "has_{$fid}" => 1, $fid => "not a number"
        ])->set_user($this->u_estrin);
        $rc = RenderCapture::make($qreq);
        $html = Render_Batch::normalize($rc->content);
        MailChecker::clear();

        // the field rejection blocked the save: nothing was stored
        $prow = $this->conf->checked_paper_by_id($pid);
        xassert_eqq($prow->title, "Rejected-field original");
        xassert_eqq($prow->option($opt->id)->value, 5);

        // the page shows the field-level rejection
        xassert_str_contains($html, "Whole number required");

        // useRequest redisplay: the form shows the attempted values, not the
        // stored ones, with the stored value retained as the change baseline
        xassert_match($html, '/name="' . $fid . '"[^>]*\bvalue="not a number"/');
        xassert_match($html, '/name="' . $fid . '"[^>]*\bdata-default-value="5"/');
        xassert_str_contains($html, "Rejected-field attempted title");
    }

    function test_render_capture_restores_main_user() {
        // a capture renders as its request's user, then puts back whatever
        // main user was there before, so later renders and lookups are not
        // made as the first user rendered
        $saved = Contact::$main_user;
        $test_mode = Navigation::$test_mode;
        try {
            foreach ([null, $this->u_chair] as $main) {
                /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
                Contact::$main_user = $main;
                foreach ([$this->u_estrin, $this->u_chair] as $u) {
                    $qreq = TestQreq::get_page("paper", ["p" => 1])->set_user($u);
                    $rc = RenderCapture::make($qreq);
                    xassert($rc->ok());
                    xassert(Contact::$main_user === $main);
                    xassert_eqq(Navigation::$test_mode, $test_mode);
                }
            }
        } finally {
            /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
            Contact::$main_user = $saved;
        }
    }

    /** @return list<string> */
    private function pstags($pid) {
        $prow = $this->conf->checked_paper_by_id($pid);
        $tl = [];
        foreach (Tagger::split_unpack($prow->all_tags_text()) as $tv) {
            if (str_contains($tv[0], "pstag"))
                $tl[] = "{$tv[0]}#{$tv[1]}";
        }
        sort($tl);
        return $tl;
    }

    function test_import_tags() {
        // `tags` adds and changes tags
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["pstaga", "pstagb#2"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), ["pstaga#0", "pstagb#2"]);

        // `add_tags`, `remove_tags`, and `change_tags` modify them
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "add_tags" => "pstagc#3", "remove_tags" => ["pstaga"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), ["pstagb#2", "pstagc#3"]);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "change_tags" => ["-pstagb", "+pstagd", "pstagc#4"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), ["pstagc#4", "pstagd#0"]);

        // `tags` can also remove tags; other tags are left alone
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["-pstagc", "pstagh#1"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), ["pstagd#0", "pstagh#1"]);

        // `reset_tags` first removes the tags the user can edit, leaving
        // other users’ private tags alone
        $aset = new AssignmentSet($this->u_sally);
        $aset->parse("paper,action,tag\n8,tag,~pstagsally\n");
        xassert($aset->execute());
        $sallytag = "{$this->u_sally->contactId}~pstagsally#0";
        xassert_eqq($this->pstags(8), [$sallytag, "pstagd#0", "pstagh#1"]);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "reset_tags" => true, "tags" => "pstage"]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, "pstage#0"]);

        // tags may be written with a leading `#`
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["#pstagj#2"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, "pstage#0", "pstagj#2"]);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "remove_tags" => ["#pstagj"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, "pstage#0"]);

        // so does `-all`, at its point in the list
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["pstagi", "-all", "pstage"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, "pstage#0"]);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "remove_tags" => "all", "add_tags" => "pstage"]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, "pstage#0"]);

        // exported tags round-trip, even when imported by another user:
        // private tags are exported with explicit user IDs
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["pstage", "~pstagchair#1"]]));
        xassert_paper_status($ps);
        $before = $this->conf->checked_paper_by_id(8)->all_tags_text();
        $pj = (new PaperExport($this->u_chair))->paper_json(8);
        xassert_in_eqq("{$this->u_chair->contactId}~pstagchair#1", $pj->tags);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => $pj->tags]));
        xassert(!$ps->has_problem_at("tags"));
        xassert_eqq($this->conf->checked_paper_by_id(8)->all_tags_text(), $before);
        $ps = new PaperStatus($this->conf->root_user());
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => $pj->tags]));
        xassert(!$ps->has_problem_at("tags"));
        xassert_eqq($this->conf->checked_paper_by_id(8)->all_tags_text(), $before);

        // syntax errors prevent saving
        $ps = new PaperStatus($this->u_chair);
        xassert(!$ps->save_paper_json((object) ["pid" => 8, "title" => "Changed title", "add_tags" => ["pstag bad"]]));
        xassert($ps->has_error_at("add_tags"));
        xassert_neqq($this->conf->checked_paper_by_id(8)->title, "Changed title");
        $ps = new PaperStatus($this->u_chair);
        xassert(!$ps->save_paper_json((object) ["pid" => 8, "remove_tags" => ["pstage#1"]]));
        xassert($ps->has_error_at("remove_tags"));
        $ps = new PaperStatus($this->u_chair);
        xassert(!$ps->save_paper_json((object) ["pid" => 8, "tags" => ["pstagf" => 1]]));
        xassert($ps->has_error_at("tags"));
        $ps = new PaperStatus($this->u_chair);
        xassert(!$ps->save_paper_json((object) ["pid" => 8, "reset_tags" => "maybe"]));
        xassert($ps->has_error_at("reset_tags"));
        $ps = new PaperStatus($this->u_chair);
        xassert(!$ps->save_paper_json((object) ["pid" => 8, "tags" => ["-pstage#1"]]));
        xassert($ps->has_error_at("tags"));

        // assignment problems are warnings; the submission is still saved
        $title8 = $this->conf->checked_paper_by_id(8)->title;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "title" => "Tagged title", "add_tags" => ["pstagg#9999999999"]]));
        xassert($ps->has_problem_at("tags"));
        xassert_eqq($ps->problem_status_at("tags"), MessageSet::WARNING);
        xassert_eqq(count(iterator_to_array($ps->message_list_at("tags"), false)), 1); // reported once
        xassert_eqq($this->conf->checked_paper_by_id(8)->title, "Tagged title");
        xassert(!in_array("pstagg#9999999999", $this->pstags(8)));
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "title" => $title8]));

        // tag changes by users who cannot edit tags are ignored with a warning
        $tags1 = $this->conf->checked_paper_by_id(1)->all_tags_text();
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["pid" => 1, "tags" => ["pstagz"]]));
        xassert_eqq($ps->problem_status_at("tags"), MessageSet::WARNING);
        xassert_eqq(count(iterator_to_array($ps->message_list_at("tags"), false)), 1);
        xassert_eqq($ps->change_list(), []);
        xassert_eqq($this->conf->checked_paper_by_id(1)->all_tags_text(), $tags1);
        // ...including chair tags and other users’ private tags
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["pid" => 1, "tags" => ["~~pstagz", "{$this->u_sally->contactId}~pstagz"]]));
        xassert_eqq($ps->problem_status_at("tags"), MessageSet::WARNING);
        xassert_eqq($this->conf->checked_paper_by_id(1)->all_tags_text(), $tags1);
        // ...but an empty tag list changes nothing, so is not reported
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) ["pid" => 1, "tags" => []]));
        xassert(!$ps->has_problem());

        // `set_include_tags(false)` ignores tag changes entirely, even invalid ones
        $tags8 = $this->conf->checked_paper_by_id(8)->all_tags_text();
        $ps = (new PaperStatus($this->u_chair))->set_include_tags(false);
        xassert($ps->save_paper_json((object) ["pid" => 8, "reset_tags" => true, "tags" => ["pstagy", "bad tag"], "add_tags" => "pstagy", "remove_tags" => "pstage", "change_tags" => "pstagy"]));
        xassert(!$ps->has_problem());
        xassert_eqq($ps->change_list(), []);
        xassert_eqq($this->conf->checked_paper_by_id(8)->all_tags_text(), $tags8);
        $ps = (new PaperStatus($this->u_estrin))->set_include_tags(false);
        xassert($ps->save_paper_json((object) ["pid" => 1, "tags" => ["pstagz"]]));
        xassert(!$ps->has_problem());

        // exports can include all viewable tags, public tags, or no tags
        $chairtag = "{$this->u_chair->contactId}~pstagchair#1";
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["~~pstagcc"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, $chairtag, "pstage#0", "~~pstagcc#0"]);
        $pj = (new PaperExport($this->u_chair))->paper_json(8);
        xassert_in_eqq($chairtag, $pj->tags);
        xassert_in_eqq("~~pstagcc#0", $pj->tags);
        $pj = (new PaperExport($this->u_chair))->set_include_tags("public")->paper_json(8);
        xassert_in_eqq("pstage#0", $pj->tags);
        xassert(!array_find($pj->tags, function ($t) { return str_contains($t, "~"); }));
        $pj = (new PaperExport($this->u_chair))->set_include_tags(false)->paper_json(8);
        xassert(!isset($pj->tags));

        // `set_include_tags("public")` applies only changes to public tags,
        // and `-all` removes only public tags
        $ps = (new PaperStatus($this->u_chair))->set_include_tags("public");
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["pstagp", "~pstagp", "~~pstagp", "{$this->u_sally->contactId}~pstagp", "-~~pstagcc", "-~pstagchair"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, $chairtag, "pstage#0", "pstagp#0", "~~pstagcc#0"]);
        $ps = (new PaperStatus($this->u_chair))->set_include_tags("public");
        xassert($ps->save_paper_json((object) ["pid" => 8, "reset_tags" => true, "tags" => ["pstage"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, $chairtag, "pstage#0", "~~pstagcc#0"]);
        $ps = (new PaperStatus($this->u_chair))->set_include_tags("public");
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["-all"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, $chairtag, "~~pstagcc#0"]);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "tags" => ["pstage", "-~~pstagcc"]]));
        xassert_paper_status($ps);
        xassert_eqq($this->pstags(8), [$sallytag, $chairtag, "pstage#0"]);

        // new submissions can have tags if the creator overrides conflicts
        $old_overrides = $this->u_chair->add_overrides(Contact::OVERRIDE_CONFLICT);
        $ps = new PaperStatus($this->u_chair);
        $pid = $ps->save_paper_json((object) [
            "pid" => "new", "title" => "Tagged paper", "abstract" => "Abstract",
            "authors" => [["name" => "Tag Author", "email" => "tagauthor@_.com"]],
            "status" => "draft", "tags" => ["pstagnew#5"]
        ]);
        xassert_paper_status($ps);
        xassert($pid > 0);
        xassert_eqq($this->pstags($pid), ["pstagnew#5"]);
        // ...even if the creator is an author
        $ps = new PaperStatus($this->u_chair);
        $pid = $ps->save_paper_json((object) [
            "pid" => "new", "title" => "Chair tagged paper", "abstract" => "Abstract",
            "authors" => [["name" => "Jane Chair", "email" => "chair@_.com"]],
            "status" => "draft", "tags" => ["pstagnew#6"]
        ]);
        xassert_paper_status($ps);
        xassert_eqq($this->pstags($pid), ["pstagnew#6"]);
        $this->conf->checked_paper_by_id($pid)->delete_from_database($this->u_chair);
        $this->u_chair->set_overrides($old_overrides);

        // otherwise, the creator is provisionally the submission’s contact,
        // so cannot change its tags; dry runs agree
        foreach ([[$this->u_estrin, "estrin@usc.edu"],
                  [$this->u_estrin, "pstagpcauthor@_.com"],
                  [$this->u_chair, "chair@_.com"],
                  [$this->u_chair, "pstagpcauthor@_.com"]] as $case) {
            $pj = (object) [
                "pid" => "new", "title" => "Conflicted tagged paper", "abstract" => "Abstract",
                "authors" => [["name" => "Tag Author", "email" => $case[1]]],
                "status" => "draft", "tags" => ["pstagpc"]
            ];
            $ps = new PaperStatus($case[0]);
            xassert($ps->prepare_save_paper_json(clone $pj));
            xassert_not_in_eqq("tags", $ps->change_list());
            xassert_eqq($ps->problem_status_at("tags"), MessageSet::WARNING);
            $ps->abort_save();
            $ps = new PaperStatus($case[0]);
            $pid = $ps->save_paper_json(clone $pj);
            xassert($pid > 0);
            xassert_not_in_eqq("tags", $ps->change_list());
            xassert_eqq($ps->problem_status_at("tags"), MessageSet::WARNING);
            xassert_eqq(count(iterator_to_array($ps->message_list_at("tags"), false)), 1);
            xassert_eqq($this->pstags($pid), []);
            $this->conf->checked_paper_by_id($pid)->delete_from_database($this->u_chair);
        }

        // tag changes are in the change list, but are not reported to authors
        MailChecker::clear();
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "add_tags" => "pstagk"]));
        xassert_eqq($ps->change_list(), ["tags"]);
        xassert($ps->has_change());
        $ps->notify_followers();
        MailChecker::check0();
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "add_tags" => "pstagk"]));
        xassert_eqq($ps->change_list(), []);
        // ...though other changes still are
        $title8 = $this->conf->checked_paper_by_id(8)->title;
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "title" => "Retitled", "remove_tags" => "pstagk"]));
        xassert_eqq($ps->change_list(), ["title", "tags"]);
        $ps->notify_followers();
        xassert(!empty(MailChecker::$preps));
        MailChecker::clear();
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["pid" => 8, "title" => $title8]));
        MailChecker::clear();

        // dry runs report tag changes and problems without making changes
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) ["pid" => 8, "add_tags" => "pstagl"]));
        xassert_eqq($ps->change_list(), ["tags"]);
        $ps->abort_save();
        xassert(!in_array("pstagl#0", $this->pstags(8)));
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) ["pid" => 8, "add_tags" => "pstage"]));
        xassert_eqq($ps->change_list(), []);
        $ps->abort_save();
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) ["pid" => 8, "add_tags" => "pstagg#9999999999"]));
        xassert_eqq($ps->change_list(), []);
        xassert_eqq($ps->problem_status_at("tags"), MessageSet::WARNING);
        $ps->abort_save();
        $old_overrides = $this->u_chair->add_overrides(Contact::OVERRIDE_CONFLICT);
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) [
            "pid" => "new", "title" => "Dry tagged paper", "abstract" => "Abstract",
            "authors" => [["name" => "Tag Author", "email" => "tagauthor@_.com"]],
            "status" => "draft", "tags" => ["pstagm"]
        ]));
        xassert_in_eqq("tags", $ps->change_list());
        $this->u_chair->set_overrides($old_overrides);
        $ps->abort_save();
    }

    function test_save_repeated_checkbox_value() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1, "sf/1/name" => "Boxes", "sf/1/id" => "new",
            "sf/1/order" => 100, "sf/1/type" => "checkboxes",
            "sf/1/values_text" => "alpha\nbeta\n"
        ]);
        xassert($sv->execute());
        $opt = $this->conf->options()->find("Boxes");
        xassert(!!$opt);

        // a repeated value is stored once
        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) [
            "pid" => 1, "Boxes" => ["alpha", "alpha", "beta", "alpha"]
        ]));
        xassert(!$ps->has_problem());
        xassert_array_eqq($ps->change_list(), ["Boxes"]);
        $ov = $this->conf->checked_paper_by_id(1)->option($opt);
        xassert_eqq($ov->value_list(), [1, 2]);

        $ps = new PaperStatus($this->u_estrin);
        xassert($ps->save_paper_json((object) [
            "pid" => 1, "Boxes" => [2, 2]
        ]));
        xassert(!$ps->has_problem());
        $ov = $this->conf->checked_paper_by_id(1)->option($opt);
        xassert_eqq($ov->value_list(), [2]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1, "sf/1/id" => $opt->id, "sf/1/delete" => 1
        ]);
        xassert($sv->execute());
    }

    function test_invariants_last() {
        ConfInvariants::test_all($this->conf);
    }

    function finalize() {
        // restore the default hash method, which this class overrides to sha1
        $this->conf->save_setting("opt.contentHashMethod", null);
        $this->conf->refresh_settings();
    }
}
