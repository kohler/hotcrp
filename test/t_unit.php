<?php
// t_unit.php -- HotCRP tests
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

class Unit_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_root;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_root = $conf->root_user();
    }

    function test_xassert_nan() {
        xassert_eqq(NAN, NAN);
        xassert_in_eqq(NAN, [NAN]);
    }

    function test_hoturl_php_suffix() {
        // hoturl() must insert `php_suffix` before any slash in the page name,
        // so that slash-containing pages like `api/declinereview` resolve to
        // `api.php/declinereview` (page `api`, path `/declinereview`) rather
        // than the unroutable `api/declinereview.php`.
        $nav = Qrequest::$main_request ? Qrequest::$main_request->navigation() : Navigation::get();
        $saved = $nav->php_suffix;
        $flags = Conf::HOTURL_SITEREL | Conf::HOTURL_NO_DEFAULTS;
        try {
            $nav->php_suffix = "";
            xassert_eqq($this->conf->hoturl("api/declinereview", ["p" => 1, "r" => 2], $flags),
                        "api/declinereview?p=1&r=2");
            xassert_eqq($this->conf->hoturl("api/job", ["job" => "x"], $flags),
                        "api/job?job=x");
            xassert_eqq($this->conf->hoturl("paper", ["p" => 1], $flags),
                        "paper/1");

            $nav->php_suffix = ".php";
            xassert_eqq($this->conf->hoturl("api/declinereview", ["p" => 1, "r" => 2], $flags),
                        "api.php/declinereview?p=1&r=2");
            xassert_eqq($this->conf->hoturl("api/acceptreview", ["p" => 3, "r" => 4], $flags),
                        "api.php/acceptreview?p=3&r=4");
            xassert_eqq($this->conf->hoturl("api/claimreview", ["p" => 5], $flags),
                        "api.php/claimreview?p=5");
            xassert_eqq($this->conf->hoturl("api/job", ["job" => "x"], $flags),
                        "api.php/job?job=x");
            // a normal single-segment page still gets the suffix
            xassert_eqq($this->conf->hoturl("paper", ["p" => 1], $flags),
                        "paper.php/1");
            // the fn-parameter form routes as /pid/fn under the `api` page
            xassert_eqq($this->conf->hoturl("api", ["fn" => "declinereview", "p" => 1], $flags),
                        "api.php/1/declinereview");
            // an already-suffixed first segment is not double-suffixed
            xassert_eqq($this->conf->hoturl("api.php/job", ["job" => "x"], $flags),
                        "api.php/job?job=x");
        } finally {
            $nav->php_suffix = $saved;
        }
    }

    function test_selfurl_page_not_post() {
        $old_main = Qrequest::$main_request;
        Qrequest::set_main_request(TestQreq::get());

        // a leading `=` in a requested page name does not add `post`
        foreach (["=profile", "==profile", "=?profile", "=http:evil.example", "="] as $page) {
            $qreq = TestQreq::get(["q" => "x"])->set_page($page);
            foreach ([0, Conf::HOTURL_SITEREL, Conf::HOTURL_ABSOLUTE] as $flags) {
                xassert_not_str_contains($this->conf->selfurl($qreq, [], $flags), "post=");
            }
            xassert_not_str_contains($this->conf->selflink("Return", $qreq), "post=");
        }
        $qreq = TestQreq::get(["q" => "x"])->set_page("=profile");
        xassert_str_starts_with($this->conf->selfurl($qreq, [], Conf::HOTURL_SITEREL), "profile");

        // explicit requests for `post` still work
        $qreq = TestQreq::get(["q" => "x"])->set_page("search");
        xassert_str_contains($this->conf->selfurl($qreq, [], Conf::HOTURL_POST), "post=");

        Qrequest::$main_request = $old_main;
    }

    function test_hoturl_mail_template_placeholders() {
        // mail templates contain URLs like
        // `{{LINK(review, p={{PID}}&cap={{REVIEWACCEPTOR}})}}`, which may be
        // partially expanded (e.g. for the bulk-assignment notification
        // preview). With HOTURL_PLACEHOLDERS, unexpanded keywords survive
        // hoturl unencoded so a later expansion pass can find them.
        $nav = Qrequest::$main_request ? Qrequest::$main_request->navigation() : Navigation::get();
        $saved = $nav->php_suffix;
        $flags = Conf::HOTURL_SITEREL | Conf::HOTURL_NO_DEFAULTS | Conf::HOTURL_PLACEHOLDERS;
        try {
            $nav->php_suffix = "";
            xassert_eqq($this->conf->hoturl("review", ["p" => "{{PID}}", "cap" => "{{REVIEWACCEPTOR}}"], $flags),
                        "review/{{PID}}?cap={{REVIEWACCEPTOR}}");
            // old-style %WORD% keywords also survive
            xassert_eqq($this->conf->hoturl("review", ["p" => "%NUMBER%", "cap" => "%REVIEWACCEPTOR%"], $flags),
                        "review/%NUMBER%?cap=%REVIEWACCEPTOR%");
            // partial or non-keyword brace/percent text is still urlencoded
            xassert_eqq($this->conf->hoturl("search", ["q" => "a b{{c}"], $flags),
                        "search?q=a+b%7B%7Bc%7D");
            xassert_eqq($this->conf->hoturl("search", ["q" => "50%{{off}} %sale%!"], $flags),
                        "search?q=50%25%7B%7Boff%7D%7D+%25sale%25%21");
            xassert_eqq($this->conf->hoturl("review", ["p" => 1, "cap" => "hcraxyzzy"], $flags),
                        "review/1?cap=hcraxyzzy");
            // without the flag, keywords are urlencoded like anything else
            $strict = Conf::HOTURL_SITEREL | Conf::HOTURL_NO_DEFAULTS;
            xassert_eqq($this->conf->hoturl("review", ["p" => "{{PID}}", "cap" => "{{REVIEWACCEPTOR}}"], $strict),
                        "review?p=%7B%7BPID%7D%7D&cap=%7B%7BREVIEWACCEPTOR%7D%7D");
            xassert_eqq($this->conf->hoturl("paper", ["p" => "new"], $strict),
                        "paper/new");
        } finally {
            $nav->php_suffix = $saved;
        }
    }

    function test_dbl_loggable_query() {
        xassert_eqq(Dbl::loggable_query("select 1"), "select 1");
        $q = "update T set x='" . str_repeat("a", 2000) . "'";
        xassert_eqq(Dbl::loggable_query($q), substr($q, 0, 1024) . "… [" . strlen($q) . " bytes]");
        // truncation does not split a UTF-8 character
        $q = str_repeat("a", 1023) . "é" . str_repeat("b", 100);
        xassert_eqq(Dbl::loggable_query($q), str_repeat("a", 1023) . "… [" . strlen($q) . " bytes]");
        // binary data is truncated too
        $q = "update T set x='%PDF-\xff\xfe" . str_repeat("\x00", 5000) . "'";
        xassert(strlen(Dbl::loggable_query($q)) < 1100);
    }

    function test_dbl_describe_query() {
        xassert_eqq(Dbl::describe_query("select 1", []), "select 1");
        xassert_eqq(Dbl::describe_query("select * from T where a=? and b?a", [3, ["x", 4]]),
                    'select * from T where a=? and b?a [1: 3, 2: ["x", 4]]');
        xassert_eqq(Dbl::describe_query("update T set x=?{blob} where id=?{id}",
                                        ["blob" => "%PDF-\xff" . str_repeat("y", 100), "id" => 7]),
                    "update T set x=?{blob} where id=?{id} [blob: <106 bytes>, id: 7]");
        xassert_eqq(Dbl::describe_query("insert into T values ?v", [array_fill(0, 20, [1, 2])]),
                    "insert into T values ?v [1: <20 values>]");
        xassert_eqq(Dbl::describe_query("select ?", [null]), "select ? [1: NULL]");
        xassert_eqq(Dbl::describe_query("select ?", ["tab\there"]), "select ? [1: <8 bytes>]");
        xassert_eqq(Dbl::describe_query("select ?", ["José"]), 'select ? [1: "José"]');
    }

    function test_dbl_error_describes_query() {
        $described = null;
        Dbl::set_error_handler(function ($dblink, $query) use (&$described) {
            $described = $query;
        });
        try {
            $this->conf->qe("select ? from NonexistentTable where x=?", 1, str_repeat("z", 5000));
        } finally {
            Dbl::set_error_handler([$this->conf, "query_error_handler"]);
        }
        xassert_eqq($described, "select ? from NonexistentTable where x=? [1: 1, 2: <5000 bytes>]");
    }

    function test_dbl_multi_error_describes_query() {
        $described = null;
        Dbl::set_error_handler(function ($dblink, $query) use (&$described) {
            $described = $query;
        });
        try {
            $mresult = Dbl::multi_qe($this->conf->dblink, "select ?; select ? from NonexistentTable", 1, str_repeat("z", 5000));
            $mresult->free_all();
        } finally {
            Dbl::set_error_handler([$this->conf, "query_error_handler"]);
        }
        xassert_eqq($described, "select ?; select ? from NonexistentTable [1: 1, 2: <5000 bytes>]");
        // descriptions of many arguments stay short
        xassert(strlen(Dbl::describe_args(array_fill(0, 100000, 12345))) < 1100);
    }

    function test_paper_user_values() {
        $conf = $this->conf;
        $saved = $conf->opt("paperUserOptions");
        $conf->set_opt("paperUserOptions", [
            (object) ["id" => 7, "name" => "mood", "title" => "Mood", "visibility" => "admin",
                      "values" => [(object) ["value" => 1, "name" => "happy"]]]
        ]);
        $conf->invalidate_caches();
        try {
            $puo = $conf->paper_user_option("mood");
            xassert(!!$puo);
            xassert_eqq($conf->paper_user_option(7), $puo);
            xassert_eqq($conf->paper_user_option("nonexistent"), null);
            xassert_eqq($puo->parse_value("happy"), 1);
            xassert_eqq($puo->parse_value("-3"), -3);
            xassert_eqq($puo->parse_value("clear"), 0);
            xassert_eqq($puo->parse_value("sad"), null);

            $chair = $conf->checked_user_by_email("chair@_.com");
            $pc = $conf->checked_user_by_email("estrin@usc.edu");
            $pc2 = $conf->checked_user_by_email("marina@poema.ru");
            $conf->qe("insert into PaperUserValue (paperId, puoId, contactId, value, timestamp) values (1, 7, ?, 1, 100), (1, 7, ?, -1, 200), (2, 7, ?, 1, 300)",
                $pc->contactId, $pc2->contactId, $pc->contactId);

            // values load for all papers in a set at once
            $prows = $conf->paper_set(["paperId" => [1, 2]]);
            $p1 = $prows->get(1);
            xassert_eqq(count($p1->all_user_values(7)), 2);
            xassert_eqq($p1->user_value(7, $pc2)->value, -1);
            xassert_eqq($p1->user_value($puo, $pc)->timestamp, 100);
            xassert_eqq($prows->get(2)->user_value(7, $pc)->value, 1);
            xassert_eqq($prows->get(2)->user_value(7, $pc2), null);

            // admin-only options: PC members see only their own values
            xassert_eqq(array_keys($p1->viewable_user_values($pc, $puo)), [$pc->contactId]);
            xassert_eqq(count($p1->viewable_user_values($chair, $puo)), 2);
        } finally {
            $conf->qe("delete from PaperUserValue where puoId=7");
            $conf->set_opt("paperUserOptions", $saved);
            $conf->invalidate_caches();
        }
    }

    function test_dbl_store_blob() {
        $db = $this->conf->dblink;
        $psid = $this->conf->fetch_ivalue("select paperStorageId from PaperStorage where paperStorageId>1 order by paperStorageId limit 1");
        $old = $this->conf->fetch_value("select paper from PaperStorage where paperStorageId=?", $psid);
        $q = "update PaperStorage set paper=?{blob} where paperStorageId=?{psid} and filename?{fn}e";
        $fn = $this->conf->fetch_value("select filename from PaperStorage where paperStorageId=?", $psid);
        $stored = function () use ($psid) {
            return $this->conf->fetch_value("select paper from PaperStorage where paperStorageId=?", $psid);
        };

        // content spanning several pieces, with bytes that need escaping
        $blob = str_repeat("\x00'\"\\?{blob}\xff", (Dbl::BLOB_PIECE >> 3) * 3 + 17);
        xassert(Dbl::store_blob($db, $q, $blob, ["psid" => $psid, "fn" => $fn]));
        xassert_eqq($stored(), $blob);
        // `?` in other arguments is not a parameter
        xassert(Dbl::store_blob($db, "update PaperStorage set paper=?{blob} where paperStorageId=?{psid} and ?{x}!=''", "abc", ["psid" => $psid, "x" => "?"]));
        xassert_eqq($stored(), "abc");
        xassert(Dbl::store_blob($db, $q, "", ["psid" => $psid, "fn" => $fn]));
        xassert_eqq($stored(), "");

        // too large: fails, keeps the old value, and keeps the connection
        $described = null;
        Dbl::set_error_handler(function ($dblink, $query) use (&$described) {
            $described = $query;
        });
        // (MySQL's default `max_allowed_packet` is 64 MiB, so make room)
        $max = $this->conf->fetch_ivalue("select @@max_allowed_packet");
        $memory_limit = ini_get("memory_limit");
        $need = memory_get_usage(true) + 2 * $max + (16 << 20);
        if (($cur = ini_get_bytes("memory_limit")) >= 0 && $cur < $need) {
            ini_set("memory_limit", (string) $need);
        }
        try {
            xassert(!Dbl::store_blob($db, $q, str_repeat("x", $max + 1), ["psid" => $psid, "fn" => $fn]));
        } finally {
            Dbl::set_error_handler([$this->conf, "query_error_handler"]);
            ini_set("memory_limit", $memory_limit);
        }
        xassert_eqq($described, "{$q} [psid: {$psid}, fn: " . ($fn === null ? "NULL" : json_encode($fn)) . ", blob: <" . ($max + 1) . " bytes>]");
        xassert_eqq($stored(), "");
        xassert_eqq($this->conf->fetch_ivalue("select 1"), 1);

        $this->conf->qe("update PaperStorage set paper=? where paperStorageId=?", $old, $psid);
    }

    function test_document_split_extension() {
        xassert_eqq(DocumentInfo::split_extension("paper1.pdf"), ["paper1", ".pdf"]);
        xassert_eqq(DocumentInfo::split_extension("a.b.pdf"), ["a.b", ".pdf"]);
        xassert_eqq(DocumentInfo::split_extension("code.tar.gz"), ["code", ".tar.gz"]);
        xassert_eqq(DocumentInfo::split_extension("code.TAR.XZ"), ["code", ".TAR.XZ"]);
        xassert_eqq(DocumentInfo::split_extension("data.csv.gz"), ["data", ".csv.gz"]);
        xassert_eqq(DocumentInfo::split_extension("log.JSONL.zst"), ["log", ".JSONL.zst"]);
        xassert_eqq(DocumentInfo::split_extension("paper.ps.bz2"), ["paper", ".ps.bz2"]);
        xassert_eqq(DocumentInfo::split_extension("paper.pdf.gz"), ["paper.pdf", ".gz"]);
        xassert_eqq(DocumentInfo::split_extension("data.csv.zip"), ["data.csv", ".zip"]);
        xassert_eqq(DocumentInfo::split_extension("data.gz"), ["data", ".gz"]);
        xassert_eqq(DocumentInfo::split_extension("README"), ["README", ""]);
        xassert_eqq(DocumentInfo::split_extension("dir/.pdf"), ["dir/.pdf", ""]);
        xassert_eqq(DocumentInfo::split_extension("v1.2/notes"), ["v1.2/notes", ""]);
        xassert_eqq(DocumentInfo::split_extension("x.toolongext"), ["x.toolongext", ""]);
    }

    function test_document_set_rejects_unsafe_paths() {
        $doc = DocumentInfo::make_content($this->conf, "Hello", "text/plain");
        $docset = new DocumentInfoSet("test.zip");
        xassert(!!$docset->add_as($doc, "a/b.txt"));
        xassert(!!$docset->add_as($doc, "a/.hidden.txt"));
        xassert(!!$docset->add_as($doc, "a..b/c..txt"));
        // (each refusal is logged; keep the expected failures out of stderr)
        $old_error_log = ini_set("error_log", "/dev/null");
        try {
            foreach (["/abs.txt", "../up.txt", "a/../up.txt", "./here.txt", "a/./b.txt", "a/..", "a//b.txt", "a/"] as $fn) {
                xassert_eqq($docset->add_as($doc, $fn), null);
            }
        } finally {
            ini_set("error_log", $old_error_log);
        }
    }

    function test_dbl_format_query() {
        xassert_eqq(Dbl::format_query("Hello"), "Hello");
        xassert_eqq(Dbl::format_query("Hello??"), "Hello?");
        xassert_eqq(Dbl::format_query("Hello????"), "Hello??");
        xassert_eqq(Dbl::format_query("Hello????? What the heck", 1), "Hello??1 What the heck");
        xassert_in_eqq(Dbl::format_query("Hello ?U? ?U(a)?", 1, 2), ["Hello 1 values(a)2", "Hello  as __values 1 __values.a2"]);
        // `?U(target,source)` references the source column: MySQL8 uses the
        // source alias directly, MariaDB the `values()` of the target column
        xassert_in_eqq(Dbl::format_query("x ?U(a,b) y"), ["x values(a) y", "x b y"]);
        xassert_eqq(Dbl::format_query("select ?, ?, ?, ?s, ?s, ?s, ?",
                                      1, "a", null, 2, "b", null, 3),
                    "select 1, 'a', NULL, 2, b, , 3");
        xassert_eqq(Dbl::format_query_apply("select ?, ?, ?, ?s, ?s, ?s, ?",
                                            [1, "a", null, 2, "b", null, 3]),
                    "select 1, 'a', NULL, 2, b, , 3");
        xassert_eqq(Dbl::format_query_apply("select ?{2}, ?{1}, ?, ?s, ?s, ?s, ?",
                                            [1, "a", null, 2, "b", null, 3]),
                    "select 'a', 1, NULL, 2, b, , 3");
        xassert_eqq(Dbl::format_query_apply("select ?{2}, ?{1}, ?{ab}, ?{2}s, ?{1}s, ?{ab}s, ?",
                                            [1, "a", "ab" => "Woah", "Leftover"]),
                    "select 'a', 1, 'Woah', a, 1, Woah, 'Leftover'");
        xassert_eqq(Dbl::format_query("select a?e, b?e, c?e, d?e", null, 1, 2.1, "e"),
                    "select a IS NULL, b=1, c=2.1, d='e'");
        xassert_eqq(Dbl::format_query("select a?E, b?E, c?E, d?E", null, 1, 2.1, "e"),
                    "select a IS NOT NULL, b!=1, c!=2.1, d!='e'");
        xassert_eqq(Dbl::format_query("insert ?v", [1, 2, 3]),
                    "insert (1), (2), (3)");
        xassert_eqq(Dbl::format_query("insert ?v", [[1, null], [2, "A"], ["b", 0.1]]),
                    "insert (1,NULL), (2,'A'), ('b',0.1)");
    }

    // Execute `INSERT ... ON DUPLICATE KEY UPDATE` through Dbl's `?U` handling
    // against a real table, in each of its four shapes. PaperConflict has PK
    // (paperId, contactId); we use an out-of-range paperId so no real row is
    // touched, and clean up afterward. On MariaDB the `?U` row alias vanishes
    // and `?U(...)` becomes `values(...)`; on MySQL 8 they become the row/column
    // aliases -- both are checked formulaically in test_dbl_format_query above.
    function test_dbl_insert_on_duplicate() {
        $p = 90000123; // out-of-range paperId, no real conflicts
        $ct = function ($cid) use ($p) {
            return $this->conf->fetch_ivalue("select conflictType from PaperConflict where paperId=? and contactId=?", $p, $cid);
        };
        $this->conf->qe("delete from PaperConflict where paperId=?", $p);

        // 1. INSERT ... SET ... ON DUPLICATE KEY UPDATE
        $this->conf->qe("insert into PaperConflict set paperId=?, contactId=?, conflictType=?", $p, 1, 2);
        $this->conf->qe("insert into PaperConflict set paperId=?, contactId=?, conflictType=? ?U
            on duplicate key update conflictType=PaperConflict.conflictType|?U(conflictType)", $p, 1, 4);
        xassert_eqq((int) $ct(1), 6); // 2 | 4, the ON DUPLICATE path
        $this->conf->qe("insert into PaperConflict set paperId=?, contactId=?, conflictType=? ?U
            on duplicate key update conflictType=PaperConflict.conflictType|?U(conflictType)", $p, 2, 8);
        xassert_eqq((int) $ct(2), 8); // fresh insert path

        // 2. INSERT ... VALUES ... ON DUPLICATE KEY UPDATE (multi-row)
        $this->conf->qe("insert into PaperConflict (paperId, contactId, conflictType) values ?v", [[$p, 3, 2], [$p, 4, 8]]);
        $this->conf->qe("insert into PaperConflict (paperId, contactId, conflictType) values ?v ?U
            on duplicate key update conflictType=PaperConflict.conflictType|?U(conflictType)", [[$p, 3, 4], [$p, 4, 16]]);
        xassert_eqq((int) $ct(3), 6);  // 2 | 4
        xassert_eqq((int) $ct(4), 24); // 8 | 16

        // 3. INSERT ... SELECT ... ON DUPLICATE KEY UPDATE with column aliases:
        // the SELECT columns are aliased inside a derived table, and the update
        // references the source column via `?U(target,source)`
        $this->conf->qe("insert into PaperConflict (paperId, contactId, conflictType) values (?,?,?)", $p, 12, 8);
        $this->conf->qe("insert into PaperConflict (paperId, contactId, conflictType) values (?,?,?)", $p, 22, 2);
        $this->conf->qe("insert into PaperConflict (paperId, contactId, conflictType)
            select * from
                (select src.paperId as srcPaperId, ? as srcContactId, src.conflictType as srcConflictType
                 from PaperConflict src where src.paperId=? and src.contactId=?) as tmp
            on duplicate key update conflictType=PaperConflict.conflictType|?U(conflictType,srcConflictType)", 22, $p, 12);
        xassert_eqq((int) $ct(22), 10); // 2 | 8
        // fresh insert path for the derived-table form
        $this->conf->qe("insert into PaperConflict (paperId, contactId, conflictType)
            select * from
                (select src.paperId as srcPaperId, ? as srcContactId, src.conflictType as srcConflictType
                 from PaperConflict src where src.paperId=? and src.contactId=?) as tmp
            on duplicate key update conflictType=PaperConflict.conflictType|?U(conflictType,srcConflictType)", 23, $p, 12);
        xassert_eqq((int) $ct(23), 8); // fresh insert = source's conflictType

        $this->conf->qe("delete from PaperConflict where paperId=?", $p);
    }

    function test_validate_email() {
        xassert(validate_email("ekohler@hotcrp.com"));
        xassert(validate_email("kohler@_.com"));
        xassert(!validate_email(""));
        xassert(!validate_email("kohler"));
        // no longer than the `email` columns in the schema
        xassert(validate_email(str_repeat("x", 114) . "@_.com"));
        xassert(!validate_email(str_repeat("x", 115) . "@_.com"));
    }

    function test_escape_like() {
        xassert_eqq(Dbl::fetch_ivalue("select '1' like cast(? as binary) from dual", Dbl::escape_like("1")), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '%' like cast(? as binary) from dual", Dbl::escape_like("%")), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '!' like cast(? as binary) from dual", Dbl::escape_like("%")), 0);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(? as binary) from dual", "\\", Dbl::escape_like("\\")), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(? as binary) from dual", "\n", Dbl::escape_like("\n")), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(? as binary) from dual", "\\x", Dbl::escape_like("\\x")), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(? as binary) from dual", "xx", Dbl::escape_like("\\x")), 0);

        xassert_eqq(Dbl::fetch_ivalue("select '1' like cast(?l as binary) from dual", "1"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '1' like cast(?l as binary) from dual", 1), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '%' like cast(?l as binary) from dual", "%"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '!' like cast(?l as binary) from dual", "%"), 0);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(?l as binary) from dual", "\\", "\\"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(?l as binary) from dual", "\n", "\n"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(?l as binary) from dual", "\\x", "\\x"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(?l as binary) from dual", "xx", "\\x"), 0);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(?l as binary) from dual", "xx", "%x"), 0);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast(? as binary) from dual", "xx", "%x"), 1);

        xassert_eqq(Dbl::fetch_ivalue("select '1' like cast('?ls' as binary) from dual", "1"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '1' like cast('?ls' as binary) from dual", 1), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '%' like cast('?ls' as binary) from dual", "%"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select '!' like cast('?ls' as binary) from dual", "%"), 0);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast('?ls' as binary) from dual", "\\", "\\"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast('?ls' as binary) from dual", "\n", "\n"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast('?ls' as binary) from dual", "\\x", "\\x"), 1);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast('?ls' as binary) from dual", "xx", "\\x"), 0);
        xassert_eqq(Dbl::fetch_ivalue("select ? like cast('?ls' as binary) from dual", "xx", "%x"), 0);
    }

    function test_dbl_compare_exchange() {
        Dbl::qe("delete from Settings where name='cmpxchg'");
        Dbl::qe("insert into Settings set name='cmpxchg', value=1");
        xassert_eqq(Dbl::fetch_ivalue("select value from Settings where name='cmpxchg'"), 1);
        xassert_eqq(Dbl::compare_exchange(Dbl::$default_dblink,
                                          "select value from Settings where name=?", ["cmpxchg"],
                                          function ($x) { return (int) $x + 1; },
                                          "update Settings set value=?{desired} where name=? and value=?{expected}", ["cmpxchg"]),
                    2);
        xassert_eqq(Dbl::fetch_ivalue("select value from Settings where name='cmpxchg'"), 2);
        xassert_eqq(Dbl::compare_exchange(Dbl::$default_dblink,
                                          "select value from Settings where name=?", ["cmpxchg"],
                                          function ($x) { return (int) $x + 1; },
                                          "update Settings set value?{desired}e where name=? and value?{expected}e", ["cmpxchg"]),
                    3);
        xassert_eqq(Dbl::fetch_ivalue("select value from Settings where name='cmpxchg'"), 3);
    }

    function test_dbl_compare_exchange_error() {
        Dbl::qe("delete from Settings where name='cmpxchg'");
        Dbl::qe("insert into Settings set name='cmpxchg', value=1");
        // a failed update is not an exchange
        Dbl::set_error_handler(function ($dblink, $query) {});
        $threw = false;
        try {
            Dbl::compare_exchange(Dbl::$default_dblink,
                                  "select value from Settings where name=?", ["cmpxchg"],
                                  function ($x) { return (int) $x + 1; },
                                  "update Settings set value=?{desired}, nonesuch=1 where name=? and value=?{expected}", ["cmpxchg"]);
        } catch (Exception $e) {
            $threw = true;
        }
        Dbl::set_error_handler([$this->conf, "query_error_handler"]);
        xassert($threw);
        xassert_eqq(Dbl::fetch_ivalue("select value from Settings where name='cmpxchg'"), 1);
    }

    function test_dbl_multiquery() {
        $mresult = Dbl::multi_q("select 0 from dual; select u2410ufwqoidvhslaihwqhwf from ahselhg1huql; select 1 from dual");
        $result = $mresult->next();
        xassert($result instanceof mysqli_result);
        xassert_array_eqq($result->fetch_row(), ["0"]);
        Dbl::free($result);
        $result = $mresult->next();
        xassert_neqq($result->errno, 0);
        xassert_eqq($result->fetch_row(), null);
        Dbl::free($result);
        $result = $mresult->next();
        xassert(!$result);

        $mresult = Dbl::multi_q("select 0 from dual; select 2, 3 from dual; select 1 from dual");
        $result = $mresult->next();
        xassert($result instanceof mysqli_result);
        xassert_array_eqq($result->fetch_row(), ["0"]);
        $result->close();
        $result = $mresult->next();
        xassert($result instanceof mysqli_result);
        xassert_array_eqq($result->fetch_row(), ["2", "3"]);
        $result->close();
        $result = $mresult->next();
        xassert($result instanceof mysqli_result);
        xassert_array_eqq($result->fetch_row(), ["1"]);
        $result->close();
        $result = $mresult->next();
        xassert(!$result);
    }

    function test_array_sort_unique() {
        $a = [1, 100, 200, 100, 300, 400];
        array_sort_unique($a);
        xassert_array_eqq($a, [1, 100, 200, 300, 400]);
        array_sort_unique($a);
        xassert_array_eqq($a, [1, 100, 200, 300, 400]);

        // edge cases
        $a = [];
        array_sort_unique($a);
        xassert_array_eqq($a, []);
        $a = [1];
        array_sort_unique($a);
        xassert_array_eqq($a, [1]);
    }

    function test_document_update_metadata() {
        $user_chair = $this->conf->checked_user_by_email("chair@_.com");
        $paper1 = $user_chair->checked_paper_by_id(1);
        $doc = $paper1->document(DTYPE_SUBMISSION);
        xassert(!!$doc);
        xassert_eqq((array) $doc->metadata(), []);

        $doc->set_prop("hello", 1);
        xassert($doc->save_prop());
        xassert_eqq(Dbl::fetch_value("select infoJson from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    '{"hello":1}');

        $doc->set_prop("hello", 2);
        $doc->set_prop("foo", "bar");
        xassert($doc->save_prop());
        xassert_eqq(Dbl::fetch_value("select infoJson from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    '{"hello":2,"foo":"bar"}');

        $doc->set_prop("hello", null);
        xassert($doc->save_prop());
        xassert_eqq(Dbl::fetch_value("select infoJson from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    '{"foo":"bar"}');

        $long = str_repeat("!", 32768);
        $doc->set_prop("too_long", $long);
        xassert($doc->save_prop());
        xassert_eqq(Dbl::fetch_value("select infoJson from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    null);
        xassert_eqq(Dbl::fetch_value("select infoJsonOverflow from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    '{"foo":"bar","too_long":"' . $long . '"}');

        $doc = $user_chair->checked_paper_by_id(1)->document(DTYPE_SUBMISSION);
        xassert_eqq($doc->metadata()->too_long ?? null, $long);
        xassert_eqq($doc->metadata()->foo ?? null, "bar");
        $doc = $user_chair->checked_paper_by_id(1)->document(DTYPE_SUBMISSION, $doc->paperStorageId, true);
        xassert_eqq($doc->metadata()->too_long ?? null, $long);

        $doc->set_prop("too_long", null);
        xassert($doc->save_prop());
        xassert_eqq(Dbl::fetch_value("select infoJson from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    '{"foo":"bar"}');
        xassert_eqq(Dbl::fetch_value("select infoJsonOverflow from PaperStorage where paperStorageId=?", $doc->paperStorageId),
                    null);

        $this->conf->qe("update PaperStorage set infoJson=null where paperStorageId=?", $doc->paperStorageId);
    }

    function test_document_sanitize_filename() {
        xassert_eqq(DocumentInfo::sanitize_filename(""), null);
        xassert_eqq(DocumentInfo::sanitize_filename(".a"), "_a");
        xassert_eqq(DocumentInfo::sanitize_filename("a/b.txt"), "a_b.txt");
        xassert_eqq(DocumentInfo::sanitize_filename("a/\\b.txt"), "a__b.txt");
        xassert_eqq(DocumentInfo::sanitize_filename("a\nb.txt"), "a_b.txt");
        xassert_eqq(DocumentInfo::sanitize_filename("a/\x80M.txt"), "a_\xEF\xBF\xBDM.txt");
        xassert_eqq(DocumentInfo::sanitize_filename(str_repeat("i", 1024) . ".txt"), str_repeat("i", 248) . "....txt");
        xassert_eqq(strlen(DocumentInfo::sanitize_filename(str_repeat("i", 1024) . ".txt")), 255);
        xassert_eqq(DocumentInfo::sanitize_filename(str_repeat("i", 1024)), str_repeat("i", 252) . "...");
    }

    function test_make_readable_formid() {
        xassert_eqq(PaperOption::make_readable_formid("Program Committee"), "program-committee");
        xassert_eqq(PaperOption::make_readable_formid("Résumé (PDF)"), "resume-pdf");
        // reserved IDs and intrinsic field names
        xassert_eqq(PaperOption::make_readable_formid("Abstract"), "sf-abstract");
        xassert_eqq(PaperOption::make_readable_formid("PC 1"), "sf-pc-1");
        xassert_eqq(PaperOption::make_readable_formid("R1A"), "sf-r1a");
        xassert_eqq(PaperOption::make_readable_formid("Fold me"), "sf-fold-me");
        // comment anchors: `#cnew`
        xassert_eqq(PaperOption::make_readable_formid("New"), "sf-new");
        xassert_eqq(PaperOption::make_readable_formid("Cnew"), "sf-cnew");
        xassert_eqq(PaperOption::make_readable_formid("News"), "news");
        // response anchors: `#response`, `#<ROUND>response`
        xassert_eqq(PaperOption::make_readable_formid("Response"), "sf-response");
        xassert_eqq(PaperOption::make_readable_formid("FinalResponse"), "sf-finalresponse");
        xassert_eqq(PaperOption::make_readable_formid("Final response"), "final-response");
        xassert_eqq(PaperOption::make_readable_formid("(Response)"), "sf-response");
        xassert_eqq(PaperOption::make_readable_formid("Responses"), "responses");
    }

    function test_readable_formid_implies_similar_name() {
        // Settings reject too-similar field names. For ASCII names, that must
        // include every pair whose readable form IDs collide.
        $collator = (new SettingValues($this->u_root))->icollator();
        $similar = function ($a, $b) use ($collator) {
            return $collator->compare(Options_SettingParser::name_similarity_key($a),
                                      Options_SettingParser::name_similarity_key($b)) === 0;
        };
        foreach ([["Final response", "Final-Response"], ["(Response)", "Response"],
                  ["Cnew", "CNEW!"], ["a_b", "a-b"], ["PC 1", "pc-1"],
                  ["Sf-x", "sf x"], ["Fold 'em", "fold-EM"]] as $p) {
            xassert_eqq(PaperOption::make_readable_formid($p[0]), PaperOption::make_readable_formid($p[1]));
            xassert($similar($p[0], $p[1]));
        }

        // generated names, including characters that reach reserved patterns
        $alphabet = "aAbB0 -_.'(sfcnewrpo";
        $x = 1;
        $byid = [];
        for ($i = 0; $i !== 5000; ++$i) {
            $n = "";
            $x = ($x * 1103515245 + 12345) & 0x7FFFFFFF;
            for ($len = 1 + $x % 7; $len !== 0; --$len) {
                $x = ($x * 1103515245 + 12345) & 0x7FFFFFFF;
                $n .= $alphabet[$x % strlen($alphabet)];
            }
            $byid[PaperOption::make_readable_formid($n)][$n] = true;
        }
        $npairs = 0;
        $bad = [];
        foreach ($byid as $names) {
            $names = array_keys($names);
            for ($i = 1; $i < count($names); ++$i) {
                ++$npairs;
                if (!$similar($names[0], $names[$i])) {
                    $bad[] = [$names[0], $names[$i]];
                }
            }
        }
        xassert_gt($npairs, 100);
        xassert_array_eqq($bad, []);
    }

    function test_csv_split_lines() {
        xassert_array_eqq(CsvParser::split_lines(""), []);
        xassert_array_eqq(CsvParser::split_lines("\r"), ["\r"]);
        xassert_array_eqq(CsvParser::split_lines("\n"), ["\n"]);
        xassert_array_eqq(CsvParser::split_lines("\r\n"), ["\r\n"]);
        xassert_array_eqq(CsvParser::split_lines("\r\r\n"), ["\r", "\r\n"]);
        xassert_array_eqq(CsvParser::split_lines("\r\naaa"), ["\r\n", "aaa"]);
        xassert_array_eqq(CsvParser::split_lines("\na\r\nb\rc\n"), ["\n", "a\r\n", "b\r", "c\n"]);
    }

    function test_csv_next_list() {
        $csv = new CsvParser("0,1,2\n3,4,5\n6,7\n8,9,10\n");
        xassert_array_eqq($csv->next_list(), ["0", "1", "2"]);
        xassert_array_eqq($csv->next_list(), ["3", "4", "5"]);
        xassert_array_eqq($csv->next_list(), ["6", "7"]);
        xassert_array_eqq($csv->next_list(), ["8", "9", "10"]);
        xassert_eqq($csv->next_list(), null);
    }

    function test_csv_landmark() {
        $csv = new CsvParser("0,1,2\n3,4,5\n");
        $csv->next_list();
        xassert_eqq($csv->landmark(), "line 1");
        $csv = new CsvParser("0,1,2\n3,4,5\n");
        $csv->set_filename("x.csv");
        $csv->next_list();
        $csv->next_list();
        xassert_eqq($csv->landmark(), "x.csv:2");
    }

    function test_csv_next_map() {
        $csv = new CsvParser("0,1,2\n3,4,5\n6,7\n8,9,10\n");
        xassert_array_eqq($csv->next_map(), ["0", "1", "2"]);
        xassert_array_eqq($csv->next_map(), ["3", "4", "5"]);
        xassert_array_eqq($csv->next_map(), ["6", "7"]);
        xassert_array_eqq($csv->next_map(), ["8", "9", "10"]);
        xassert_eqq($csv->next_map(), null);
    }

    function test_csv_next_list_header() {
        $csv = new CsvParser("0,1,2\n3,4,5\n6,7\n8,9,10\n");
        $csv->set_header($csv->next_row());
        xassert_array_eqq($csv->next_list(), ["3", "4", "5"]);
        xassert_array_eqq($csv->next_list(), ["6", "7"]);
        xassert_array_eqq($csv->next_list(), ["8", "9", "10"]);
        xassert_eqq($csv->next_list(), null);
    }

    function test_csv_next_map_header() {
        $csv = new CsvParser("0,1,2\n3,4,5\n6,7\n8,9,10\n");
        $csv->set_header($csv->next_row());
        xassert_array_eqq($csv->next_map(), ["0" => "3", "1" => "4", "2" => "5"]);
        xassert_array_eqq($csv->next_map(), ["0" => "6", "1" => "7"]);
        xassert_array_eqq($csv->next_map(), ["0" => "8", "1" => "9", "2" => "10"]);
        xassert_eqq($csv->next_map(), null);
    }

    function test_csv_next_row_header() {
        $csv = new CsvParser("0,1,2\n3,4,5\n6,7\n8,9,10\n");
        $csv->set_header($csv->next_row());
        xassert_array_eqq(iterator_to_array($csv->next_row()), ["0" => "3", "1" => "4", "2" => "5"]);
        xassert_array_eqq(iterator_to_array($csv->next_row()), ["0" => "6", "1" => "7"]);
        xassert_array_eqq(iterator_to_array($csv->next_row()), ["0" => "8", "1" => "9", "2" => "10"]);
        xassert_eqq($csv->next_row(), null);
    }

    function test_csv_row_set_component() {
        $csv = new CsvParser("2,1,0\n3,4,5\n6,7\n8,9,10\n");
        $csv->set_header($csv->next_row());
        $csvr = $csv->next_row();
        xassert(isset($csvr[0]));
        xassert_eqq($csvr[0], "3");
        $k = "0"; // Work around PHP bug #63217 in PHP 7.2 and before
        xassert(isset($csvr[$k]));
        xassert_eqq($csvr[$k], "5");
        xassert(!isset($csvr[3]));
        $csvr[3] = "10";
        xassert_eqq($csvr[3], "10");
        $csvr["xxxx"] = "1010";
        xassert_eqq($csvr["xxxx"], "1010");
        xassert_eqq($csvr["xxxxajajaj"], null);
    }

    function test_csv_header_transformations() {
        $csv = new CsvParser("Butts,Butt and Money,Yes\n3,4,5\n6,7\n8,9,10\n");
        $csv->set_header($csv->next_row());
        $csvr = $csv->next_row();
        xassert(isset($csvr[0]));
        xassert_eqq($csvr[0], "3");
        xassert(isset($csvr["butts"]));
        xassert_eqq($csvr["butts"], "3");
        xassert(isset($csvr["Butts"]));
        xassert_eqq($csvr["Butts"], "3");
        xassert(isset($csvr["butt_and_money"]));
        xassert_eqq($csvr["butt_and_money"], "4");
        $csvr = $csv->next_row();
        xassert(!isset($csvr[2]));
        $csvr["Yes"] = "Hi";
        xassert_eqq($csvr[2], "Hi");
    }

    function test_csv_json() {
        $csv = CsvParser::make_json(json_decode('[
    {"pid":2,"Butts and Money":4,"thing":true},
    {"paper":4, "Fungi": 10}
]'));
        $csv->add_synonym("pid", "paper");
        $csvr = $csv->next_row();
        xassert_eqq($csvr["pid"], "2");
        xassert_eqq($csvr["butts_and_money"], "4");
        xassert_eqq($csvr["thing"], "Y");
        $csvr = $csv->next_row();
        xassert_eqq($csvr["pid"], "4");
        xassert_eqq($csvr["Fungi"], "10");
    }

    function test_csv_empty_content() {
        $csv = new CsvParser("", CsvParser::TYPE_COMMA_HEADER);
        xassert($csv->has_content());
        xassert_array_eqq($csv->header(), []);
        xassert_eqq($csv->next_row(), null);
        xassert_eqq($csv->progress_max(), 0);

        $csv = new CsvParser("\n\r\n\n", CsvParser::TYPE_COMMA_HEADER);
        xassert_array_eqq($csv->header(), []);
        xassert_eqq($csv->next_row(), null);

        $csv = new CsvParser("");
        $csv->set_header($csv->next_list());
        xassert_array_eqq($csv->header(), []);
        xassert_eqq($csv->next_row(), null);

        $csv = new CsvParser([], CsvParser::TYPE_COMMA_HEADER);
        xassert_array_eqq($csv->header(), []);
        xassert_eqq($csv->next_row(), null);

        $csv = new CsvParser(fopen("php://memory", "w+"), CsvParser::TYPE_COMMA_HEADER);
        xassert_array_eqq($csv->header(), []);
        xassert_eqq($csv->next_row(), null);

        $n = 0;
        foreach (new CsvParser("") as $row) {
            ++$n;
        }
        xassert_eqq($n, 0);
    }

    function test_csv_header_only() {
        $csv = new CsvParser("a,b\n", CsvParser::TYPE_COMMA_HEADER);
        xassert_array_eqq($csv->header(), ["a", "b"]);
        xassert_eqq($csv->next_row(), null);
    }

    function test_csv_no_content() {
        $csv = new CsvParser;
        xassert(!$csv->has_content());
        $csv->set_content("a,b\n1,2\n");
        xassert($csv->has_content());
        $csv->set_header($csv->next_list());
        xassert_eqq($csv->next_map(), ["a" => "1", "b" => "2"]);

        $csv = new CsvParser(null, CsvParser::TYPE_TAB);
        xassert(!$csv->has_content());
        $csv->set_content("a\tb\n1\t2\n");
        $csv->set_header($csv->next_list());
        xassert_eqq($csv->next_map(), ["a" => "1", "b" => "2"]);
    }

    function test_csv_stream() {
        $f = fopen("php://memory", "w+");
        fwrite($f, "a,b\n1,2\n3");
        rewind($f);
        $csv = new CsvParser($f, CsvParser::TYPE_COMMA_HEADER);
        xassert_eqq($csv->next_map(), ["a" => "1", "b" => "2"]);
        xassert_eqq($csv->next_map(), ["a" => "3"]);
        xassert_eqq($csv->next_map(), null);
    }

    function test_csv_iterate_rewind() {
        $csv = new CsvParser("a,b\n\n1,2\n3,4\n", CsvParser::TYPE_COMMA_HEADER);
        $x = [];
        foreach ($csv as $row) {
            $x[] = $row["b"];
        }
        foreach ($csv as $row) {
            $x[] = $row["a"];
        }
        xassert_array_eqq($x, ["2", "4", "1", "3"]);
    }

    function test_csv_peek_list() {
        $csv = new CsvParser("a\nb\n");
        xassert_array_eqq($csv->peek_list(), ["a"]);
        xassert_array_eqq($csv->next_list(), ["a"]);
        xassert_array_eqq($csv->next_list(), ["b"]);
        xassert_eqq($csv->peek_list(), null);
    }

    function test_csv_set_header_null() {
        $csv = new CsvParser("x,y\n");
        $csv->set_header(["p", "Q r"]);
        xassert_eqq($csv->column("q_r"), 1);
        $csv->set_header(null);
        xassert_array_eqq($csv->header(), []);
        xassert_eqq($csv->column("p"), -1);
        xassert_eqq($csv->column("q_r"), -1);
        xassert_array_eqq($csv->next_map(), ["x", "y"]);
    }

    function test_csv_set_header_twice() {
        $csv = new CsvParser("First Name,Email\nA,a@x\n");
        $csv->set_header($csv->next_list());
        $csv->set_header(["first", "email"]);
        $csvr = $csv->next_row();
        xassert_eqq($csvr["first"], "A");
        xassert_eqq($csvr["email"], "a@x");
        xassert_eqq($csvr["First Name"], null);
    }

    function test_csv_header_names() {
        $csv = new CsvParser("Butts,,Butt and  Money,butts2\n1,2,3,4\n");
        $csv->set_header($csv->next_list());
        xassert_eqq($csv->column("butts"), 0);
        xassert_eqq($csv->column("Butts"), 0);
        xassert_eqq($csv->column("butt_and_money"), 2);
        xassert_eqq($csv->column_name(1), 1);
        xassert_eqq($csv->column_name("butts2"), "butts2");
        xassert_eqq($csv->column_at(1), 1);
        xassert_eqq($csv->next_map(), ["Butts" => "1", 1 => "2", "Butt and  Money" => "3", "butts2" => "4"]);

        // case-insensitive lookup is disabled when names differ only in case
        $csv = new CsvParser("A,a\n1,2\n");
        $csv->set_header($csv->next_list());
        xassert_eqq($csv->column("A"), 0);
        xassert_eqq($csv->column("a"), 1);
    }

    function test_csv_max_columns() {
        $csv = new CsvParser("a,b,c\n1,2,3\n");
        $csv->set_max_columns(2);
        $csv->set_header($csv->next_list());
        xassert_array_eqq($csv->header(), ["a", "b"]);
        xassert($csv->header_truncated());
    }

    function test_csv_json_numeric_keys() {
        $csv = CsvParser::make_json(json_decode('[{"0":"x","a":1}]'));
        xassert_eqq($csv->column("a"), 1);
        xassert_eqq($csv->next_row()["a"], "1");
    }

    function test_csv_table_box() {
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->select(["id", "title"]);
        $t->add_row(["id" => 1, "title" => "Short"]);
        $t->add_row(["id" => 137, "title" => "A longer title"]);
        // numeric `id` column auto-right-aligned, `title` left-aligned
        xassert_eqq($t->unparse(),
            "+-----+----------------+\n"
            . "|  id | title          |\n"
            . "+-----+----------------+\n"
            . "|   1 | Short          |\n"
            . "| 137 | A longer title |\n"
            . "+-----+----------------+\n");
    }

    function test_csv_table_rule() {
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_RULE | CsvGenerator::TABLE_ASCII);
        $t->select(["id", "title"]);
        $t->add_row(["id" => 1, "title" => "Short"]);
        $t->add_row(["id" => 137, "title" => "A longer title"]);
        // trailing whitespace on the last column is trimmed
        xassert_eqq($t->unparse(),
            " id  title\n"
            . "---  --------------\n"
            . "  1  Short\n"
            . "137  A longer title\n");
    }

    function test_csv_table_unicode_width() {
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_RULE | CsvGenerator::TABLE_ASCII);
        xassert_eqq($t->table_width("abc"), 3);
        xassert_eqq($t->table_width("café"), 4);
        // a 5-wide accented value should pad the same as a 5-wide ASCII value
        $t->add_row(["café", "x"]);
        $t->add_row(["abcde", "y"]);
        xassert_eqq($t->unparse(), "café   x\nabcde  y\n");
        // truncate width counts the first line plus room for "..."
        $tt = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_TRUNCATE);
        xassert_eqq($tt->table_width("café"), 4);
        xassert_eqq($tt->table_width("café\nlong"), 7);
    }

    function test_csv_table_align() {
        // explicit alignment overrides the numeric auto-detection
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_RULE | CsvGenerator::TABLE_ASCII);
        $t->select(["n", "v"]);
        $t->set_cell_align("n", "l")->set_cell_align("v", "c");
        $t->add_row(["n" => 1, "v" => "x"]);
        $t->add_row(["n" => 200, "v" => "yyy"]);
        xassert_eqq($t->unparse(),
            "n     v\n"
            . "---  ---\n"
            . "1     x\n"
            . "200  yyy\n");
    }

    function test_csv_table_center() {
        // centering with odd padding puts the extra space on the right
        // ("a" in width 4: 1 space left, 2 right); box style keeps both sides
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->select(["c"]);
        $t->set_cell_align("c", "c");
        $t->add_row(["c" => "a"]);
        $t->add_row(["c" => "wxyz"]);
        xassert_eqq($t->unparse(),
            "+------+\n"
            . "|  c   |\n"
            . "+------+\n"
            . "|  a   |\n"
            . "| wxyz |\n"
            . "+------+\n");
    }

    function test_csv_table_wrap() {
        // long word boundaries soft-wrap; the row grows to multiple lines
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_RULE
            | CsvGenerator::TABLE_ASCII);
        $t->set_table_max_width(18)->select(["id", "title"]);
        $t->add_row(["id" => 1, "title" => "the quick brown fox jumps"]);
        $t->add_row(["id" => 2, "title" => "short"]);
        // budget 18 - 2 gutter = 16 content; id width 2, title shrinks to 14
        xassert_eqq($t->unparse(),
            "id  title\n"
            . "--  --------------\n"
            . " 1  the quick\n"
            . "    brown fox\n"
            . "    jumps\n"
            . " 2  short\n");
    }

    function test_csv_table_wrap_box() {
        // box style: continuation lines keep borders and pad the non-wrapped
        // column blank; a short row stays single-line
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->set_table_max_width(22)->select(["id", "title"]);
        $t->add_row(["id" => 1, "title" => "the quick brown fox"]);
        $t->add_row(["id" => 2, "title" => "hi"]);
        xassert_eqq($t->unparse(),
            "+----+---------------+\n"
            . "| id | title         |\n"
            . "+----+---------------+\n"
            . "|  1 | the quick     |\n"
            . "|    | brown fox     |\n"
            . "|  2 | hi            |\n"
            . "+----+---------------+\n");
    }

    function test_csv_table_wrap_multicolumn() {
        // when an earlier column wraps deeper than a later one, continuation
        // lines render the later column blank (and emit no warnings)
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->set_table_max_width(20)->select(["title", "x"]);
        $t->add_row(["title" => "the quick brown fox", "x" => "y"]);
        xassert_eqq($t->unparse(),
            "+--------------+---+\n"
            . "| title        | x |\n"
            . "+--------------+---+\n"
            . "| the quick    | y |\n"
            . "| brown fox    |   |\n"
            . "+--------------+---+\n");
    }

    function test_csv_table_newline() {
        // an interior newline splits a cell across lines...
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->select(["n", "v"]);
        $t->add_row(["n" => "alpha\nbeta", "v" => "x"]);
        $t->add_row(["n" => "g", "v" => "y"]);
        xassert_eqq($t->unparse(),
            "+-------+---+\n"
            . "| n     | v |\n"
            . "+-------+---+\n"
            . "| alpha | x |\n"
            . "| beta  |   |\n"
            . "| g     | y |\n"
            . "+-------+---+\n");

        // ...a trailing newline is trimmed (not misread as a comment line)...
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->select(["n", "v"]);
        $t->add_row(["n" => "a", "v" => "trailing\n"]);
        $t->add_row(["n" => "b", "v" => "z"]);
        xassert_eqq($t->unparse(),
            "+---+----------+\n"
            . "| n | v        |\n"
            . "+---+----------+\n"
            . "| a | trailing |\n"
            . "| b | z        |\n"
            . "+---+----------+\n");

        // ...and CRLF normalizes to a split with no stray CR.
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->select(["n"]);
        $t->add_row(["n" => "one\r\ntwo"]);
        xassert_eqq($t->unparse(),
            "+-----+\n"
            . "| n   |\n"
            . "+-----+\n"
            . "| one |\n"
            . "| two |\n"
            . "+-----+\n");
    }

    function test_csv_table_wrap_hardbreak() {
        // a word longer than its column is hard-broken across lines rather
        // than overflowing and breaking the box alignment
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->set_table_max_width(14)->select(["w"]);
        $t->add_row(["w" => "abcdefghijklmnop"]);
        xassert_eqq($t->unparse(),
            "+------------+\n"
            . "| w          |\n"
            . "+------------+\n"
            . "| abcdefghij |\n"
            . "| klmnop     |\n"
            . "+------------+\n");
    }

    #[RequirePhp("8.5")]
    function test_csv_table_many_lines() {
        // rendering is linear in the text, even for many short lines
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII);
        $t->select(["w"]);
        $t->add_row(["w" => "a" . str_repeat("\n", 100000) . "a"]);
        $t0 = microtime(true);
        xassert_eqq($t->unparse(),
            "+---+\n| w |\n+---+\n| a |\n"
            . str_repeat("|   |\n", 99999)
            . "| a |\n+---+\n");
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_csv_table_truncate() {
        // TABLE_TRUNCATE limits each cell to one line; a multi-line cell is
        // clipped to its first line with "..." (column sized to fit the "...")
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII
            | CsvGenerator::TABLE_TRUNCATE);
        $t->select(["n", "v"]);
        $t->add_row(["n" => "alpha\nbeta", "v" => "x"]);
        $t->add_row(["n" => "g", "v" => "y"]);
        xassert_eqq($t->unparse(),
            "+----------+---+\n"
            . "| n        | v |\n"
            . "+----------+---+\n"
            . "| alpha... | x |\n"
            . "| g        | y |\n"
            . "+----------+---+\n");

        // with a max width, an over-wide cell is clipped to fit the column
        $t = new CsvGenerator(CsvGenerator::TYPE_TABLE | CsvGenerator::TABLE_ASCII
            | CsvGenerator::TABLE_TRUNCATE);
        $t->set_table_max_width(20)->select(["id", "title"]);
        $t->add_row(["id" => 1, "title" => "the quick brown fox"]);
        $t->add_row(["id" => 2, "title" => "hi"]);
        xassert_eqq($t->unparse(),
            "+----+-------------+\n"
            . "| id | title       |\n"
            . "+----+-------------+\n"
            . "|  1 | the quic... |\n"
            . "|  2 | hi          |\n"
            . "+----+-------------+\n");
    }

    function test_numrangejoin() {
        xassert_eqq(numrangejoin([1, 2, 3, 4, 6, 8]), "1–4, 6, and 8");
        xassert_eqq(numrangejoin(["#1", "#2", "#3", 4, "xx6", "xx7", 8]), "#1–3, 4, xx6–7, and 8");
    }

    function test_php_behavior() {
        xassert(PHP_VERSION_ID >= 80100);
        xassert_eqq(substr("", 0, 1), ""); // UGH
        xassert(!ctype_digit(""));
        xassert_eqq(!!preg_match('/\A\pZ\z/u', ' '), true);
    }

    function test_str_starts_ends() {
        xassert(str_starts_with("", ""));
        xassert(str_starts_with("a", ""));
        xassert(str_starts_with("a", "a"));
        xassert(!str_starts_with("a", "ab"));
        xassert(str_starts_with("abc", "ab"));
        xassert(str_ends_with("", ""));
        xassert(str_ends_with("a", ""));
        xassert(str_ends_with("a", "a"));
        xassert(!str_ends_with("a", "ab"));
        xassert(str_ends_with("abc", "bc"));
        xassert(stri_ends_with("", ""));
        xassert(stri_ends_with("a", ""));
        xassert(stri_ends_with("a", "A"));
        xassert(!stri_ends_with("a", "Ab"));
        xassert(stri_ends_with("abc", "Bc"));
    }

    function test_gmp_shim() {
        $a = GMPShim::init("0");
        xassert_eqq(GMPShim::testbit($a, 0), false);
        xassert_eqq(GMPShim::testbit($a, 1), false);
        xassert_eqq(GMPShim::testbit($a, 63), false);
        xassert_eqq(GMPShim::testbit($a, 64), false);
        xassert_eqq(GMPShim::scan1($a, 0), -1);
        GMPShim::setbit($a, 10);
        xassert_eqq(GMPShim::testbit($a, 0), false);
        xassert_eqq(GMPShim::testbit($a, 10), true);
        xassert_eqq(GMPShim::testbit($a, 63), false);
        xassert_eqq(GMPShim::testbit($a, 64), false);
        xassert_eqq(GMPShim::scan1($a, 0), 10);
        xassert_eqq(GMPShim::scan1($a, 10), 10);
        xassert_eqq(GMPShim::scan1($a, 11), -1);
        GMPShim::setbit($a, 10, false);
        GMPShim::setbit($a, 63, true);
        GMPShim::setbit($a, 127, true);
        xassert_eqq(GMPShim::testbit($a, 0), false);
        xassert_eqq(GMPShim::testbit($a, 10), false);
        xassert_eqq(GMPShim::testbit($a, 63), true);
        xassert_eqq(GMPShim::testbit($a, 64), false);
        xassert_eqq(GMPShim::testbit($a, 127), true);
        xassert_eqq(GMPShim::scan1($a, 0), 63);
        xassert_eqq(GMPShim::scan1($a, 63), 63);
        xassert_eqq(GMPShim::scan1($a, 64), 127);
    }

    function test_json() {
        $jb = new JsonParser;
        xassert_eqq(json_encode($jb->set_input("{}")->base_decode()), "{}");
        xassert_eqq($jb->set_input('"\\u0030"')->base_decode(), "0");
        xassert_eqq(json_encode($jb->set_input('"\\u0030"')->base_decode()), '"0"');
        xassert_eqq(json_encode($jb->set_input('""')->base_decode()), '""');
        xassert_eqq(json_encode($jb->set_input('"')->base_decode()), 'null');
        xassert_eqq(json_encode($jb->set_input('"\\""')->base_decode()), '"\\""');
        xassert_eqq(json_encode($jb->set_input('"\\"\\\\"')->base_decode()), '"\\"\\\\"');
        xassert_eqq(json_encode($jb->set_input('"\\"\\\\\\')->base_decode()), 'null');
        xassert_eqq(json_encode($jb->set_input("null")->base_decode()), "null");
        xassert_eqq(json_encode($jb->set_input("true")->base_decode()), "true");
        xassert_eqq(json_encode($jb->set_input("false")->base_decode()), "false");
        xassert_eqq($jb->set_input('"')->base_decode(), null);
        xassert_eqq($jb->set_input("\"\r\n\"")->base_decode(), null);
        xassert_eqq($jb->set_input("\"\027\"")->base_decode(), null);
        xassert_eqq($jb->set_input(json_encode("–"))->base_decode(), "–");
        xassert_eqq($jb->set_input(json_encode("\xE2\x80\xA8\xE2\x80\xA9"))->base_decode(), "\xE2\x80\xA8\xE2\x80\xA9");
        xassert_eqq(json_encode($jb->set_input('{"1":"1"}')->base_decode()), '{"1":"1"}');
        xassert_eqq(json_encode($jb->set_input('[1,"1"]   ')->base_decode()), '[1,"1"]');
        xassert_eqq(json_encode($jb->set_input('[1,"1"]   !')->base_decode()), "null");

        $input = '{
    "a": ["b", "c"],
    "b": {
        "c": "d"
    }
}';
        $jp = (new JsonParser)->set_input($input)->set_flags(JSON_THROW_ON_ERROR)->set_filename("x.txt");
        xassert_eqq($jp->position_landmark(11), "x.txt:2:10");
        xassert_eqq($jp->path_landmark(" . a   "), "x.txt:2:10");
        xassert_eqq($jp->path_landmark("\$.a"), "x.txt:2:10");
        xassert_eqq($jp->path_landmark("b"), "x.txt:3:10");
        xassert_eqq($jp->path_landmark("a[0]"), "x.txt:2:11");
        xassert_eqq($jp->path_landmark("\$.a[0]"), "x.txt:2:11");
        xassert_eqq($jp->position_landmark(16), "x.txt:2:15");
        xassert_eqq($jp->path_landmark(".a.1"), "x.txt:2:16");
        xassert_eqq($jp->path_landmark("\$.a.1"), "x.txt:2:16");
        xassert_eqq($jp->path_landmark("[  \"b\"   ][   \"c\"]"), "x.txt:4:14");
        xassert_eqq($jp->path_landmark("\$[\"b\"].c"), "x.txt:4:14");
        xassert_eqq($jp->path_landmark("[  \"b\"   ][   \"c\"].d"), null);
        $jpp = $jp->path_position("\$");
        xassert_eqq($jpp->vpos1, 0);
        xassert_eqq($jpp->vpos2, strlen($input));

        xassert_eqq(JsonParser::path_push(null, 0), "\$[0]");
        xassert_eqq(JsonParser::path_push(null, "0"), "\$[0]");
        xassert_eqq(JsonParser::path_push(null, ""), "\$[\"\"]");
        xassert_eqq(JsonParser::path_push("\$[0]", "a"), "\$[0].a");
        xassert_eqq(JsonParser::path_push("\$[0]", "a\\"), "\$[0][\"a\\\\\"]");
        xassert_eqq(JsonParser::path_push("\$[0]", "\n"), "\$[0][\"\\n\"]");

        // numbers decode as json_decode does
        $jp = (new JsonParser)->set_assoc(true);
        xassert_eqq($jp->set_input("[1E2, -5, 0, -0, 1.0]")->base_decode(), [100.0, -5, 0, 0, 1.0]);
        xassert_eqq($jp->set_input("[9223372036854775807]")->base_decode(), [PHP_INT_MAX]);
        xassert_eqq($jp->set_input("[9223372036854775808]")->base_decode(), [9223372036854775808.0]);
        xassert_eqq($jp->set_input("[12345678901234567890]")->base_decode(), [12345678901234567890.0]);
        xassert_eqq($jp->set_input("[01]")->base_decode(), null);

        // strings
        xassert_eqq($jp->set_input("\"\\u00e9\\n\"")->base_decode(), "\u{e9}\n");
        xassert_eqq($jp->set_input("\"\027\"")->base_decode(), null);
        xassert_eqq($jp->last_error(), JSON_ERROR_CTRL_CHAR);
        xassert_eqq($jp->error_pos, 1);
        xassert_eqq($jp->set_input("\"abc")->base_decode(), null);
        xassert_eqq($jp->last_error(), JSON_ERROR_SYNTAX);
        xassert_eqq($jp->error_pos, 4);

        // invalid UTF-8 is rejected before parsing, with a position
        xassert_eqq($jp->set_input("[\"a\xffb\"]")->base_decode(), null);
        xassert_eqq($jp->last_error(), JSON_ERROR_UTF8);
        xassert_eqq($jp->error_pos, 3);
        xassert_eqq($jp->set_input("[\"\xe2\x80\"]")->base_decode(), null);
        xassert_eqq($jp->last_error(), JSON_ERROR_UTF8);
        xassert_eqq($jp->error_pos, 2);
        xassert_eqq($jp->set_input("[\"\xe2\x80\xa8\"]")->base_decode(), ["\xe2\x80\xa8"]);
        xassert_eqq(Json::decode("[\"a\xffb\"]"), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_UTF8);

        // Json::decode locates errors by reparsing, except when that is
        // expensive and unhelpful
        xassert_eqq(Json::decode("null"), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);
        xassert_eqq(Json::decode("[1,]"), null);
        xassert_eqq(Json::last_error(), Json::ERROR_TRAILING_COMMA);
        xassert_str_contains(Json::last_error_msg(), "at character 3");
        xassert_eqq(Json::decode("[\"a\xffb\"]"), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_UTF8);
        xassert_str_contains(Json::last_error_msg(), "at character 3");
        xassert_eqq(Json::decode("[" . str_repeat(" ", JsonParser::MAX_LOCATE_SIZE) . "\"\xff\"]"), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_UTF8);
        xassert_str_contains(Json::last_error_msg(), "at character " . (JsonParser::MAX_LOCATE_SIZE + 2));
        xassert_eqq(Json::decode(str_repeat("[", 600) . str_repeat("]", 600)), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_DEPTH);
        xassert_not_str_contains(Json::last_error_msg(), "at character");
        xassert_eqq(Json::decode("[" . str_repeat(" ", JsonParser::MAX_LOCATE_SIZE) . "x]"), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_SYNTAX);
        xassert_not_str_contains(Json::last_error_msg(), "at character");
        xassert_eqq(Json::decode("[1, 2]"), [1, 2]);
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);
        $jp5 = (new JsonParser)->set_assoc(true)->set_flags(JsonParser::JSON5);
        $big5 = "[" . str_repeat(" ", JsonParser::MAX_LOCATE_SIZE) . "1, 2,]";
        xassert_eqq(Json::decode($big5, $jp5), [1, 2]);
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);
        xassert_eqq(Json::decode($big5 . "x", $jp5), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_STATE_MISMATCH);
        xassert_eqq($jp5->last_error(), JSON_ERROR_STATE_MISMATCH);
        xassert_str_contains(Json::last_error_msg(), "at character");
        $jpw = (new JsonParser)->set_assoc(true)->set_flags(JsonParser::JSON_EXTENDED_WHITESPACE);
        $bigw = "[" . str_repeat(" ", JsonParser::MAX_LOCATE_SIZE) . "1,\u{a0}2]";
        xassert_eqq(Json::decode($bigw, $jpw), [1, 2]);
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);
        // the parser's own decode carries its filename into messages
        $jpf = (new JsonParser("[1,]"))->set_filename("f.json");
        xassert_eqq($jpf->decode(), null);
        xassert_str_contains($jpf->last_error_msg(), "f.json:1:4");
        // a JSON5-only document still takes the fast path when it is plain JSON
        xassert_eqq((new JsonParser("[1, 2]"))->set_flags(JsonParser::JSON5)->decode(), [1, 2]);
        xassert_eqq((new JsonParser("[1, 2,] // c"))->set_flags(JsonParser::JSON5)->decode(), [1, 2]);

        // object keys
        xassert_eqq($jp->set_input("{\"a\\\"b\": 1, \"\": 2, \"c\\u00e9\": 3}")->base_decode(), ["a\"b" => 1, "" => 2, "c\u{e9}" => 3]);
        xassert_eqq($jp->set_input("{\"a\tb\": 1}")->base_decode(), null);
        xassert_eqq($jp->last_error(), JSON_ERROR_CTRL_CHAR);
        xassert_eqq($jp->error_pos, 3);
        xassert_eqq($jp->set_input("{\"a\":1,}")->base_decode(), null);
        xassert_eqq($jp->last_error(), Json::ERROR_TRAILING_COMMA);
        xassert_eqq($jp->error_pos, 7);
        $jpo = (new JsonParser)->set_assoc(false);
        xassert_eqq(json_encode($jpo->set_input("{\"\": 1}")->base_decode()), '{"":1}');
        xassert_eqq($jpo->set_input("{\"\\u0000a\": 1}")->base_decode(), null);
        xassert_eqq($jpo->last_error(), JSON_ERROR_INVALID_PROPERTY_NAME);

        // whitespace
        xassert_eqq($jp->set_input(" \t\r\n[ \n1 ,\t2\r]\n ")->base_decode(), [1, 2]);
    }

    function test_json_decode_user() {
        // normal input decodes as an object, no error
        $o = Json::decode_user('{"a":1,"authors":"x"}', 1000);
        xassert(is_object($o));
        xassert_eqq($o->a, 1);
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);

        // empty and over-length inputs are refused with distinct codes
        xassert_eqq(Json::decode_user("", 1000), null);
        xassert_eqq(Json::last_error(), JSON_ERROR_SYNTAX);
        xassert_eqq(Json::decode_user(str_repeat("a", 100), 10), null);
        xassert_eqq(Json::last_error(), Json::ERROR_TOO_LONG);

        // hash-collision-shaped input (many object members) is refused
        $evil = "{" . str_repeat('"Ez":0,', 15000) . '"Ez":0}';
        xassert_gt(strlen($evil), 8192);
        xassert_eqq(Json::decode_user($evil, 1 << 20), null);
        xassert_eqq(Json::last_error(), Json::ERROR_TOO_COMPLEX);

        // ...but a long string that merely contains many colons is not
        // collision-shaped: only structural colons count, so it decodes
        $colonstr = '{"u":"' . str_repeat("x:", 30000) . '"}';
        xassert_gt(strlen($colonstr), 8192);
        xassert(is_object(Json::decode_user($colonstr, 1 << 20)));
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);

        // small dense input is below the guard threshold and decodes
        $small = "{" . str_repeat('"a":0,', 1000) . '"a":0}';
        xassert_lt(strlen($small), 8192);
        xassert(is_object(Json::decode_user($small, 1 << 20)));
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);

        // a large *legitimate* bulk document — an array of many small objects,
        // not one hash-collision object — trips the default complexity cap
        $rows = [];
        for ($i = 0; $i !== 8000; ++$i) {
            $rows[] = "{\"email\":\"u{$i}@x.edu\",\"firstName\":\"F{$i}\",\"lastName\":\"L{$i}\"}";
        }
        $bulk = "[" . join(",", $rows) . "]";
        xassert_eqq(Json::decode_user($bulk, 1 << 20), null);
        xassert_eqq(Json::last_error(), Json::ERROR_TOO_COMPLEX);

        // ...but a caller that raises the complexity scale accepts it...
        $a = Json::decode($bulk, (new JsonParser)->set_user(1 << 20)->set_complexity_scale(4.0));
        xassert(is_array($a));
        xassert_eqq(count($a), 8000);
        xassert_eqq(Json::last_error(), JSON_ERROR_NONE);

        // ...and a scale of 0 lifts the cap entirely
        $a = Json::decode($bulk, (new JsonParser)->set_user(1 << 20)->set_complexity_scale(0));
        xassert(is_array($a));
        xassert_eqq(count($a), 8000);

        // the length limit still applies whatever the scale
        xassert_eqq(Json::decode(str_repeat("a", 100), (new JsonParser)->set_user(10)->set_complexity_scale(0)), null);
        xassert_eqq(Json::last_error(), Json::ERROR_TOO_LONG);
    }

    function test_json5() {
        $jp = (new JsonParser)->set_assoc(true);
        $jp5 = (new JsonParser)->set_assoc(true)->set_flags(JsonParser::JSON5);

        // surrogate pairs decode to the supplementary character
        xassert_eqq($jp5->set_input("['\\ud83d\\ude00']")->base_decode(), ["\u{1F600}"]);
        xassert_eqq($jp5->set_input("['a\\uD834\\uDD1Eb']")->base_decode(), ["a\u{1D11E}b"]);
        xassert_eqq($jp5->set_input("{'\\ud83d\\ude00': 1}")->base_decode(), ["\u{1F600}" => 1]);
        xassert_eqq($jp5->set_input("[\"\\ud83d\\ude00\\'\"]")->base_decode(), ["\u{1F600}'"]);
        xassert_eqq($jp5->set_input("['\\ud83d']")->base_decode(), null);
        xassert_eqq($jp5->error_type, JSON_ERROR_UTF16);

        xassert_eqq($jp->set_input("[\"a\"]")->base_decode(), ["a"]);
        xassert($jp->ok());
        xassert_eqq($jp5->set_input("[\"a\"]")->base_decode(), ["a"]);
        xassert($jp5->ok());
        xassert_eqq($jp->set_input("[\"a\",]")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("[\"a\",]")->base_decode(), ["a"]);
        xassert($jp5->ok());
        xassert_eqq($jp->set_input("[,]")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("[,]")->base_decode(), null);
        xassert(!$jp5->ok());

        xassert_eqq($jp->set_input("{\"a\":1}")->base_decode(), ["a" => 1]);
        xassert($jp->ok());
        xassert_eqq($jp5->set_input("{\"a\":1}")->base_decode(), ["a" => 1]);
        xassert($jp5->ok());
        xassert_eqq($jp->set_input("{\"a\":1,}")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("{\"a\":1,}")->base_decode(), ["a" => 1]);
        xassert($jp5->ok());
        xassert_eqq($jp->set_input("{\"b\",\"a\":1}")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("{\"b\",\"a\":1}")->base_decode(), null);
        xassert(!$jp5->ok());
        xassert_eqq($jp->set_input("{,}")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("{,}")->base_decode(), null);
        xassert(!$jp5->ok());

        xassert_eqq($jp->set_input("0x1A")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("0x1A")->base_decode(), 26);
        xassert($jp5->ok());
        xassert_eqq($jp->set_input("+12")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("+12")->base_decode(), 12);
        xassert($jp5->ok());

        xassert_eqq($jp->set_input("Infinity")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("Infinity")->base_decode(), INF);
        xassert($jp5->ok());

        xassert_eqq($jp->set_input("NaN")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("NaN")->base_decode(), NAN);
        xassert($jp5->ok());

        xassert_eqq($jp->set_input("// Comment\ntrue\n/* Yep */")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp5->set_input("// Comment\ntrue\n/* Yep */")->base_decode(), true);
        xassert($jp5->ok());

        xassert_eqq($jp5->set_input("'Hello.\t'")->base_decode(), "Hello.\t");
        xassert($jp5->ok());
        xassert_eqq($jp5->set_input("'Hello.\n'")->base_decode(), null);
        xassert(!$jp5->ok());
        xassert_eqq($jp5->set_input("'Hello.\\\n'")->base_decode(), "Hello.");
        xassert($jp5->ok());
        xassert_eqq($jp5->set_input("'Hello.\\\n\"'")->base_decode(), "Hello.\"");
        xassert($jp5->ok());
        xassert_eqq($jp5->set_input("\"Hello.\t'")->base_decode(), null);
        xassert(!$jp5->ok());
        xassert_eqq($jp5->set_input("\"Hello.\t\"")->base_decode(), "Hello.\t");
        xassert($jp5->ok());
        xassert_eqq($jp5->set_input("\"Hello.\n\"")->base_decode(), null);
        xassert(!$jp5->ok());
        xassert_eqq($jp5->set_input("\"Hello.\\\n\"")->base_decode(), "Hello.");
        xassert($jp5->ok());
        xassert_eqq($jp5->set_input("\"Hello.\\\n'\"")->base_decode(), "Hello.'");
        xassert($jp5->ok());

        xassert_eqq($jp->set_input("\"Hello.\t'")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp->set_input("\"Hello.\t\"")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp->set_input("\"Hello.\n\"")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp->set_input("\"Hello.\\\n\"")->base_decode(), null);
        xassert(!$jp->ok());
        xassert_eqq($jp->set_input("\"Hello.\\\n'\"")->base_decode(), null);
        xassert(!$jp->ok());

        xassert_eqq($jp5->set_input("{a:1}")->base_decode(), ["a" => 1]);
        xassert($jp5->ok());
        xassert_eqq($jp->set_input("{a:1}")->base_decode(), null);
        xassert(!$jp->ok());

        // numbers
        xassert_eqq($jp5->set_input("[1, 0x10, -0x10, +0x1F]")->base_decode(), [1, 16, -16, 31]);
        xassert_eqq($jp5->set_input("{a: 0xff}")->base_decode(), ["a" => 255]);
        xassert_eqq($jp5->set_input("[.5, -.5, 5., +12, -0]")->base_decode(), [0.5, -0.5, 5.0, 12, 0]);
        xassert_eqq($jp5->set_input("[9223372036854775808]")->base_decode(), [9223372036854775808.0]);
        xassert_eqq($jp5->set_input("0x10.5")->base_decode(), null);
        xassert_eqq($jp5->set_input("'a\xffb'")->base_decode(), null);
        xassert_eqq($jp5->last_error(), JSON_ERROR_UTF8);
        xassert_eqq($jp5->set_input("// c\n{a: 1, /* x */ b: [2,],}")->base_decode(), ["a" => 1, "b" => [2]]);
    }

    /** @param JsonParser $jp
     * @param string $input
     * @return list<JsonParserPosition> */
    private function get_member_positions($jp, $input) {
        $jpps = [];
        foreach ($jp->set_input($input)->member_positions(0) as $jpp) {
            $jpps[] = $jpp;
        }
        return $jpps;
    }

    function test_json_member_positions() {
        $jp = new JsonParser;
        xassert_eqq(json_encode($this->get_member_positions($jp, "    null ")),
                    '[[null,null,null,4,8]]');
        xassert_eqq(json_encode($this->get_member_positions($jp, "[  1   ,\n\n3,4] ")),
                    '[[0,null,null,3,4],[1,null,null,10,11],[2,null,null,12,13]]');
        xassert_eqq(json_encode($this->get_member_positions($jp, "{    \"a\": {\"b\":\"c\",\"d\":1001010101010101} } ")),
                    '[["a",5,8,10,40]]');
    }

    function test_object_replace_recursive() {
        $obj = (object) [];
        object_replace_recursive($obj, ["a" => 1]);
        xassert_eqq(json_encode($obj), '{"a":1}');

        object_replace_recursive($obj, (object) ["a" => 2]);
        xassert_eqq(json_encode($obj), '{"a":2}');

        $obj->a = 1;
        object_replace_recursive($obj, ["a" => 2]);
        xassert_eqq(json_encode($obj), '{"a":2}');

        $obj->a = 1;
        object_replace_recursive($obj, ["a" => null]);
        xassert_eqq(json_encode($obj), '{}');
    }

    function test_json_object_replace_recursive() {
        xassert_eqq(json_object_replace_recursive(null, ["a" => 1]), '{"a":1}');
        xassert_eqq(json_object_replace_recursive('{"a":1}', (object) ["a" => 2]), '{"a":2}');
        xassert_eqq(json_object_replace_recursive('{"a":1}', (object) ["b" => 2]), '{"a":1,"b":2}');
        xassert_eqq(json_object_replace_recursive('{"a":1}', (object) ["b" => 2, OBJECT_REPLACE_NO_RECURSE => true]), '{"b":2}');
        xassert_eqq(json_object_replace_recursive('{"a":1}', (object) ["b" => 2, OBJECT_REPLACE_NO_RECURSE => false]), '{"a":1,"b":2}');
        xassert_eqq(json_object_replace_recursive('{"a":1,"b":{"x":1},"c":{"y":1}}', (object) ["b" => ["y" => 2], "c" => [OBJECT_REPLACE_NO_RECURSE => true]]), '{"a":1,"b":{"x":1,"y":2},"c":{}}');
        xassert_eqq(json_object_replace_recursive('{"a":1}', ["a" => 2]), '{"a":2}');
        xassert_eqq(json_object_replace_recursive('{"a":1}', ["a" => null]), null);
    }

    function test_json_encode_browser_db() {
        $j = json_encode_db("\xE2\x80\xA8");
        xassert($j === "\"\xE2\x80\xA8\"" || $j === "\"\\u2028\"");;
        xassert_eqq(json_encode_browser("\xE2\x80\xA8"), "\"\\u2028\"");
        xassert_eqq(json_encode_db("å"), "\"å\"");
        $j = json_encode_browser("å");
        xassert($j === "\"\\u00e5\"" || $j === "\"å\"");;
        $j = json_encode_db("å\xE2\x80\xA8");
        xassert($j === "\"å\xE2\x80\xA8\"" || $j === "\"å\\u2028\"");
        $j = json_encode_browser("å\xE2\x80\xA8");
        xassert($j === "\"\\u00e5\\u2028\"" || $j === "\"å\\u2028\"");;
    }

    function test_session_list_ids() {
        xassert_eqq((new JsonParser("[1-2]"))->base_decode(), null);
        xassert_eqq(json_decode("[1-2]"), null);
        xassert_eqq((new JsonParser("[1,2,3-4,5,6-10,11]"))->base_decode(), null);
        xassert_eqq(json_decode("[1,2,3-4,5,6-10,11]"), null);

        xassert_eqq(SessionList::decode_ids("[1-2]"), [1,2]);
        xassert_eqq(SessionList::decode_ids("1 2"), [1,2]);
        xassert_eqq(SessionList::decode_ids("[1,2,3-4,5,6-10,11]"), [1,2,3,4,5,6,7,8,9,10,11]);
        xassert_eqq(SessionList::decode_ids("1 2 3 4 5 6 7 8 9 10 11"), [1,2,3,4,5,6,7,8,9,10,11]);
        xassert_eqq(SessionList::decode_ids(SessionList::encode_ids([1,2])), [1,2]);
        xassert_eqq(SessionList::decode_ids(SessionList::encode_ids([1,2,3,4,5,6,7,8,9,10,11])), [1,2,3,4,5,6,7,8,9,10,11]);
        xassert_eqq(SessionList::decode_ids(SessionList::encode_ids([1,3,5,7,9,10,11])), [1,3,5,7,9,10,11]);
        xassert_eqq(SessionList::decode_ids(SessionList::encode_ids([11,10,9,8,7,6,5,4,3,2,1])), [11,10,9,8,7,6,5,4,3,2,1]);
        xassert_eqq(SessionList::decode_ids(SessionList::encode_ids([10,9,7,1,3,5,5])), [10,9,7,1,3,5,5]);

        // check some old-style decodings
        xassert_eqq(SessionList::decode_ids("1z20zz34"), [1,20,34]);
        xassert_eqq(SessionList::decode_ids("10zjh"), [10,9,8,7,6,5,4,3,2]);
        xassert_eqq(SessionList::decode_ids("10Zh"), [10,9,8,7,6,5,4,3,2]);
        xassert_eqq(SessionList::decode_ids("10Zc"), [10,9,8,7]);
        xassert_eqq(SessionList::decode_ids("10ZCJa"), [10,9,8,7,5,4,1]);
        xassert_eqq(SessionList::decode_ids("45b"), [45,46,47]);
        xassert_eqq(SessionList::decode_ids("68q11Zzbzib99g74Zzf11Za33"), SessionList::decode_ids("[68-79,78-79,79,78,99-106,74,73-78,11,10,33]"));

        // check for short encodings
        xassert(strlen(SessionList::encode_ids([10,9,8,7])) <= 5);
        xassert(strlen(SessionList::encode_ids([10,9,8,7,5,4,1])) <= 7);

        // reject decodings that would expand past DECODE_LIMIT (DoS backstop)
        xassert_eqq(SessionList::decode_ids("1-100000000"), null);
    }

    /** @return array{int,string} */
    private function call_fail_bad_database() {
        $old_test_mode = Navigation::$test_mode;
        Navigation::$test_mode = 2;
        $qreq = (new Qrequest("GET"))->set_page("api")->set_conf($this->conf);
        $old_qreq = Qrequest::$main_request;
        Qrequest::set_main_request($qreq);
        $status = 0;
        ob_start();
        try {
            Multiconference::fail_bad_database($this->conf);
        } catch (PageCompletion $pc) {
            $status = Navigation::http_response_code();
        }
        $out = ob_get_clean();
        Navigation::$test_mode = $old_test_mode;
        if ($old_qreq) {
            Qrequest::set_main_request($old_qreq);
        }
        return [$status, $out];
    }

    function test_database_unavailable_is_not_nonexistence() {
        global $Opt;
        // an unreachable database server is temporary and logged; a missing
        // database is a nonexistent conference
        $cp = Dbl::parse_connection_params($Opt);
        $down = clone $cp;
        $down->host = "127.0.0.1";
        $down->port = 9;
        $down->socket = null;
        // (failed connections warn; that's expected here)
        xassert_eqq(@$down->connect(), null);
        xassert($down->transient());
        xassert_neqq($down->connect_error, "");
        $missing = clone $cp;
        $missing->name = "hotcrp_testdb_nonexistent";
        xassert_eqq(@$missing->connect(), null);
        xassert_neqq($missing->connect_errno, 0);
        xassert(!$missing->transient());

        // a nonexistent conference with its own (nonexistent) account
        $noacct = clone $cp;
        $noacct->name = $noacct->user = "hotcrp_testdb_nonexistent";
        xassert_eqq(@$noacct->connect(), null);
        xassert_in_eqq($noacct->connect_errno, [1045, 1698]);
        xassert($noacct->per_database_user());
        // a broken shared account
        $sharedacct = clone $cp;
        $sharedacct->user = "hotcrp_nonexistent_user";
        xassert_eqq(@$sharedacct->connect(), null);
        xassert_in_eqq($sharedacct->connect_errno, [1045, 1698]);
        xassert(!$sharedacct->per_database_user());
        xassert(!$down->missing());

        // 1045/1698 (bad account) means a missing database only for
        // per-database users; a broken shared account is a server problem
        $pcp = function ($opt) {
            return Dbl::parse_connection_params($opt);
        };
        xassert($pcp(["dbName" => "x"])->per_database_user());
        xassert(!$pcp(["dbName" => "x", "dbUser" => "shared"])->per_database_user());
        xassert($pcp(["dbName" => "x", "dbUser" => "x"])->per_database_user());
        xassert($pcp(["confid" => "c", "dbName" => "db_\${confid}", "dbUser" => "u_\${confid}"])->per_database_user());
        xassert(!$pcp(["confid" => "c", "dbName" => "db_\${confid}", "dbUser" => "shared"])->per_database_user());
        xassert(!$pcp(["dsn" => "mysql://shared:pw@localhost/x"])->per_database_user());
        xassert($pcp(["confid" => "c", "dsn" => "mysql://u_\${confid}:pw@localhost/\${confid}"])->per_database_user());
        $per = $pcp(["dbName" => "x"]);
        $shared = $pcp(["dbName" => "x", "dbUser" => "shared"]);
        foreach ([1044, 1049] as $errno) {
            $per->connect_errno = $shared->connect_errno = $errno;
            xassert($per->missing());
            xassert($shared->missing());
        }
        foreach ([1045, 1698] as $errno) {
            $per->connect_errno = $shared->connect_errno = $errno;
            xassert($per->missing());
            xassert(!$shared->missing());
        }
        $per->connect_errno = 2002;
        xassert(!$per->missing());
        xassert($per->transient());

        // `Conf` keeps its connection parameters, including a failed attempt
        xassert($this->conf->dbparams instanceof Dbl_ConnectionParams);
        xassert_eqq($this->conf->dbparams->connect_errno, 0);
        $dconf = @new Conf(["dsn" => "mysql://nobody@127.0.0.1:9/hotcrp_testdb"], true);
        xassert(!$dconf->dblink);
        $dcp = $dconf->dbparams;
        xassert($dcp instanceof Dbl_ConnectionParams);
        xassert($dcp->transient());
        xassert_neqq($dcp->connect_error, "");
        // ...or null if there was nothing to try
        $dconf = @new Conf(["dbName" => ""], true);
        xassert(!$dconf->dblink);
        xassert_eqq($dconf->dbparams, null);

        $old = [$this->conf->opt("multiconference"), $this->conf->opt("confid"), $this->conf->dbparams];
        $old_log = ini_get("error_log");
        $logfn = tempnam(sys_get_temp_dir(), "hotcrp-errlog");
        ini_set("error_log", $logfn);
        $fail = function ($xcp) use ($logfn) {
            /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
            $this->conf->dbparams = $xcp;
            file_put_contents($logfn, "");
            [$status, $out] = $this->call_fail_bad_database();
            return [$status, $out, file_get_contents($logfn)];
        };

        // multiconference: only a missing conference is 404, and unlogged
        $this->conf->set_opt("multiconference", true);
        $this->conf->set_opt("confid", "testconf");
        [$status, $out, $log] = $fail($down);
        xassert_eqq($status, 503);
        xassert_str_contains($out, "temporarily unavailable");
        xassert_str_contains($log, "Unable to connect to database");
        foreach ([$missing, $noacct, null] as $xcp) {
            [$status, $out, $log] = $fail($xcp);
            xassert_eqq($status, 404);
            xassert_str_contains($out, "“testconf” conference does not exist");
            xassert_eqq($log, "");
        }
        // ...but with a shared user, a bad account breaks every conference
        [$status, $out, $log] = $fail($sharedacct);
        xassert_eqq($status, 503);
        xassert_str_contains($out, "unable to connect to its database");
        xassert_str_contains($log, "1045");
        // ...an unexpected error is the administrator's problem
        $blocked = clone $missing;
        $blocked->connect_errno = 1129;
        $blocked->connect_error = "Host is blocked";
        [$status, $out, $log] = $fail($blocked);
        xassert_eqq($status, 503);
        xassert_str_contains($out, "unable to connect to its database");
        xassert_str_contains($log, "1129 Host is blocked");

        // single conference: always 503 and logged
        $this->conf->set_opt("multiconference", null);
        [$status, $out, $log] = $fail($missing);
        xassert_eqq($status, 503);
        xassert_str_contains($out, "unable to connect to its database");
        xassert_str_contains($log, "Unable to connect to database");
        [$status, $out, $log] = $fail(null);
        xassert_eqq($status, 503);
        xassert_str_contains($log, "no database configuration");

        $this->conf->set_opt("multiconference", $old[0]);
        $this->conf->set_opt("confid", $old[1]);
        /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
        $this->conf->dbparams = $old[2];
        ini_set("error_log", $old_log);
        @unlink($logfn);
        $dblink = $cp->connect();
        xassert(!!$dblink);
        xassert_eqq($cp->connect_errno, 0);
        $dblink->close();
    }

    function test_contactdb_is_not_conference() {
        $dbname = function ($opt) {
            $conf = new Conf($opt + [
                "multiconference" => true, "dbUser" => "u", "dbPassword" => "p",
                "contactdbDsn" => "mysql://u:p@localhost/shared_cdb"
            ], false);
            xassert_eqq($conf->dbparams === null, $conf->dbname === null);
            return $conf->dbname;
        };
        xassert_eqq($dbname(["confid" => "shared_cdb"]), null);
        xassert_eqq($dbname(["confid" => "Shared_CDB"]), null);
        // the check applies to the database name, not the conference ID
        $tmpl = "shared_\${confid}";
        xassert_eqq($dbname(["confid" => "cdb", "dbName" => $tmpl]), null);
        xassert_eqq($dbname(["confid" => "cdb", "dsn" => "mysql://u:p@localhost/{$tmpl}"]), null);
        xassert_eqq($dbname(["confid" => "shared_cdb", "dbName" => $tmpl]), "shared_shared_cdb");
        // similar names are allowed
        foreach (["someconf", "cdb", "_cdb", "shared_cdb2", "xshared_cdb", "localhost"] as $confid) {
            xassert_eqq($dbname(["confid" => $confid]), $confid);
        }
        // no contact database, no restriction
        xassert_eqq($dbname(["confid" => "shared_cdb", "contactdbDsn" => null]), "shared_cdb");
    }

    function test_session_list_decode_limit() {
        // DECODE_LIMIT bounds the total, however the IDs are spelled
        $lim = SessionList::DECODE_LIMIT;
        xassert_eqq(count(SessionList::decode_ids("q{$lim}") ?? []), $lim);
        xassert_eqq(SessionList::decode_ids("q" . ($lim + 1)), null);
        xassert_eqq(SessionList::decode_ids("q{$lim}q1"), null);
        xassert_eqq(SessionList::decode_ids("q{$lim}a"), null);
        xassert_eqq(count(SessionList::decode_ids("q" . ($lim - 1) . "a") ?? []), $lim);
        xassert_eqq(count(SessionList::decode_ids("1-{$lim}") ?? []), $lim);
        xassert_eqq(SessionList::decode_ids("1-" . ($lim + 1)), null);
        xassert_eqq(SessionList::decode_ids("1-{$lim} " . ($lim + 5)), null);
        xassert_eqq(SessionList::decode_ids("5 1-{$lim}"), null);
        xassert_eqq(count(SessionList::decode_ids(json_encode(range(1, $lim))) ?? []), $lim);
        xassert_eqq(SessionList::decode_ids(json_encode(range(1, $lim + 1))), null);
        // with ranges, a range is one entry
        xassert_eqq(SessionList::decode_ids("1-99999999999 5", true), [[1, 99999999999], 5]);
        xassert_eqq(SessionList::decode_ids("q99999999999", true), [[0, 99999999998]]);
    }

    /** @return list<int> */
    function random_paper_ids() {
        $a = [];
        $n = mt_rand(1, 10);
        $p = null;
        for ($i = 0; $i < $n; ++$i) {
            $p1 = mt_rand(1, $p === null ? 100 : 150);
            if ($p1 > 100) {
                $p1 = max(1, (int) $p + (int) round(($p1 - 125) / 8));
            }
            $p2 = 20 - (int) sqrt(mt_rand(0, 399));
            if (mt_rand(1, 4) === 1) {
                for ($p = $p1; $p >= 1 && $p > $p1 - $p2; --$p)
                    $a[] = $p;
            } else {
                for ($p = $p1; $p < $p1 + $p2; ++$p)
                    $a[] = $p;
            }
        }
        return $a;
    }

    function test_random_session_list_ids() {
        for ($i = 0; $i < 1000; ++$i) {
            $ids = $this->random_paper_ids();
            //file_put_contents("/tmp/x", "if (JSON.stringify(decode_ids(" . json_encode(SessionList::encode_ids($ids)) . ")) !== " . json_encode(json_encode($ids)) . ") throw new Error;\n", FILE_APPEND);
            $encoded_ids = SessionList::encode_ids($ids);
            $decoded_ids = SessionList::decode_ids($encoded_ids);
            if ($ids !== $decoded_ids) {
                xassert_eqq(json_encode($ids), json_encode($decoded_ids));
                error_log("! Encoded version: $encoded_ids");
            }
        }
    }

    function test_obscure_time() {
        $t = $this->conf->parse_time("Sep 1, 2010 00:00:01");
        $t0 = $this->conf->obscure_time($t);
        xassert_eqq($this->conf->unparse_time_obscure($t0), "Sep 1, 2010");
        xassert_eqq($this->conf->unparse_time($t0), "Sep 1, 2010, 12 PM EDT");

        $t = $this->conf->parse_time("Sep 1, 2010 23:59:59");
        $t0 = $this->conf->obscure_time($t);
        xassert_eqq($this->conf->unparse_time_obscure($t0), "Sep 1, 2010");
        xassert_eqq($this->conf->unparse_time($t0), "Sep 1, 2010, 12 PM EDT");
    }

    function test_parse_time_long() {
        $t = $this->conf->parse_time(str_repeat(" ", 1000) . "29 May 2018 11:00:00 EDT" . str_repeat(" ", 1000));
        xassert_eqq($t, 1527606000);
    }

    #[RequirePhp("8.5")]
    function test_parse_time_long_complexity() {
        foreach (["-", "+", "utc+", "aoe "] as $w) {
            $t0 = microtime(true);
            xassert_eqq($this->conf->parse_time(str_repeat($w, 50000) . "\nx"), false);
            xassert_lt(microtime(true) - $t0, 0.1);
        }
    }

    function test_timezones() {
        $t = $this->conf->parse_time("29 May 2018 11:00:00 EDT");
        xassert_eqq($t, 1527606000);
        $t = $this->conf->parse_time("May 29, 2018 11:00:00 EDT");
        xassert_eqq($t, 1527606000);
        $t = $this->conf->parse_time("May 29, 2018 03:00:00 AoE");
        xassert_eqq($t, 1527606000);
        $this->conf->set_opt("timezone", "Etc/GMT+12");
        $this->conf->refresh_settings();
        $this->conf->refresh_globals();
        $t = $this->conf->parse_time("May 29, 2018 03:00:00");
        xassert_eqq($t, 1527606000);
        $t = $this->conf->unparse_time(1527606000);
        xassert_eqq($t, "May 29, 2018, 3 AM AoE");
        $t = $this->conf->parse_time("May 29, 2018, 23:59:59 AoE");
        xassert_eqq($t, 1527681599);
        $t = $this->conf->parse_time("May 29, 2018 AoE");
        xassert_eqq($t, 1527681599);
        $t = $this->conf->parse_time("29 May 2018 AoE");
        xassert_eqq($t, 1527681599);
        $t = $this->conf->parse_time("May 29, 2018 12 AM AoE");
        xassert_eqq($t, 1527595200);
        $t = $this->conf->parse_time("May 29, 2018 12am AoE");
        xassert_eqq($t, 1527595200);
        $t = $this->conf->parse_time("29 May 2018 12 AM AoE");
        xassert_eqq($t, 1527595200);
        $t = $this->conf->parse_time("29 May 2018 12am AoE");
        xassert_eqq($t, 1527595200);
        $t = $this->conf->parse_time("May 29 AoE", 1527606000);
        xassert_eqq($t, 1527681599);
        $t = $this->conf->parse_time("29 May AoE", 1527606000);
        xassert_eqq($t, 1527681599);
    }

    function test_php_times() {
        $tz = date_default_timezone_get();
        $dt = new DateTimeImmutable("@1262304000");
        xassert_eqq($dt->format("Y-m-d H:i:s"), "2010-01-01 00:00:00");
        date_default_timezone_set("America/Los_Angeles");
        $dt = new DateTimeImmutable("@1262304000");
        xassert_eqq($dt->format("Y-m-d H:i:s"), "2010-01-01 00:00:00");
        date_default_timezone_set("Asia/Kolkata");
        $dt = new DateTimeImmutable("@1262304000");
        xassert_eqq($dt->format("Y-m-d H:i:s"), "2010-01-01 00:00:00");
        date_default_timezone_set($tz);
    }

    function test_tagger_checks() {
        $tagger = new Tagger($this->conf->root_user());
        xassert_eqq($tagger->check_syntax("none", 0), false);
        xassert_eqq($tagger->check_syntax("any", 0), false);
        xassert_eqq($tagger->check_syntax("undefined", 0), false);
        xassert_eqq($tagger->check_syntax("none", Tagger::ALLOWRESERVED), "none");
        xassert_eqq($tagger->check_syntax("any", Tagger::ALLOWRESERVED), "any");
        xassert_eqq($tagger->check_syntax("undefined", Tagger::ALLOWRESERVED), "undefined");
        xassert_eqq($tagger->check_syntax("~none", 0), false);
        xassert_eqq($tagger->check_syntax("~any", 0), false);
        xassert_eqq($tagger->check_syntax("~undefined", 0), false);
        xassert_eqq($tagger->check_syntax("~~none", 0), false);
        xassert_eqq($tagger->check_syntax("~~any", 0), false);
        xassert_eqq($tagger->check_syntax("~~undefined", 0), false);
        xassert_eqq($tagger->check_syntax("hello", 0), "hello");
        xassert_eqq($tagger->check_syntax("hello#0", 0), "hello#0");
        xassert_eqq($tagger->check_syntax("~hello", 0), "~hello");
        xassert_eqq($tagger->check_syntax("~hello#0", 0), "~hello#0");
        xassert_eqq($tagger->check_syntax("~~hello", 0), "~~hello");
        xassert_eqq($tagger->check_syntax("~~hello#0", 0), "~~hello#0");
        xassert_eqq($tagger->check_syntax("hello", Tagger::NOVALUE), "hello");
        xassert_eqq($tagger->check_syntax("hello#0", Tagger::NOVALUE), false);
        xassert_eqq($tagger->check_syntax("~hello", Tagger::NOVALUE), "~hello");
        xassert_eqq($tagger->check_syntax("~hello#0", Tagger::NOVALUE), false);
        xassert_eqq($tagger->check_syntax("~~hello", Tagger::NOVALUE), "~~hello");
        xassert_eqq($tagger->check_syntax("~~hello#0", Tagger::NOVALUE), false);
        xassert_eqq($tagger->check_syntax("hello", Tagger::NOPRIVATE), "hello");
        xassert_eqq($tagger->check_syntax("hello#0", Tagger::NOPRIVATE), "hello#0");
        xassert_eqq($tagger->check_syntax("~hello", Tagger::NOPRIVATE), false);
        xassert_eqq($tagger->check_syntax("~hello#0", Tagger::NOPRIVATE), false);
        xassert_eqq($tagger->check_syntax("~~hello", Tagger::NOPRIVATE), "~~hello");
        xassert_eqq($tagger->check_syntax("~~hello#0", Tagger::NOPRIVATE), "~~hello#0");
        xassert_eqq($tagger->check_syntax("hello", Tagger::NOCHAIR), "hello");
        xassert_eqq($tagger->check_syntax("hello#0", Tagger::NOCHAIR), "hello#0");
        xassert_eqq($tagger->check_syntax("~hello", Tagger::NOCHAIR), "~hello");
        xassert_eqq($tagger->check_syntax("~hello#0", Tagger::NOCHAIR), "~hello#0");
        xassert_eqq($tagger->check_syntax("~~hello", Tagger::NOCHAIR), false);
        xassert_eqq($tagger->check_syntax("~~hello#0", Tagger::NOCHAIR), false);
    }

    function test_ordinal() {
        xassert_eqq(ordinal(0), "0th");
        xassert_eqq(ordinal(1), "1st");
        xassert_eqq(ordinal(2), "2nd");
        xassert_eqq(ordinal(3), "3rd");
        xassert_eqq(ordinal(4), "4th");
        xassert_eqq(ordinal(10), "10th");
        xassert_eqq(ordinal(11), "11th");
        xassert_eqq(ordinal(20), "20th");
        xassert_eqq(ordinal(21), "21st");
        xassert_eqq(ordinal(100), "100th");
        xassert_eqq(ordinal(101), "101st");
        xassert_eqq(ordinal(-1), "-1st");
    }

    function test_review_ordinals() {
        foreach ([1 => "A", 26 => "Z", 27 => "AA", 28 => "AB", 51 => "AY", 52 => "AZ",
                  53 => "BA", 54 => "BB", 702 => "ZZ", 703 => "AAA", 704 => "AAB",
                  1378 => "AZZ", 1379 => "BAA"] as $n => $t) {
            xassert_eqq(unparse_latin_ordinal($n), $t);
            xassert_eqq(parse_latin_ordinal($t), $n);
        }
    }

    function test_plural() {
        xassert_eqq(plural_word(1, "that"), "that");
        xassert_eqq(plural_word(1, "that butt"), "that butt");
        xassert_eqq(plural_word(2, "that"), "those");
        xassert_eqq(plural_word(2, "that butt"), "those butts");
        xassert_eqq(plural_word(2, "this"), "these");
        xassert_eqq(plural_word(2, "this butt"), "these butts");
        xassert_eqq(plural_word(2, "day"), "days");
        xassert_eqq(plural_word(2, "was"), "were");
        xassert_eqq(plural_word(2, "does"), "do");
        xassert_eqq(plural_word(2, "do"), "does");
        xassert_eqq(plural_word(2, "ply"), "plies");
        xassert_eqq(plural_word(2, "worth"), "worths");
        xassert_eqq(plural_word(2, "hutch"), "hutches");
        xassert_eqq(plural_word(2, "ass"), "asses");
        xassert_eqq(plural_word(1, "ass", ""), "ass");
        xassert_eqq(plural_word(2, "ass", ""), "asses");
        xassert_eqq(plural_word(1, "ass", "fun"), "ass");
        xassert_eqq(plural_word(2, "ass", "fun"), "fun");
    }

    function test_parse_duration() {
        xassert_eqq(SettingParser::parse_duration("2y"), 86400 * 365 * 2.0);
        xassert_eqq(SettingParser::parse_duration("15m"), 60 * 15.0);
        xassert_eqq(SettingParser::parse_duration("1h15m"), 60 * 75.0);
        xassert_eqq(SettingParser::parse_duration("1h15mo"), null);
        xassert_eqq(SettingParser::parse_duration("15"), 15.0);
        xassert_eqq(SettingParser::parse_duration("never"), -1.0);
        xassert_eqq(SettingParser::parse_duration("none"), 0.0);
        xassert_eqq(SettingParser::parse_duration(""), null);
        xassert_eqq(SettingParser::parse_duration("1y6mo"), 86400 * (365 + 180.0));
        xassert_eqq(SettingParser::parse_duration("1:30"), 90.0);
        xassert_eqq(SettingParser::parse_duration("P1Y6M"), 86400 * (365 + 180.0));
        xassert_eqq(SettingParser::parse_duration("PT1H15M"), 60 * 75.0);
    }

    function test_parse_duration_yms() {
        xassert_eqq(SettingParser::parse_duration_yms("2y"), [2, 0, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms("1 year 6 months"), [1, 6, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms("1.5y"), [1, 6, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms("1.5mo"), [0, 1, 15 * 86400.0]);
        xassert_eqq(SettingParser::parse_duration_yms("2w3d"), [0, 0, 17 * 86400.0]);
        xassert_eqq(SettingParser::parse_duration_yms(" 1h 15m "), [0, 0, 4500.0]);
        xassert_eqq(SettingParser::parse_duration_yms("1:30"), [0, 0, 90.0]);
        xassert_eqq(SettingParser::parse_duration_yms("15"), [0, 0, 15.0]);
        xassert_eqq(SettingParser::parse_duration_yms("never"), [null, null, -1.0]);
        xassert_eqq(SettingParser::parse_duration_yms("none"), [null, null, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms(""), [null, null, null]);
        xassert_eqq(SettingParser::parse_duration_yms("15m1h"), [null, null, null]);
        xassert_eqq(SettingParser::parse_duration_yms("2 dayz"), [null, null, null]);

        // ISO 8601 durations: `M` is months before the `T` designator and
        // minutes after it
        xassert_eqq(SettingParser::parse_duration_yms("P1Y"), [1, 0, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P2M"), [0, 2, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms("PT2M"), [0, 0, 120.0]);
        xassert_eqq(SettingParser::parse_duration_yms("2M"), [0, 0, 120.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P3W"), [0, 0, 21 * 86400.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P4D"), [0, 0, 4 * 86400.0]);
        xassert_eqq(SettingParser::parse_duration_yms("PT5H"), [0, 0, 5 * 3600.0]);
        xassert_eqq(SettingParser::parse_duration_yms("PT7S"), [0, 0, 7.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P1Y2M3DT4H5M6S"), [1, 2, 3 * 86400 + 4 * 3600 + 5 * 60 + 6.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P1DT12H"), [0, 0, 36 * 3600.0]);
        xassert_eqq(SettingParser::parse_duration_yms("PT1H30M"), [0, 0, 5400.0]);
        xassert_eqq(SettingParser::parse_duration_yms("PT0.5H"), [0, 0, 1800.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P1.5Y"), [1, 6, 0.0]);
        xassert_eqq(SettingParser::parse_duration_yms("P"), [null, null, null]);
        xassert_eqq(SettingParser::parse_duration_yms("PT"), [null, null, null]);
        xassert_eqq(SettingParser::parse_duration_yms("PT1H2D"), [null, null, null]);
        xassert_eqq(SettingParser::parse_duration_yms("P1DT2D"), [null, null, null]);
        xassert_eqq(SettingParser::parse_duration_yms("P1D T2H"), [0, 0, 93600.0]);
    }

    function test_parse_relative_time() {
        $t = (new DateTimeImmutable("2024-02-28T00:00:00+00:00"))->getTimestamp();
        xassert_eqq($t, 1709078400);
        $t1 = (new DateTimeImmutable("2023-02-28T00:00:00+00:00"))->getTimestamp();
        $t2 = (new DateTimeImmutable("2020-02-28T00:00:00+00:00"))->getTimestamp();
        xassert_neqq($t2, $t - ($t - $t1) * 4);
        xassert_eq($this->conf->parse_time("1 hour ago", $t), $t - 3600);
        xassert_eq($this->conf->parse_time("1 week ago", $t), $t - 86400 * 7);
        xassert_eq($this->conf->parse_time("1 year ago", $t), $t1);
        xassert_eq($this->conf->parse_time("4y ago", $t), $t2);
    }

    function test_time_search_deadlines() {
        $conf = $this->conf;
        $old_sub = $conf->setting("sub_sub");
        $old_resub = $conf->setting("sub_resub");
        $old_grace = $conf->setting("sub_grace");
        $conf->save_setting("sub_sub", Conf::$now - 1000);
        $conf->save_setting("sub_resub", Conf::$now - 100);
        $conf->save_refresh_setting("sub_grace", 50);

        $prow = $conf->checked_paper_by_id(1);
        xassert($prow->timeSubmitted > 0);
        $sr = $prow->submission_round();
        xassert_eqq($sr->resubmit, Conf::$now - 100);

        $test = function ($q) use (&$prow) {
            $srch = new PaperSearch($this->u_root, $q);
            xassert_eqq($srch->message_list(), []);
            return $srch->full_term()->test($prow, null);
        };
        $closing = function ($q) use (&$prow) {
            $srch = new PaperSearch($this->u_root, $q);
            return Time_SearchTerm::closing_time($srch->full_term(), $prow);
        };
        $has_time = function ($q) {
            $srch = new PaperSearch($this->u_root, $q);
            return Time_SearchTerm::has_time_term($srch->full_term());
        };

        // resubmit deadline passed, even counting grace
        xassert_eqq($test("before:resubmit"), false);
        xassert_eqq($test("after:resubmit"), true);
        xassert_eqq($test("before:resubmit+1m"), true);
        xassert_eqq($test("before:resubmit+49s"), false);
        xassert_eqq($test("before:resubmit+51s"), true);
        xassert_eqq($test("before:resubmit-1h"), false);
        xassert_eqq($test("before:submit+15m"), false);
        xassert_eqq($test("before:submit+1h"), true);
        xassert_eqq($test("after:submit before:resubmit+1d"), true);
        xassert_eqq($test("before:2000"), false);
        xassert_eqq($test("after:2000"), true);

        // a draft’s resubmission window ends at its submission deadline
        $draft = PaperInfo::make_placeholder($conf, -1);
        xassert_le($draft->timeSubmitted, 0);
        $srch = new PaperSearch($this->u_root, "before:resubmit+1w");
        xassert_eqq($srch->full_term()->test($draft, null), false);
        xassert_eqq(Time_SearchTerm::closing_time($srch->full_term(), $draft), Conf::$now - 1000);
        $srch = new PaperSearch($this->u_root, "before:resubmit-20m");
        xassert_eqq(Time_SearchTerm::closing_time($srch->full_term(), $draft), Conf::$now - 1300);
        $srch = new PaperSearch($this->u_root, "before:submit+1h");
        xassert_eqq($srch->full_term()->test($draft, null), true);

        // display times exclude grace
        xassert_eqq($closing("before:resubmit"), Conf::$now - 100);
        xassert_eqq($closing("before:resubmit+1w"), Conf::$now - 100 + 86400 * 7);
        xassert_eqq($closing("before:submit+1h before:resubmit+1h"), Conf::$now - 1000 + 3600);
        xassert_eqq($closing("before:submit+1h OR before:resubmit+1h"), Conf::$now - 100 + 3600);
        xassert_eqq($closing("before:submit+1h OR #foo"), null);
        xassert_eqq($closing("after:submit"), null);
        xassert_eqq($closing("before:final"), null);

        // time-term structure
        xassert_eqq($has_time("before:resubmit"), true);
        xassert_eqq($has_time("after:submit"), true);
        xassert_eqq($has_time("before:2030 OR #extension"), true);
        xassert_eqq($has_time("NOT after:2030"), true);
        xassert_eqq($has_time("#foo OR (#bar #baz)"), false);

        // bad durations
        $srch = new PaperSearch($this->u_root, "before:resubmit+3x");
        xassert_neqq($srch->message_list(), []);
        xassert($srch->full_term() instanceof False_SearchTerm);

        // unset deadline: `before` is always true, `after` never
        $conf->save_setting("sub_sub", null);
        $conf->save_refresh_setting("sub_resub", null);
        $prow = $conf->checked_paper_by_id(1);
        xassert_eqq($test("before:resubmit"), true);
        xassert_eqq($test("after:resubmit"), false);
        xassert_eqq($closing("before:resubmit"), null);

        $conf->save_setting("sub_sub", $old_sub);
        $conf->save_setting("sub_resub", $old_resub);
        $conf->save_refresh_setting("sub_grace", $old_grace);
    }

    function test_parse_preference() {
        xassert_eqq(Preference_AssignmentParser::parsef("--2"), [-2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("--3 "), [-3.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("\"--2\""), [-2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("\"-2-\""), null);
        xassert_eqq(Preference_AssignmentParser::parsef("`-2-`"), null);
        xassert_eqq(Preference_AssignmentParser::parsef(" - 2"), [-2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef(" – 2"), [-2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef(" — 2"), [-2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef(" — 2--"), null);
        xassert_eqq(Preference_AssignmentParser::parsef("+0.2"), [0.2, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("-2x"), [-2.0, 1]);
        xassert_eqq(Preference_AssignmentParser::parsef("-2     Y"), [-2.0, 0]);
        xassert_eqq(Preference_AssignmentParser::parsef("- 3z   "), [-3.0, -1]);
        xassert_eqq(Preference_AssignmentParser::parsef("- - - -Y"), null);
        xassert_eqq(Preference_AssignmentParser::parsef("- - - -"), [-4.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("++"), [2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("+ 2"), [2.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("+ 2+"), null);
        xassert_eqq(Preference_AssignmentParser::parsef("xsaonaif"), null);
        xassert_eqq(Preference_AssignmentParser::parsef("NONE"), [0.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("n/a"), [0.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("x"), [0.0, 1]);
        xassert_eqq(Preference_AssignmentParser::parsef("c"), [-100.0, null]);
        xassert_eqq(Preference_AssignmentParser::parsef("CONFLICT"), [-100.0, null]);
    }

    function test_span_balanced_parens() {
        xassert_eqq(SearchParser::span_balanced_parens("abc def"), 3);
        xassert_eqq(SearchParser::span_balanced_parens("abc() def"), 5);
        xassert_eqq(SearchParser::span_balanced_parens("abc()def ghi"), 8);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def g)hi"), 12);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def g)hi jk"), 12);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def g)h)i jk"), 11);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def [g)h)i jk"), 12);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def sajf"), 12);
        xassert_eqq(SearchParser::span_balanced_parens("() def"), 2);
        xassert_eqq(SearchParser::span_balanced_parens("()a def"), 3);

        $m = SearchParser::split_balanced_parens(" a(b) )c");
        xassert_array_eqq($m, ["a(b)", ")c"]);

        $sp = new SearchParser("a(b(c(d(e) ) ) ) ", 1);
        $x = $sp->shift_balanced_parens();
        xassert_eqq($x, "(b(c(d(e) ) ) )");

        $sp = new SearchParser("a(b(c(d(e", 1, 5);
        $x = $sp->shift_balanced_parens();
        xassert_eqq($x, "(b(c");

        $sp = new SearchParser("HIGHLIGHT:foobar");
        $pe = $sp->parse_expression();
        xassert_neqq($pe->op, null);
        xassert_eqq($pe->op->type, "highlight");
        xassert_eqq($pe->op->subtype, "foobar");

        $sp = new SearchParser("HIGHLIGHT:foobar", 0, 11);
        $pe = $sp->parse_expression();
        xassert_neqq($pe->op, null);
        xassert_eqq($pe->op->type, "highlight");
        xassert_eqq($pe->op->subtype, "f");
    }

    function test_span_balanced_parens_nbsp() {
        xassert_eqq(SearchParser::span_balanced_parens("abc def"), 3);
        xassert_eqq(SearchParser::span_balanced_parens("abc() def"), 5);
        xassert_eqq(SearchParser::span_balanced_parens("abc()def ghi"), 8);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def g)hi"), 13);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def g)hi jk"), 13);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def g)h)i jk"), 12);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def [g)h)i jk"), 13);
        xassert_eqq(SearchParser::span_balanced_parens("abc(def sajf"), 13);
        xassert_eqq(SearchParser::span_balanced_parens("() def"), 2);
        xassert_eqq(SearchParser::span_balanced_parens("()a def"), 3);

        $m = SearchParser::split_balanced_parens(" a(b) )c");
        xassert_array_eqq($m, ["a(b)", ")c"]);

        $sp = new SearchParser("a(b(c(d(e) ) ) ) ", 1);
        $x = $sp->shift_balanced_parens();
        xassert_eqq($x, "(b(c(d(e) ) ) )");
    }

    function test_span_balanced_parens_quotes() {
        // a backslash escapes the next byte inside a quote, so an escaped `\"`
        // must not be read as the closing quote
        xassert_eqq(SearchParser::span_balanced_parens('"a\"b" c'), 6);
        xassert_eqq(SearchParser::span_balanced_parens('"a\"b c'), 7);
        // escaped backslash, then the quote really does close
        xassert_eqq(SearchParser::span_balanced_parens('"a\\\\" b'), 5);
        // brackets inside a quote are literal, not stack operations
        xassert_eqq(SearchParser::span_balanced_parens('a("x)y")b c'), 9);
        // a curly quote is translated to `"` and closes the quote
        xassert_eqq(SearchParser::span_balanced_parens("\"a\u{201C}b\" c"), 9);
        // a backslash outside a quote is an ordinary character
        xassert_eqq(SearchParser::span_balanced_parens('a(b\)c) d'), 6);

        xassert_array_eqq(SearchParser::split_balanced_parens('"a\"b" cd'), ['"a\"b"', "cd"]);
        xassert_array_eqq(SearchParser::split_balanced_parens('a(b\)c) d'), ['a(b\)c', ")", "d"]);
    }

    function test_safe_parenthesize() {
        xassert_eqq(SearchParser::safe_parenthesize(""), "(*)");
        xassert_eqq(SearchParser::safe_parenthesize("("), "()");
        xassert_eqq(SearchParser::safe_parenthesize("(hi"), "(hi)");
        xassert_eqq(SearchParser::safe_parenthesize("fart[barf"), "(fart[barf])");
        xassert_eqq(SearchParser::safe_parenthesize("“\\"), "(“\\\\\")");
        xassert_eqq(SearchParser::safe_parenthesize(") fooled you ("), "( fooled you ())");
        xassert_eqq(SearchParser::safe_parenthesize("(a)"), "(a)");
        xassert_eqq(SearchParser::safe_parenthesize("(a (b))"), "(a (b))");
        xassert_eqq(SearchParser::safe_parenthesize(")(a)"), "(a)");
        xassert_eqq(SearchParser::safe_parenthesize("(a)(b)"), "((a)(b))");
        xassert_eqq(SearchParser::safe_parenthesize("(a) b)"), "((a) b)");
        xassert_eqq(SearchParser::safe_parenthesize("[(a)]"), "([(a)])");
        xassert_eqq(SearchParser::safe_parenthesize("[a] (b)"), "([a] (b))");
        xassert_eqq(SearchParser::safe_parenthesize("(a))b)"), "((a)b)");
        xassert_eqq(SearchParser::safe_parenthesize("ab)cd)ef)"), "(abcdef)");
        xassert_eqq(SearchParser::safe_parenthesize("x(y]z)"), "(x(y)z)");
        xassert_eqq(SearchParser::safe_parenthesize("x)\"y\\"), "(x\"y\\\\\")");
    }

    function test_unpack_comparison() {
        xassert_eqq(CountMatcher::unpack_comparison("x:2"), ["x", 2, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x:2."), ["x", 2, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x:=2"), ["x", 2, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x: = 2"), ["x", 2, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x:== 2"), ["x", 2, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x:!= 2"), ["x", 5, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x ≠ 2"), ["x", 5, 2.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x:≥ 200"), ["x", 6, 200.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x≥ 200"), ["x", 6, 200.0]);
        xassert_eqq(CountMatcher::unpack_comparison("x 200"), null);
    }

    #[RequirePhp("8.5")]
    function test_comparison_long_number() {
        // a long almost-number is rejected in linear time
        $w = str_repeat("1", 100000) . "a";
        $t0 = microtime(true);
        xassert_eqq(CountMatcher::parse_comparison($w), null);
        xassert_eqq(CountMatcher::unpack_comparison("x:{$w}"), null);
        xassert_eqq(CountMatcher::compare_using(1, "<{$w}"), false);
        xassert_lt(microtime(true) - $t0, 0.5);

        // so is a comparison with long runs of spaces
        $sp = str_repeat(" ", 50000);
        $t0 = microtime(true);
        xassert_eqq(CountMatcher::unpack_comparison("x:{$sp}a"), null);
        xassert_eqq(CountMatcher::unpack_comparison("x:{$sp}1{$sp}a"), null);
        xassert_eqq(CountMatcher::unpack_comparison("x:{$sp}1{$sp}"), ["x", 2, 1.0]);
        xassert_lt(microtime(true) - $t0, 0.5);
    }

    function test_parse_dimen() {
        xassert_eq(FormatSpec::parse_dimen("1in"), 72);
        xassert_eq(FormatSpec::parse_dimen("8.5in x 11in"), [612, 792]);
        xassert_eq(FormatSpec::parse_dimen("8.5 × 11 in"), [612, 792]);
        xassert_eq(FormatSpec::parse_dimen("Letter"), [612, 792]);
        xassert_eqq(FormatSpec::parse_dimen("5"), false);
        xassert_eqq(FormatSpec::parse_dimen("5in y 6in"), false);
        // newlines are whitespace
        xassert_eq(FormatSpec::parse_dimen("8.5in\nx\n11in"), [612, 792]);
        // a long number is rejected without backtracking
        xassert_eqq(FormatSpec::parse_dimen(str_repeat("1", 100000) . "a\nb"), false);
        xassert_eqq(preg_last_error(), PREG_NO_ERROR);
    }

    function test_flip_relation() {
        xassert_eqq(CountMatcher::flip_relation(CountMatcher::RELEQ), CountMatcher::RELEQ);
        xassert_eqq(CountMatcher::flip_relation(CountMatcher::RELNE), CountMatcher::RELNE);
        xassert_eqq(CountMatcher::flip_relation(CountMatcher::RELGT), CountMatcher::RELLT);
        xassert_eqq(CountMatcher::flip_relation(CountMatcher::RELLT), CountMatcher::RELGT);
        xassert_eqq(CountMatcher::flip_relation(CountMatcher::RELGE), CountMatcher::RELLE);
        xassert_eqq(CountMatcher::flip_relation(CountMatcher::RELLE), CountMatcher::RELGE);
        xassert_eqq(CountMatcher::flip_unparsed_relation("="), "=");
        xassert_eqq(CountMatcher::flip_unparsed_relation("=="), "==");
        xassert_eqq(CountMatcher::flip_unparsed_relation("≤"), ">=");
    }

    function test_simplify_whitespace() {
        xassert_eqq(simplify_whitespace("abc def GEH îjk"), "abc def GEH îjk");
        xassert_eqq(simplify_whitespace("\x7Fabc\x7Fdef       GEH îjk"), "abc def GEH îjk");
        xassert_eqq(simplify_whitespace("A.\n\n\x1DEEE MM\n\n\n\n"), "A. EEE MM");
    }

    function test_utf8_prefix() {
        xassert_eqq(UnicodeHelper::utf8_prefix("aaaaaaaa", 7), "aaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_prefix("aaaaaaaa", 8), "aaaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_prefix("aaaaaaaa", 9), "aaaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_prefix("áááááááá", 7), "ááááááá");
        xassert_eqq(UnicodeHelper::utf8_prefix("áááááááá", 8), "áááááááá");
        xassert_eqq(UnicodeHelper::utf8_prefix("áááááááá", 9), "áááááááá");
        xassert_eqq(UnicodeHelper::utf8_prefix("a̓a̓a̓a̓a̓a̓a̓a̓", 7), "a̓a̓a̓a̓a̓a̓a̓");
        xassert_eqq(UnicodeHelper::utf8_prefix("a̓a̓a̓a̓a̓a̓a̓a̓", 8), "a̓a̓a̓a̓a̓a̓a̓a̓");
        xassert_eqq(UnicodeHelper::utf8_prefix("a̓a̓a̓a̓a̓a̓a̓a̓", 9), "a̓a̓a̓a̓a̓a̓a̓a̓");
        // leading combining marks form a cluster of their own
        xassert_eqq(UnicodeHelper::utf8_prefix("\u{0301}abc", 2), "\u{0301}a");

        xassert_eqq(UnicodeHelper::utf8_word_prefix("a aaaaaaabbb", 7), "a");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("aaaaaaaa bbb", 7), "aaaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("aaaaaaaa bbb", 8), "aaaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("aaaaaaaa bbb", 9), "aaaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("aaaaaaaa bbb", 10), "aaaaaaaa");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("\xCC\x90_\xCC\x8E", 1), "\xCC\x90_\xCC\x8E");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("\xCC\x90_ \xCC\x8E", 1), "\xCC\x90_");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("ab ç", 4), "ab ç");
        xassert_eqq(UnicodeHelper::utf8_word_prefix("ab çd", 4), "ab");
        xassert_eqq(UnicodeHelper::utf8_word_abbreviate("Uber cote", 9), "Uber cote");
        xassert_eqq(UnicodeHelper::utf8_word_abbreviate("Über côté", 9), "Über côté");
        xassert_eqq(UnicodeHelper::utf8_word_abbreviate("Über côté x", 9), "Über côté...");
        xassert_eqq(UnicodeHelper::utf8_word_abbreviate("Über côtés", 9), "Über...");
        xassert_eqq(prefix_word_wrap("", "hello world", 0, 11), "hello world\n");
        xassert_eqq(prefix_word_wrap("", "héllo wörld", 0, 11), "héllo wörld\n");
        xassert_eqq(prefix_word_wrap("", "héllo wörld again", 0, 11), "héllo wörld\nagain\n");
    }

    function test_utf8_word_prefix_long() {
        // utf8_word_prefix must accept large `$len` and stay roughly
        // linear on long clusters and long words

        // large `$len`
        $w = str_repeat("mot ", 17000);
        xassert(UnicodeHelper::utf8_word_prefix($w, 300) === substr($w, 0, 299));
        xassert(UnicodeHelper::utf8_word_prefix($w, 10000) === substr($w, 0, 9999));
        xassert(UnicodeHelper::utf8_word_prefix($w, 65535) === substr($w, 0, 65535));
        xassert(prefix_word_wrap("", substr($w, 0, 19999), 0, 10000)
                === substr($w, 0, 9999) . "\n" . substr($w, 0, 9999) . "\n");

        // ordinary text
        $tw = INF;
        for ($i = 0; $i !== 3; ++$i) {
            $t0 = microtime(true);
            $a = str_repeat("mot ", 16000);
            xassert_eqq(UnicodeHelper::utf8_word_abbreviate($a, 300), substr($a, 0, 299) . "...");
            xassert_eqq(UnicodeHelper::utf8_word_abbreviate("{$a}x", 300), substr($a, 0, 299) . "...");
            xassert_eqq(UnicodeHelper::utf8_word_abbreviate("x {$a} y", 1), "x...");
            xassert(UnicodeHelper::utf8_line_break_parts("{$a}x y", 70) === [substr($a, 0, 67), substr($a, 68) . "x y"]);
            $a = str_repeat("\xE1\xB8\x81 bcd, ", 16000);
            xassert_eqq(UnicodeHelper::utf8_word_abbreviate($a, 300), substr($a, 0, 386) . "...");
            xassert_eqq(UnicodeHelper::utf8_word_abbreviate("x {$a} y", 1), "x...");
            xassert(UnicodeHelper::utf8_line_break_parts($a, 70) === [substr($a, 0, 89), substr($a, 90)]);
            $tw = min($tw, microtime(true) - $t0);
        }

        // unusual text of the same size -- a long word, long runs of
        // combining marks, regional indicators, emoji ZWJ sequences --
        // takes not much longer
        $t0 = microtime(true);
        $a = "a" . str_repeat("bcde", 32000);
        xassert(UnicodeHelper::utf8_word_abbreviate($a, 300) === $a);
        xassert(UnicodeHelper::utf8_word_abbreviate("{$a} x", 300) === "{$a}...");
        $a = str_repeat("\xCC\x80", 32000);
        xassert(UnicodeHelper::utf8_word_abbreviate($a, 300) === $a);
        xassert(UnicodeHelper::utf8_word_abbreviate("{$a}x", 300) === "{$a}x");
        xassert(UnicodeHelper::utf8_word_abbreviate("a{$a}", 300) === "a{$a}");
        xassert_eqq(UnicodeHelper::utf8_word_abbreviate("x {$a} y", 1), "x...");
        xassert(UnicodeHelper::utf8_line_break_parts("{$a}x y", 70) === ["{$a}x y", ""]);
        $b = str_repeat("y", 100);
        xassert(UnicodeHelper::utf8_line_break_parts("{$a}x {$b}", 70) === ["{$a}x", $b]);
        $a = "a" . str_repeat("\xF0\x9F\x87\xA6", 32000);
        xassert(UnicodeHelper::utf8_word_abbreviate($a, 300) === $a);
        xassert(UnicodeHelper::utf8_word_abbreviate("{$a} x", 300) === "{$a}...");
        $a = "a" . str_repeat("\xF0\x9F\x91\xA9\xE2\x80\x8D", 16000);
        xassert(UnicodeHelper::utf8_word_abbreviate($a, 300) === $a);
        xassert_eqq(UnicodeHelper::utf8_word_abbreviate("x {$a} y", 1), "x...");
        xassert_lt(microtime(true) - $t0, max(2.0, 50 * $tw));
    }

    /** Check `Ht::make_mark_substring($s, $pos1, $pos2)`. The mark must
     * cover the same text; the context must be source text that, on each
     * side, either reaches a line boundary or holds at least `$minctx` glyphs
     * before an ellipsis; and the context must total at most `$maxctx` glyphs.
     * @param string $s
     * @param int $pos1
     * @param int $pos2
     * @param int $minctx
     * @param int $maxctx
     * @return array{string,int,int} */
    private function check_mark_substring($s, $pos1, $pos2, $minctx = 12, $maxctx = 80) {
        $r = Ht::make_mark_substring($s, $pos1, $pos2);
        [$t, $q1, $q2] = $r;
        xassert(is_valid_utf8($t));
        xassert(0 <= $q1 && $q1 <= $q2 && $q2 <= strlen($t));
        $unnl = function ($x) {
            return str_replace("⏎", "\n", $x);
        };
        xassert_eqq($unnl(substr($t, $q1, $q2 - $q1)), substr($s, $pos1, $pos2 - $pos1));

        $pre = $unnl(substr($t, 0, $q1));
        $predots = str_starts_with($pre, "…");
        if ($predots) {
            $pre = substr($pre, 3);
        }
        xassert_le(strlen($pre), $pos1);
        xassert_eqq(substr($s, $pos1 - strlen($pre), strlen($pre)), $pre);
        $prestart = $pos1 - strlen($pre);
        if ($predots) {
            xassert_ge(UnicodeHelper::utf8_glyphlen($pre), $minctx);
        } else {
            xassert($prestart === 0 || $s[$prestart - 1] === "\n");
        }

        $post = $unnl(substr($t, $q2));
        $postdots = str_ends_with($post, "…");
        if ($postdots) {
            $post = substr($post, 0, -3);
        }
        xassert_eqq(substr($s, $pos2, strlen($post)), $post);
        $postend = $pos2 + strlen($post);
        if ($postdots) {
            xassert_ge(UnicodeHelper::utf8_glyphlen($post), $minctx);
        } else {
            xassert($postend === strlen($s) || $s[$postend] === "\n");
        }

        xassert_le(UnicodeHelper::utf8_glyphlen($pre) + UnicodeHelper::utf8_glyphlen($post), $maxctx);
        return $r;
    }

    function test_make_mark_substring() {
        xassert_eqq(Ht::make_mark_substring("hello world", 6, 11), ["hello world", 6, 11]);
        xassert_eqq(Ht::make_mark_substring("hello", -1, 0), ["hello", -1, 0]);
        xassert_eqq(Ht::make_mark_substring("hello", 3, 1), ["hello", 3, 3]);

        // long lines are trimmed around the mark, at either end or both
        $a = str_repeat("abcdefghij", 10);
        foreach ([[80, 83], [5, 8], [45, 55], [30, 90], [0, 0], [100, 100]] as $pp) {
            [$t] = $this->check_mark_substring($a, $pp[0], $pp[1]);
            xassert(str_contains($t, "…"));
        }
        $b = $a . $a;
        foreach ([[100, 104], [30, 60], [20, 170]] as $pp) {
            [$t] = $this->check_mark_substring($b, $pp[0], $pp[1]);
            xassert(str_contains($t, "…"));
        }

        // a distant newline, or any newline near a long mark, limits the
        // context to one line
        [$t] = $this->check_mark_substring("first line\n{$a}\nlast", 40, 44);
        xassert(!str_contains($t, "⏎") && !str_contains($t, "first") && !str_contains($t, "last"));
        [$t] = $this->check_mark_substring("first line\n{$a}\nlast", 11, 40);
        xassert(!str_contains($t, "⏎") && !str_contains($t, "first"));
        [$t] = $this->check_mark_substring("first line\n{$a}\nlast", 80, 108);
        xassert(!str_contains($t, "⏎") && !str_contains($t, "last"));

        // a newline near a short mark is shown as ⏎
        xassert_eqq(Ht::make_mark_substring("ab\ncd ef", 3, 5), ["ab⏎cd ef", 5, 7]);
        [$t] = $this->check_mark_substring("{$a}\nzz", 97, 100);
        xassert(str_ends_with($t, "⏎zz"));
        [$t] = $this->check_mark_substring("zz\n{$a}", 3, 6);
        xassert(str_starts_with($t, "zz⏎"));

        // glyphs, not bytes, are counted
        $e = str_repeat("é", 60);
        [$t] = $this->check_mark_substring("{$e}XYZ{$e}", 120, 123);
        xassert(str_starts_with($t, "…") && str_ends_with($t, "…"));
        // PCRE2 before 10.44 joins adjacent emoji into one `\X` cluster,
        // even without a zero-width joiner (PCRE2 GitHub issue #410)
        if (version_compare(strtok(PCRE_VERSION, " "), "10.44", ">=")) {
            $z = str_repeat("👩‍👩‍👧", 100);
            [$t] = $this->check_mark_substring("{$z}KEY{$z}", strlen($z), strlen($z) + 3);
            xassert(str_starts_with($t, "…") && str_ends_with($t, "…"));
        }
        $c = str_repeat("e\u{0301}", 60);
        $this->check_mark_substring("{$c}\r\n{$c}KEY{$c}", 2 * strlen($c) + 2, 2 * strlen($c) + 5);
    }

    function test_make_mark_substring_long_clusters() {
        // widening the context around a mark stays roughly linear on long
        // runs of combining marks, which are single glyphs
        $tw = INF;
        for ($i = 0; $i !== 3; ++$i) {
            $t0 = microtime(true);
            $a = str_repeat("ab ", 21000);
            foreach (["{$a}key", "key{$a}", "{$a}key{$a}"] as $s) {
                $p1 = strpos($s, "key");
                $this->check_mark_substring($s, $p1, $p1 + 3);
            }
            $tw = min($tw, microtime(true) - $t0);
        }

        $m = str_repeat("\xCC\x81", 32000);
        $t0 = microtime(true);
        foreach (["a{$m}key", "key{$m}", "a{$m}key{$m}", "a{$m}key x{$m}", "key a{$m} z"] as $s) {
            $p1 = strpos($s, "key");
            // a long cluster near the mark is cut, not copied whole
            [$t] = $this->check_mark_substring($s, $p1, $p1 + 3, 0);
            xassert_lt(strlen($t), 8000);
        }
        xassert_lt(microtime(true) - $t0, max(2.0, 50 * $tw));
    }

    function test_make_mark_substring_long_line() {
        // work is bounded by a window around the mark, however long the
        // context line
        $t0 = microtime(true);
        for ($i = 0; $i !== 2000; ++$i) {
            Ht::make_mark_substring("aaa KEY bbb", 4, 7);
        }
        $tw = microtime(true) - $t0;

        $pad = str_repeat("w", 1 << 20);
        $t0 = microtime(true);
        foreach (["{$pad} KEY", "KEY {$pad}", "{$pad} KEY {$pad}", "{$pad}\nKEY {$pad}"] as $s) {
            $p = strpos($s, "KEY");
            for ($i = 0; $i !== 2000; ++$i) {
                Ht::make_mark_substring($s, $p, $p + 3);
            }
            $this->check_mark_substring($s, $p, $p + 3);
        }
        xassert_lt(microtime(true) - $t0, max(1.0, 200 * $tw));
    }

    function test_utf8_char_abbreviate() {
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("acaca", 5), "acaca");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("acacaa", 5), "ac...");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("açacaa", 5), "aç...");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("açacaa", 7, 3), "açacaa");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("aça123caa", 7, 3), "a...caa");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("aça123caa", 6, 3), "...caa");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("aça123caa", 5, 3), "...aa");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("aça123caa", 4, 3), "...a");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("aça123caa", 3, 3), "...");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("aça123caa", 2, 3), "..");
        // suffixes are whole grapheme clusters, on any line
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("ééééééééééééé", 8, 2), "ééé...éé");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("漢字漢字漢字漢字漢字", 8, 2), "漢字漢...漢字");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("line one\nline two and more", 12, 3), "line o...ore");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("👩‍👩‍👧x👩‍👩‍👧y👩‍👩‍👧z👩‍👩‍👧", 6, 2), "👩‍👩‍👧...z👩‍👩‍👧");
        xassert_eqq(UnicodeHelper::utf8_char_abbreviate("abcdefghe\u{0301}", 6, 1), "ab...e\u{0301}");
    }

    function test_utf8_line_break() {
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("a aaaaaaabbb", 7), ["a", "aaaaaaabbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 7), ["aaaaaaaa", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 8), ["aaaaaaaa", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 9), ["aaaaaaaa", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 10), ["aaaaaaaa", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("a\naaaaaa bbb", 10), ["a", "aaaaaa bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("a aaaaaaabbb", 7), ["a", "aaaaaaabbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 7, true), ["aaaaaaaa ", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 8, true), ["aaaaaaaa ", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa   bbb", 9, true), ["aaaaaaaa   ", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("aaaaaaaa bbb", 10, true), ["aaaaaaaa ", "bbb"]);
        xassert_eqq(UnicodeHelper::utf8_line_break_parts("a\naaaaaa bbb", 10), ["a", "aaaaaa bbb"]);
    }

    function test_utf8_hard_line_break() {
        // breaks at word boundaries just like utf8_line_break...
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("a aaaaaaabbb", 7), ["a", "aaaaaaabbb"]);
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("the quick brown", 9), ["the quick", "brown"]);
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("abc def", 4), ["abc", "def"]);
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("ab   cd", 4), ["ab", "cd"]);
        // ...but a word longer than the width is broken instead of overflowing
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("aaaaaaaa bbb", 7), ["aaaaaaa", "a bbb"]);
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("abcdefghijklmnop", 10), ["abcdefghij", "klmnop"]);
        // whole string fits; newline cuts; preserve_space keeps the break space
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("the quick", 9), ["the quick", ""]);
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("a\nbcd", 10), ["a", "bcd"]);
        xassert_eqq(UnicodeHelper::utf8_hard_line_break_parts("the quick brown", 9, true), ["the quick ", "brown"]);
    }

    function test_utf8_glyphlen() {
        xassert_eqq(UnicodeHelper::utf8_glyphlen("aaaaaaaa"), 8);
        xassert_eqq(UnicodeHelper::utf8_glyphlen("áááááááá"), 8);
        xassert_eqq(UnicodeHelper::utf8_glyphlen("a̓a̓a̓a̓a̓a̓a̓a̓"), 8);
    }

    function test_utf8_demojibake() {
        xassert_eqq(UnicodeHelper::demojibake("å"), "å");
        xassert_eqq(UnicodeHelper::demojibake("Â£"), "£");
        xassert_eqq(UnicodeHelper::demojibake("Â£"), "£");
        xassert_eqq(UnicodeHelper::demojibake("LÃ¡szlÃ³ MolnÃ¡r"), "László Molnár");
        xassert_eqq(UnicodeHelper::demojibake("László Molnár"), "László Molnár");
    }

    function test_utf8_invalid() {
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid(""), "");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("abc"), "abc");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("\x80bc"), "\x80bc");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xc3\xa5"), "abå");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xc3"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xa5"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xe4\xba\x9c"), "ab亜");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xe4\xba"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xe4"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xf0\x9d\x84\x9e"), "ab𝄞");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xf0\x9d\x84"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xf0\x9d"), "ab");
        xassert_eqq(UnicodeHelper::utf8_truncate_invalid("ab\xf0"), "ab");

        xassert_eqq(UnicodeHelper::utf8_replace_invalid(""), "");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("abc"), "abc");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("\x80bc"), "\xEF\xBF\xBDbc");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xc3\xa5"), "abå");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xc3"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xa5"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab"), "ab");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xe4\xba\x9c"), "ab亜");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xe4\xba"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xe4"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xf0\x9d\x84\x9e"), "ab𝄞");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xf0\x9d\x84"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xf0\x9d"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xf0"), "ab\xEF\xBF\xBD");
        xassert_eqq(UnicodeHelper::utf8_replace_invalid("ab\xf0å"), "ab\xEF\xBF\xBDå");
    }

    function test_utf8_invalid_offset() {
        xassert_eqq(UnicodeHelper::utf8_invalid_offset(""), false);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("abå亜𝄞"), false);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("\xff"), 0);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("abå\xff"), 4);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("ab\xc3"), 2);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("ab\xf0\x9d\x84"), 2);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("a\xc0\xafb"), 1); // overlong
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("a\xed\xa0\x80b"), 1); // surrogate
        xassert_eqq(UnicodeHelper::utf8_invalid_offset("a\xf4\x90\x80\x80b"), 1); // > U+10FFFF

        // characters spanning a scan chunk boundary
        $n = UnicodeHelper::INVALID_OFFSET_CHUNK;
        foreach (["å", "亜", "𝄞"] as $ch) {
            for ($k = 1; $k < strlen($ch); ++$k) {
                $s = str_repeat("a", $n - $k) . $ch;
                xassert_eqq(UnicodeHelper::utf8_invalid_offset("{$s}\xff"), strlen($s));
                xassert_eqq(UnicodeHelper::utf8_invalid_offset("{$s}b\xff"), strlen($s) + 1);
                xassert_eqq(UnicodeHelper::utf8_invalid_offset(substr($s, 0, -1)), $n - $k);
            }
        }
        xassert_eqq(UnicodeHelper::utf8_invalid_offset(str_repeat("a", $n) . "\xff"), $n);
        xassert_eqq(UnicodeHelper::utf8_invalid_offset(str_repeat("a", $n - 1) . "\xffå"), $n - 1);

        // long inputs work, though each repetition of the scanning regex
        // counts toward `pcre.backtrack_limit` (with or without PCRE JIT)
        foreach (["a", "å", "亜", "aå"] as $ch) {
            $s = str_repeat($ch, intdiv(3 << 20, strlen($ch)));
            xassert_eqq(UnicodeHelper::utf8_invalid_offset("{$s}\xff"), strlen($s));
        }
    }

    function test_utf8_entities() {
        xassert_eqq(UnicodeHelper::utf8_to_html_entities("<!á&"), "&lt;!&aacute;&amp;");
        xassert_eqq(UnicodeHelper::utf8_to_html_entities("<!á&", ENT_XML1), "&lt;!&#225;&amp;");
        xassert_eqq(UnicodeHelper::utf8_to_xml_numeric_entities("<!á&"), "&#60;!&#225;&#38;");
    }

    function test_utf8_deaccent() {
        xassert_eqq(UnicodeHelper::deaccent("Á é î ç ø U"), "A e i c o U");
        $do = UnicodeHelper::deaccent_offsets("Á é î ç ø U .\xE2\x84\xAA");
        xassert_eqq($do->out, "A e i c o U .K");
        xassert_array_eqq($do->offsets, [0,0,1,2,3,5,5,8,7,11,9,14,14,21,PHP_INT_MAX]);
        xassert_eqq($do->reverse(4), 6);
        $regex = Text::star_text_pregexes("foo");
        xassert_eqq(Text::highlight("Is foo bar føo bar fóó bar highlit right? foö", $regex),
                    "Is <em class=\"match\">foo</em> bar <em class=\"match\">føo</em> bar <em class=\"match\">fóó</em> bar highlit right? <em class=\"match\">foö</em>");
        xassert_eqq(UnicodeHelper::remove_f_ligatures("Héllo ﬀ,ﬁ:fi;ﬂ,ﬃ:ﬄ-ﬅ"), "Héllo ff,fi:fi;fl,ffi:ffl-ﬅ");
    }

    function test_utf8_deaccent_table() {
        xassert_eqq(UnicodeHelper::deaccent("Łódź Ærø Gúðrún ß ẞ"), "Lodz AEro Gudrun ss SS");
        xassert_eqq(UnicodeHelper::deaccent("Işıl Ŧ ƀ ‐–"), "Isil T b --");
        xassert_eqq(UnicodeHelper::deaccent("ｆｕｌｌ（ｗｉｄｔｈ）［ｘ］｛ｙ｝ ① ² ﬁ ㎒"), "full(width)[x]{y} 1 2 fi ㎒");
        xassert_eqq(UnicodeHelper::deaccent("ᴬᴭ™ ǲ ŀ ´"), "AAETM Dz l ´");
        xassert_eqq(UnicodeHelper::deaccent("pro\u{AD}cess Jean\u{A0}Dupont e\u{301}cole"), "process Jean Dupont ecole");
        // non-Latin scripts and negated symbols are unchanged
        xassert_eqq(UnicodeHelper::deaccent("Ἀθῆναι Ёлка カタカナ a≠b"), "Ἀθῆναι Ёлка カタカナ a≠b");
        $do = UnicodeHelper::deaccent_offsets("a\u{AD}b é");
        xassert_eqq($do->out, "ab e");
        xassert_eqq($do->reverse(1), 3);
        xassert_eqq($do->reverse(3), 5);
        foreach (UTF8_DEACCENT_MAP as $k => $v) {
            xassert_eqq(strcspn($k, UTF8_DEACCENT_LEAD), 0);
            xassert(strlen($v) <= strlen($k));
            xassert_eqq(UnicodeHelper::deaccent($v), $v);
        }
    }

    function test_utf16_to_utf8() {
        xassert_eqq(UnicodeHelper::to_utf8("UTF-16BE", "\x00A\x00B\x00C"), "ABC");
        xassert_eqq(UnicodeHelper::to_utf8("UTF-16BE", "\x00A\x00B\x00C\xD8\x3D\xDE\x0A"), "ABC😊");
        xassert_eqq(UnicodeHelper::to_utf8("UTF-16BE", "\x00A\x00B\x00C\xD8\x3D\xDE"), "ABC�");
    }

    function test_paperidset_empty() {
        $set = new PaperIDSet;
        xassert($set->is_empty());
        xassert_eqq($set->count(), 0);
        xassert_eqq($set->ids(), []);
        xassert(!$set->contains(1));
        xassert_eqq($set->sql_predicate("paperId"), "false");
        xassert_eqq($set->unparse(), "");
        xassert($set->equal_contents([]));
        xassert($set->equal_contents(new PaperIDSet));
    }

    function test_paperidset_order() {
        // sequential additions coalesce; `explicit` additions unparse as lists
        $set = (new PaperIDSet)->add(1)->add(2)->add(3);
        xassert_eqq($set->unparse(), "1-3");
        xassert($set->is_sorted());
        $set = (new PaperIDSet)->add_list([1, 2, 3], true);
        xassert_eqq($set->unparse(), "1 2 3");
        $set->add_range(4, 6)->add(9);
        xassert($set->is_sorted());
        xassert_eqq($set->unparse(), "1 2 3 4-6 9");
        xassert_eqq($set->count(), 7);
        xassert_eqq($set->ids(), [1, 2, 3, 4, 5, 6, 9]);
        xassert_eqq($set->sql_predicate("paperId"), "paperId in (1, 2, 3, 4, 5, 6, 9)");
        $set->add(10);
        xassert_eqq($set->unparse(), "1 2 3 4-6 9-10");
        xassert_eqq($set->count(), 8);
        $set = (new PaperIDSet)->add(5)->add(4)->add(3);
        xassert_eqq($set->unparse(), "5-3");
        xassert(!$set->is_sorted());

        // order of first addition
        $set = (new PaperIDSet)->add_list([5, 3, 9, 1]);
        xassert_eqq($set->ids(), [1, 3, 5, 9]);
        xassert_eqq($set->unparse(), "5 3 9 1");
        xassert(!$set->is_sorted());
        xassert_eqq($set->compare(5, 3), -1);
        xassert_eqq($set->compare(9, 1), -1);
        xassert_eqq($set->compare(1, 5), 1);
        xassert_eqq($set->compare(3, 3), 0);
        // IDs not in the set sort last, by value
        xassert_eqq($set->compare(1, 2), -1);
        xassert_eqq($set->compare(7, 2), 1);
        $ids = [9, 2, 1, 3, 7, 5];
        usort($ids, [$set, "compare"]);
        xassert_eqq($ids, [5, 3, 9, 1, 2, 7]);

        // within a descending range, larger IDs come first
        $set = (new PaperIDSet)->add_range(10, 1);
        xassert_eqq($set->compare(10, 1), -1);
        xassert_eqq($set->compare(2, 3), 1);
        xassert_eqq($set->unparse(), "10-1");

        // `sorted` forgets the order
        $set = (new PaperIDSet)->add_list([5, 3, 9, 1])->sorted();
        xassert($set->is_sorted());
        xassert_eqq($set->unparse(), "1 3 5 9");
        xassert_eqq($set->compare(5, 3), 1);
    }

    function test_paperidset_overlap() {
        // an ascending range that overlaps the last one extends it
        $set = (new PaperIDSet)->add_range(1, 10)->add_range(5, 15);
        xassert_eqq($set->count(), 15);
        xassert_eqq($set->unparse(), "1-15");
        // otherwise, overlapping IDs belong to the range that added them first
        $set = (new PaperIDSet)->add_range(1, 10)->add(20)->add_range(5, 15);
        xassert_eqq($set->count(), 16);
        xassert_eqq($set->unparse(), "1-10 20 11-15");
        xassert_eqq($set->compare(7, 20), -1);
        xassert_eqq($set->compare(12, 20), 1);
        xassert_eqq($set->compare(12, 3), 1);
        $set = (new PaperIDSet)->add_range(5, 15)->add_range(1, 10);
        xassert_eqq($set->count(), 15);
        xassert_eqq($set->unparse(), "5-15 1-4");
        xassert_eqq($set->compare(7, 2), -1);

        // duplicates count once
        $set = (new PaperIDSet)->add_list([3, 1, 3, 2, 1]);
        xassert_eqq($set->count(), 3);
        xassert_eqq($set->ids(), [1, 2, 3]);
        xassert_eqq($set->compare(3, 1), -1);
        xassert_eqq($set->compare(1, 2), -1);
    }

    function test_paperidset_large_and_open() {
        $set = (new PaperIDSet)->add_range(1, 2000);
        xassert_eqq($set->count(), 2000);
        xassert_eqq($set->ids(), null);
        xassert_eqq(count($set->ids(2000)), 2000);
        xassert($set->contains(2000));
        xassert(!$set->contains(2001));

        // ranges are never expanded
        $set = (new PaperIDSet)->add_range(1, 99999999999);
        xassert_eqq($set->count(), 99999999999);
        xassert_eqq($set->ids(100000), null);
        xassert($set->contains(99999999999));

        $set = (new PaperIDSet)->add(3)->add_range(20, PHP_INT_MAX);
        xassert_eqq($set->count(), PHP_INT_MAX);
        xassert($set->contains(PHP_INT_MAX - 1));
        xassert(!$set->contains(19));
        xassert_eqq($set->unparse(), "3 20-");
        xassert_eqq($set->encode_ids(), null);
    }

    function test_paperidset_sql_predicate() {
        xassert_eqq((new PaperIDSet)->add(7)->sql_predicate("paperId"), "paperId=7");
        xassert_eqq((new PaperIDSet)->add_list([5, 3, 9])->sql_predicate("paperId"),
                    "paperId in (3, 5, 9)");
        xassert_eqq((new PaperIDSet)->add_range(1, 100)->sql_predicate("paperId"),
                    "paperId between 1 and 100");
        // adjacent pieces merge, whatever their order
        xassert_eqq((new PaperIDSet)->add_range(51, 100)->add_range(1, 50)->sql_predicate("paperId"),
                    "paperId between 1 and 100");
        xassert_eqq((new PaperIDSet)->add_range(1, 100)->add(200)->add(250)
                        ->add_range(300, PHP_INT_MAX)->sql_predicate("paperId"),
                    "(paperId between 1 and 100 or paperId>=300 or paperId in (200, 250))");
        // IDs inside a later open range fold into it
        xassert_eqq((new PaperIDSet)->add(400)->add_range(300, PHP_INT_MAX)->sql_predicate("paperId"),
                    "paperId>=300");
        xassert_eqq((new PaperIDSet)->add_range(1, 99999999999)->sql_predicate("contactId"),
                    "contactId between 1 and 99999999999");
    }

    function test_paperidset_requires_integers() {
        // `sql_predicate` interpolates IDs, so non-integers are ignored
        /** @phan-suppress-next-line PhanTypeMismatchArgumentProbablyReal */
        $set = (new PaperIDSet)->add_range("1 or 1=1", 100)->add_range(1, "5 or 1=1")
            /** @phan-suppress-next-line PhanTypeMismatchArgument */
            ->add("2")->add_list([3, "4 or 1=1"]);
        xassert_eqq($set->ids(), [3]);
        xassert_eqq($set->sql_predicate("paperId"), "paperId=3");
    }

    function test_paperidset_max_int() {
        // PHP_INT_MAX can't be an ID: `last === PHP_INT_MAX` means open-ended
        $set = (new PaperIDSet)->add_list([1, 2, 3])->add(PHP_INT_MAX);
        xassert($set->is_sorted());
        xassert_eqq($set->count(), 3);
        xassert_eqq($set->ids(), [1, 2, 3]);
        xassert_eqq($set->sql_predicate("x"), "x in (1, 2, 3)");
        $set = (new PaperIDSet)->add_list([3, 1])->add(PHP_INT_MAX);
        xassert(!$set->is_sorted());
        xassert_eqq($set->count(), 2);
        xassert_eqq($set->ids(), [1, 3]);
        xassert((new PaperIDSet)->add(PHP_INT_MAX)->is_empty());

        // an open-ended run is open-ended wherever it starts
        $set = (new PaperIDSet)->add_range(PHP_INT_MAX - 1, PHP_INT_MAX);
        xassert_eqq($set->sql_predicate("x"), "x>=" . (PHP_INT_MAX - 1));
        $set = (new PaperIDSet)->add(1)->add_range(PHP_INT_MAX - 1, PHP_INT_MAX);
        xassert_eqq($set->sql_predicate("x"), "(x>=" . (PHP_INT_MAX - 1) . " or x=1)");
    }

    function test_paperidset_imprecise_sql_predicate() {
        $max = PaperIDSet::MAX_SQL_RANGES;
        $count_in = function ($sql) {
            return preg_match('/ in \(([^)]*)\)/', $sql, $m) ? count(explode(",", $m[1])) : 0;
        };

        // `$max` isolated IDs: one IN list
        $set = (new PaperIDSet)->add_list(range(1, 2 * $max - 1, 2));
        xassert($set->is_sql_predicate_precise());
        $sql = $set->sql_predicate("paperId");
        xassert_str_starts_with($sql, "paperId in (1, 3, 5,");
        xassert_eqq($count_in($sql), $max);

        // `$max` runs, mixed: ranges plus one IN list
        $set = (new PaperIDSet)->add_list(range(1, 2 * $max - 3, 2))->add_range(100000, 100010);
        xassert($set->is_sql_predicate_precise());
        $sql = $set->sql_predicate("paperId");
        xassert_str_starts_with($sql, "(paperId between 100000 and 100010 or paperId in (1, 3,");
        xassert_eqq($count_in($sql), $max - 1);

        // the IN list counts as one range
        $set->add(200001);
        xassert($set->is_sql_predicate_precise());
        xassert_eqq($count_in($set->sql_predicate("paperId")), $max);

        // too many isolated IDs: a superset
        $set->add(200003);
        xassert(!$set->is_sql_predicate_precise());
        xassert_eqq($set->sql_predicate("paperId"), "paperId between 1 and 200003");
        xassert($set->contains(1) && !$set->contains(2));
        $set->add_range(300000, PHP_INT_MAX);
        xassert(!$set->is_sql_predicate_precise());
        xassert_eqq($set->sql_predicate("paperId"), "paperId>=1");

        // too many ranges: a superset
        $set = new PaperIDSet;
        for ($i = 0; $i !== $max; ++$i) {
            $set->add_range(3 * $i + 1, 3 * $i + 2);
        }
        xassert($set->is_sql_predicate_precise());
        $set->add(100000);
        xassert(!$set->is_sql_predicate_precise());
        xassert_eqq($set->sql_predicate("paperId"), "paperId between 1 and 100000");

        // runs are counted after adjacent pieces merge
        $set = (new PaperIDSet)->add_list(range(1, 2 * $max + 1, 2))->add_range(1, 2 * $max + 1);
        xassert($set->is_sql_predicate_precise());
        xassert_eqq($set->sql_predicate("paperId"), "paperId between 1 and " . (2 * $max + 1));

        // the count of runs decides, not the count of IDs
        $set = (new PaperIDSet)->add_range(1, 99999999999)->add_range(200000000000, 300000000000);
        xassert($set->is_sql_predicate_precise());
        xassert_eqq($set->sql_predicate("paperId"),
                    "(paperId between 1 and 99999999999 or paperId between 200000000000 and 300000000000)");
    }

    function test_paperidset_equal_contents() {
        $set = (new PaperIDSet)->add_range(1, 5);
        xassert($set->equal_contents([3, 1, 2, 5, 4]));
        xassert(!$set->equal_contents([1, 2, 3, 4]));
        xassert(!$set->equal_contents([1, 2, 3, 4, 6]));
        xassert($set->equal_contents((new PaperIDSet)->add_list([5, 4, 3, 2, 1])));
        xassert($set->equal_contents((new PaperIDSet)->add_range(4, 5)->add_range(1, 3)));
        xassert(!$set->equal_contents((new PaperIDSet)->add_range(2, 6)));
        xassert(!$set->equal_contents((new PaperIDSet)->add_list([1, 2, 3, 4, 6])));
    }

    function test_paperidset_merge() {
        $a = (new PaperIDSet)->add_range(1, 3);
        $b = (new PaperIDSet)->add(10)->add(2)->add_range(20, 15);
        $a->merge($b);
        xassert_eqq($a->count(), 10);
        xassert_eqq($a->unparse(), "1-3 10 20-15");
        xassert_eqq($a->compare(3, 10), -1);
        xassert_eqq($a->compare(20, 15), -1);
        // the merged-in set is unchanged
        xassert_eqq($b->unparse(), "10 2 20-15");
    }

    function test_paperidset_encode_round_trip() {
        foreach ([[1, 2, 3, 4, 5], [5, 3, 9, 1], [30, 29, 28, 27, 1, 2, 100],
                  [7], range(100, 1, -1), array_merge(range(1, 50), [200], range(80, 60, -1))] as $ids) {
            $set = (new PaperIDSet)->add_list($ids);
            $enc = $set->encode_ids();
            $dec = SessionList::decode_ids($enc, true);
            $set2 = new PaperIDSet;
            foreach ($dec as $x) {
                is_array($x) ? $set2->add_range($x[0], $x[1]) : $set2->add($x);
            }
            xassert($set2->equal_contents($set));
            xassert_eqq($set2->unparse(), $set->unparse());
        }
    }

    function test_paperidset_clamped() {
        $set = (new PaperIDSet)->add_range(10, 1)->add(50)->add_range(100, 200)
            ->add_range(-5, 3)->add_range(5000, 6000);
        xassert_eqq($set->clamped(1, 120)->unparse(), "10-1 50 100-120");
        xassert_eqq($set->clamped(1, 120)->count(), 32);
        xassert_eqq($set->clamped(4, 7)->unparse(), "7-4");
        xassert_eqq($set->clamped(-2, 0)->count(), 3);
        xassert($set->clamped(7000, 8000)->is_empty());
        // order of first addition survives
        $c = $set->clamped(1, 120);
        xassert_eqq($c->compare(10, 1), -1);
        xassert_eqq($c->compare(1, 50), -1);
        xassert_eqq($c->compare(50, 100), -1);
        // open-ended ranges are closed
        $set = (new PaperIDSet)->add(3)->add_range(20, PHP_INT_MAX);
        xassert_eqq($set->clamped(1, 25)->unparse(), "3 20-25");
        xassert_eqq($set->clamped(1, 25)->count(), 7);
    }

    function test_uconverter_shim_utf16() {
        require_once(SiteLoader::$root . "/lib/uconvertershim.php");
        $t = function ($from, $s) {
            return UConverterShim::transcode($s, "UTF-8", $from);
        };
        xassert_eqq($t("UTF-16BE", "\x00A\x00B\x00C\xD8\x3D\xDE\x0A"), "ABC😊");
        xassert_eqq($t("UTF-16LE", "A\x00=\xD8\x0A\xDE"), "A😊");
        // surrogate pairs above plane 1
        xassert_eqq($t("UTF-16BE", "\xD8\x40\xDC\x00"), "\u{20000}");
        xassert_eqq($t("UTF-16BE", "\xD8\x7E\xDC\x01"), "\u{2F801}");
        xassert_eqq($t("UTF-16BE", "\xDB\xFF\xDF\xFF"), "\u{10FFFF}");
        // unpaired surrogates
        xassert_eqq($t("UTF-16BE", "\x00A\xD8\x3D"), "A\u{FFFD}");
        xassert_eqq($t("UTF-16BE", "\xDE\x0A\x00A"), "\u{FFFD}A");
        xassert_eqq($t("UTF-16BE", "\xD8\x3D\x00A"), "\u{FFFD}A");
    }

    function test_prefix_word_wrap() {
        xassert_eqq(prefix_word_wrap("+ ", "This is a thing to be wrapped.", "- ", 10),
                    "+ This is\n- a thing\n- to be\n- wrapped.\n");
        xassert_eqq(prefix_word_wrap("+ ", "This is a thing to be wrapped.", "- ", 9),
                    "+ This is\n- a thing\n- to be\n- wrapped.\n");
        xassert_eqq(prefix_word_wrap("+ ", "This\nis\na thing\nto\nbe wrapped.", "- ", 9),
                    "+ This\n- is\n- a thing\n- to\n- be\n- wrapped.\n");
        xassert_eqq(prefix_word_wrap("+ ", "This is a thing to be wrapped.", "- ", 10, true),
                    "+ This is \n- a thing \n- to be \n- wrapped.\n");
        xassert_eqq(prefix_word_wrap("+ ", "This is a thing to be wrapped.", "- ", 9, true),
                    "+ This is \n- a thing \n- to be \n- wrapped.\n");
        xassert_eqq(prefix_word_wrap("+ ", "This\nis\na thing\nto\nbe wrapped.", "- ", 9, true),
                    "+ This\n- is\n- a thing\n- to\n- be \n- wrapped.\n");
        xassert_eqq(prefix_word_wrap("+ long lengthy long long ", "This is a thing to be wrapped.", "- ", 10),
                    "+ long lengthy long long\n- This is\n- a thing\n- to be\n- wrapped.\n");
    }

    #[RequirePhp("8.5")]
    function test_prefix_word_wrap_many_lines() {
        // wrapping is linear in the text, even for many short lines
        $text = "a" . str_repeat("\n", 100000) . "a";
        $t0 = microtime(true);
        xassert_eqq(prefix_word_wrap("They supplied this note: ", $text, 0, 75),
                    "They supplied this note: {$text}\n");
        xassert_lt(microtime(true) - $t0, 1.0);
        $t0 = microtime(true);
        xassert_eqq(prefix_word_wrap("* ", $text, 2, 75, true),
                    "* a\n" . str_repeat("  \n", 99999) . "  a\n");
        xassert_lt(microtime(true) - $t0, 1.0);
        $t0 = microtime(true);
        xassert_eqq(prefix_word_wrap("", $text, 0, 10000000), "{$text}\n");
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_text_pregexes_merge_all() {
        $pregex = TextPregexes::make_empty();
        foreach (["foo", "bar", "baz"] as $w) {
            $pregex->merge_all(Text::star_text_pregexes($w));
        }
        xassert($pregex->match("baz foo bar"));
        xassert($pregex->match("bar, Báz foo"));
        xassert(!$pregex->match("foo bar"));
        xassert(!$pregex->match("foo barbaz"));

        $pregex->merge_all(Text::star_text_pregexes("qúx"));
        xassert_eqq($pregex->preg_raw(), null);
        xassert($pregex->match("qúx baz foo bar"));
        xassert(!$pregex->match("baz foo bar"));

        // adopting a merged pattern keeps it merged
        $direct = Text::star_text_pregexes("foo");
        $direct->merge_all(Text::star_text_pregexes("bar"));
        $adopted = TextPregexes::make_empty();
        $adopted->merge_all($direct);
        $direct->merge_all(Text::star_text_pregexes("baz"));
        $adopted->merge_all(Text::star_text_pregexes("baz"));
        xassert_eqq($adopted->preg_utf8(), $direct->preg_utf8());
        $adopted = TextPregexes::make_empty();
        $adopted->merge_any($direct);
        $adopted->merge_all(Text::star_text_pregexes("qux"));
        $direct->merge_all(Text::star_text_pregexes("qux"));
        xassert_eqq($adopted->preg_utf8(), $direct->preg_utf8());
    }

    #[RequirePhp("8.5")]
    function test_text_pregexes_merge_all_complexity() {
        // merging many patterns must not take quadratic time
        $t0 = microtime(true);
        $pregex = TextPregexes::make_empty();
        $a = Text::star_text_pregexes("a");
        for ($i = 0; $i !== 20000; ++$i) {
            $pregex->merge_all($a);
        }
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_text_pregexes_merge_wildcards() {
        // merges match exactly when their members do
        $pats = ["foo", "b*r", "-*-b", "qúx", "ba*", "x*y*z", "j*n smith"];
        $texts = ["foo bar", "-x-b", "fooxbaz -x-b", "qux", "QÚX foo", "bar", "xayaz",
                  "nothing", "bazaar -y-b", "John Smith", "Jón Smith"];
        foreach ($pats as $p1) {
            foreach ($pats as $p2) {
                $a1 = Text::star_text_pregexes($p1);
                $a2 = Text::star_text_pregexes($p2);
                $any = TextPregexes::make_empty();
                $any->merge_any($a1);
                $any->merge_any($a2);
                $all = TextPregexes::make_empty();
                $all->merge_all($a1);
                $all->merge_all($a2);
                foreach ($texts as $t) {
                    xassert_eqq($any->match($t), $a1->match($t) || $a2->match($t));
                    xassert_eqq($all->match($t), $a1->match($t) && $a2->match($t));
                }
            }
        }

        // a long token does not hide other members’ matches
        $all = TextPregexes::make_empty();
        $all->merge_all(Text::star_text_pregexes("j*n"));
        $all->merge_all(Text::star_text_pregexes("smith"));
        xassert($all->match("John Smith j" . str_repeat("x", 70)));
        $hl = TextPregexes::make_empty();
        $hl->merge_any(Text::star_text_pregexes("-*-b"));
        $hl->merge_any(Text::star_text_pregexes("baz"));
        $dashes = str_repeat("-", 100);
        xassert_eqq(Text::highlight("{$dashes}baz -x-b", $hl),
                    $dashes . '<em class="match">baz</em> <em class="match">-x-b</em>');
    }

    #[RequirePhp("8.5")]
    function test_text_pregexes_merge_wildcards_complexity() {
        $hl = TextPregexes::make_empty();
        $hl->merge_any(Text::star_text_pregexes("-*-b"));
        $hl->merge_any(Text::star_text_pregexes("baz"));
        // matching is linear in the length of a long token
        $long = str_repeat("-", 50000) . " b";
        $t0 = microtime(true);
        xassert(!Text::star_text_pregexes("-*-b")->match($long));
        xassert(!$hl->match($long));
        xassert_eqq(Text::highlight($long, $hl), $long);
        $all = TextPregexes::make_empty();
        $all->merge_all(Text::star_text_pregexes("-*-b"));
        $all->merge_all(Text::star_text_pregexes("b"));
        xassert(!$all->match($long));
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_wildcard_pregex() {
        $m = function ($pat, $s) {
            return preg_match('{\A' . Text::wildcard_pregex($pat) . '\z}i', $s);
        };
        xassert_eqq($m("fl*@*lbl*", "floyd@ee.lbl.gov"), 1);
        xassert_eqq($m("*lbl*", "floyd@ee.lbl.gov"), 1);
        xassert_eqq($m("lbl*", "floyd@ee.lbl.gov"), 0);
        xassert_eqq($m("a**b", "axxb"), 1);
        xassert_eqq($m("a*b", "axxbx"), 0);
        xassert_eqq($m("a\\*b", "a*b"), 1);
        xassert_eqq($m("a\\*b", "axb"), 0);
        // a wildcard followed by a byte that does not start valid UTF-8
        xassert_eqq($m("fl*\xC3@*", "fl\xC3@x"), 1);
        xassert_eqq($m("fl*\xC3@*", "floyd@x"), 0);
        xassert_eqq($m("fl*\xFF", "floyd\xFF"), 1);
        // a wildcard followed by a multibyte character can match characters
        // that share its bytes
        xassert_eqq($m("*é", "èé"), 1);
        xassert_eqq($m("*é", "èè"), 0);
        xassert_eqq($m("a*é*b", "aèxéyèb"), 1);
        xassert_eqq($m("a*éf", "aèéxéf"), 1);
        xassert_eqq($m("a*éf", "aèéxéx"), 0);
        xassert_eqq($m("*è", "\xC3è"), 1);
        // in UTF-8 mode, too
        $u = function ($pat, $s) {
            return preg_match('{\A' . Text::wildcard_pregex($pat) . '\z}ui', $s);
        };
        xassert_eqq($u("*é", "èé"), 1);
        xassert_eqq($u("a*éf", "aèéxéf"), 1);
        xassert_eqq($u("a*éf", "aèéxéx"), 0);
        xassert(Text::star_text_pregexes("*é")->match("èé"));
        // a wildcard cannot match rejected characters, even those that start
        // the next literal
        $r = function ($pat, $s) {
            return preg_match('{\A' . Text::one_wildcard_regex($pat, "", "\\s#~", "(?![^\\s#])") . '\z}', $s);
        };
        xassert_eqq($r("a*~b", "ax~b"), 1);
        xassert_eqq($r("a*~b", "ax~y~b"), 0);
        xassert_eqq($r("*~", "a~"), 1);
        xassert_eqq($r("*~", "a~b~"), 0);
        xassert_eqq($r("a*#", "ax#y#"), 0);
    }

    function test_star_text_pregexes_repeated_word() {
        // a wildcard word can match after a failed attempt on an earlier word
        $pregex = Text::star_text_pregexes("very *ly");
        xassert($pregex->match("very quickly"));
        xassert($pregex->match("very very quickly"));
        xassert($pregex->match("a very very quickly moving thing"));
        xassert(!$pregex->match("very very quick"));
        $pregex = Text::star_text_pregexes("new *s");
        xassert($pregex->match("New new results"));
        $pregex = Text::star_text_pregexes("a a*b");
        xassert($pregex->match("a a aXb"));
        xassert(!$pregex->match("a a aXc"));
        $pregex = Text::star_text_pregexes("é é*b");
        xassert($pregex->match("é é éXb"));
        $pregex = Text::star_text_pregexes("a*c a*b d");
        xassert($pregex->match("abc abc aXb d"));
        xassert(!$pregex->match("abc abc aXb e"));
    }

    function test_star_text_pregexes() {
        $pregex = Text::star_text_pregexes("foo");
        xassert($pregex->match_da("foo", null));
        xassert($pregex->match_da("foo", "foo"));
        xassert($pregex->match_da("fóo", "foo"));
        xassert(!$pregex->match_da("foobar", null));
        xassert(!$pregex->match_da("foobar", "foobar"));
        xassert(!$pregex->match_da("fóobar", "foobar"));

        $pregex = Text::star_text_pregexes("foo*");
        xassert($pregex->match_da("foo", null));
        xassert($pregex->match_da("foo", "foo"));
        xassert($pregex->match_da("fóo", "foo"));
        xassert($pregex->match_da("foobar", null));
        xassert($pregex->match_da("foobar", "foobar"));
        xassert($pregex->match_da("fóobar", "foobar"));
        xassert(!$pregex->match_da("ffoobar", null));
        xassert(!$pregex->match_da("ffoobar", "ffoobar"));
        xassert(!$pregex->match_da("ffóobar", "ffoobar"));

        $pregex = Text::star_text_pregexes("foo@butt.com");
        xassert($pregex->match_da("it's foo@butt.com and friends", null));
        xassert($pregex->match_da("it's foo@butt.com and friends", "it's foo@butt.com and friends"));
        xassert($pregex->match_da("it's fóo@butt.com and friends", "it's foo@butt.com and friends"));

        $pregex = Text::star_text_pregexes("a*a");
        xassert($pregex->match("aa"));
        xassert($pregex->match("aba"));
        xassert(!$pregex->match("a a"));
        xassert(!$pregex->match("ab ba"));
        xassert($pregex->match("a*a"));
        xassert(!$pregex->match("b*b *"));

        $pregex = Text::star_text_pregexes("a\\*a");
        xassert(!$pregex->match("aa"));
        xassert(!$pregex->match("aba"));
        xassert(!$pregex->match("a a"));
        xassert(!$pregex->match("ab ba"));
        xassert($pregex->match("a*a"));
        xassert(!$pregex->match("b*b *"));

        $pregex = Text::star_text_pregexes("*");
        xassert($pregex->match("aa"));
        xassert($pregex->match("aba"));
        xassert($pregex->match("a a"));
        xassert($pregex->match("ab ba"));
        xassert($pregex->match("a*a"));
        xassert($pregex->match("b*b *"));

        $pregex = Text::star_text_pregexes("*ab");
        xassert(!$pregex->match("aa"));
        xassert($pregex->match("ab"));
        xassert(!$pregex->match("aba"));
        xassert($pregex->match("ab ba"));
        xassert(!$pregex->match("aba ba"));
        xassert($pregex->match("aba bab"));

        $pregex = Text::star_text_pregexes("ab*");
        xassert(!$pregex->match("aa"));
        xassert($pregex->match("ab"));
        xassert($pregex->match("aba"));
        xassert($pregex->match("ab ba"));
        xassert($pregex->match("aba ba"));
        xassert(!$pregex->match("bab"));

        $pregex = Text::star_text_pregexes("*ab*");
        xassert(!$pregex->match("aa"));
        xassert($pregex->match("ab"));
        xassert($pregex->match("aba"));
        xassert($pregex->match("ab ba"));
        xassert($pregex->match("aba ba"));
        xassert($pregex->match("aba bab"));
    }

    function test_review_search_split() {
        $words = function ($s) {
            $sw = SearchWord::make_kwarg($s, 0, 0, strlen($s), null);
            return array_map(function ($w) { return $w->qword; }, $sw->split());
        };
        xassert_eqq($words("butt>2:foo:3"), ["butt", ">2", "foo", "3"]);
        xassert_eqq($words("butt>2:foo:3>=2"), ["butt", ">2", "foo", "3", ">=2"]);
        xassert_eqq($words("lixia≥1"), ["lixia", "≥1"]);
        xassert_eqq($words("ovemer:lixia≥1:5"), ["ovemer", "lixia", "≥1", "5"]);
        xassert_eqq($words("Cal≠1040"), ["Cal", "≠1040"]);
        xassert_eqq($words("Café≤2"), ["Café", "≤2"]);
        xassert_eqq($words("“Lixia Zhang”≥1"), ["“Lixia Zhang”", "≥1"]);
        xassert_eqq($words("a—b≤2"), ["a—b", "≤2"]);
        // components keep quotes, and positions point into the source string
        xassert_eqq($words("pri:\"Deborah Estrin\">2"), ["pri", "\"Deborah Estrin\"", ">2"]);
        $sw = SearchWord::make_kwarg("butt>2:foo", 0, 3, 13, null);
        $parts = $sw->split();
        xassert_eqq(count($parts), 3);
        xassert_eqq([$parts[1]->qword, $parts[1]->pos1, $parts[1]->pos2], [">2", 7, 9]);
        xassert_eqq([$parts[2]->qword, $parts[2]->pos1, $parts[2]->pos2], ["foo", 10, 13]);
    }

    function test_count_matcher() {
        xassert_eqq(CountMatcher::filter_using([0, 1, 2, 3], ">0"), [1 => 1, 2 => 2, 3 => 3]);
        xassert_eqq(CountMatcher::filter_using([3, 2, 1, 0], [1]), [2 => 1]);
        xassert_eqq(CountMatcher::filter_using([10, 11, -10], "≤10"), [0 => 10, 2 => -10]);
    }

    function test_client_option_file_quotes_password() {
        $cp = new Dbl_ConnectionParams;
        $cp->password = "pa#ss";
        xassert_eqq($cp->client_option_file(), "[client]\npassword=\"pa#ss\"\n");
        $cp->password = "a\"b\\c\nd ";
        xassert_eqq($cp->client_option_file(), "[client]\npassword=\"a\\\"b\\\\c\\nd \"\n");
    }

    function test_qrequest() {
        $q = new Qrequest("GET", ["a" => 1, "b" => 2]);
        xassert_eqq($q->a, 1);
        xassert_eqq($q->b, 2);
        xassert_eqq(count($q), 2);
        xassert_eqq($q->c, null);
        xassert_eqq(count($q), 2);
        $q->c = "s";
        xassert_eqq(count($q), 3);
        xassert_eqq(json_encode($q->c), "\"s\"");
        xassert_eqq(json_encode($q->d), "null");
        xassert_eqq(count($q), 3);
        xassert_eqq(json_encode($q), "{\"a\":1,\"b\":2,\"c\":\"s\"}");

        $q->set_path("");
        xassert_eqq($q->path_component(0), null);
        xassert_eqq($q->path_component(1), null);
        $q->set_path("/");
        xassert_eqq($q->path_component(0), null);
        xassert_eqq($q->path_component(1), null);
        $q->set_path("/a");
        xassert_eqq($q->path_component(0), "a");
        xassert_eqq($q->path_component(1), null);
        $q->set_path("/a/");
        xassert_eqq($q->path_component(0), "a");
        xassert_eqq($q->path_component(1), null);
        $q->set_path("/a/b");
        xassert_eqq($q->path_component(0), "a");
        xassert_eqq($q->path_component(1), "b");
        xassert_eqq($q->path_component(2), null);
    }

    function test_qrequest_binary() {
        // values that are not UTF-8 read as converted text; `get_b` returns
        // their raw bytes
        $q = new Qrequest("POST", ["a" => "caf\xE9", "b" => "ok", "c" => "x\xFF"]);
        $q->set_req("d", ["\xE9t\xE9", "f"]);
        xassert_eqq($q->keys(), ["a", "b", "c", "d"]);
        xassert_eqq(count($q), 4);
        xassert(isset($q->a));
        xassert(isset($q["a"]));
        xassert($q->has("a"));
        xassert($q->contains("a"));
        xassert_eqq($q->get_b("a"), "caf\xE9");
        xassert_eqq($q->a, "caf\u{E9}");
        xassert_eqq($q["a"], "caf\u{E9}");
        xassert_eqq($q->get("a"), "caf\u{E9}");
        xassert_eqq($q->get_b("a"), "caf\xE9");
        xassert_eqq($q->get_b("b"), "ok");
        xassert_eqq($q->subset_as_array("c", "z"), ["c" => "x\u{FF}"]);
        xassert_eqq($q->as_array(), ["a" => "caf\u{E9}", "b" => "ok", "c" => "x\u{FF}", "d" => Qrequest::ARRAY_MARKER]);
        xassert_eqq($q->get_a("d"), ["\u{E9}t\u{E9}", "f"]);

        $q->set_b("b", "\x80");
        xassert(isset($q->b));
        xassert_eqq($q->get_b("b"), "\x80");
        $x = [];
        foreach ($q as $k => $v) {
            $x[$k] = $v;
        }
        xassert_eqq($x, ["a" => "caf\u{E9}", "b" => "\u{20AC}", "c" => "x\u{FF}", "d" => Qrequest::ARRAY_MARKER]);
        $q->set("b", "plain");
        xassert_eqq($q->get_b("b"), "plain");
        unset($q->c);
        xassert(!$q->has("c"));
        xassert(!isset($q->c));
        xassert_eqq($q->get_b("c"), null);
        $q->set_b("e", "\xFF");
        unset($q["e"]);
        xassert_eqq($q->get_b("e"), null);
        xassert_eqq($q->e, null);
    }

    function test_qrequest_nested_arrays() {
        // request arrays must be flat
        $q = new Qrequest("POST", []);
        $q->set_req("a", ["x", "y"]);
        $q->set_req("b", [["x"]]);
        $q->set_req("c", ["x", ["y" => "z"]]);
        $q->set_req("d", "plain");
        $q->set_req("d", ["x", ["y"]]);
        xassert_eqq($q->keys(), ["a", "d"]);
        xassert_eqq($q->get_a("a"), ["x", "y"]);
        xassert(!$q->has("b"));
        xassert_eqq($q->get_a("b"), null);
        xassert(!$q->has("c"));
        xassert_eqq($q->d, "plain");
        xassert_eqq($q->get_a("d"), null);
    }

    function test_qrequest_names_are_utf8() {
        // request parameters whose names are not UTF-8 are ignored
        $q = new Qrequest("POST", []);
        $q->set_req("caf\xE9", "x");
        $q->set_req("x\xFF", ["y"]);
        $q->set_req("caf\u{E9}", "z");
        $q->set_req(12, "w");
        xassert_eqq($q->keys(), ["caf\u{E9}", 12]);
        xassert_eqq($q->get("caf\u{E9}"), "z");
    }

    function test_qrequest_null_unsets() {
        $q = new Qrequest("POST", ["a" => "1", "b" => null, "c" => "3", "d" => "4"]);
        xassert_eqq($q->keys(), ["a", "c", "d"]);
        xassert(!$q->has("b"));
        $q->a = null;
        $q["c"] = null;
        $q->set("d", null);
        $q->set_a("e", ["x"]);
        $q->e = null;
        xassert_eqq($q->keys(), []);
        xassert_eqq(count($q), 0);
        xassert(!isset($q->a));
        xassert(!isset($q["c"]));
        xassert_eqq($q->get_a("e"), null);
    }

    function test_qrequest_mangle_key() {
        xassert_eqq(Qrequest::mangle_key("paper.pdf"), "paper_pdf");
        xassert_eqq(Qrequest::mangle_key("a b"), "a_b");
        xassert_eqq(Qrequest::mangle_key("  a.b"), "a_b");
        xassert_eqq(Qrequest::mangle_key("a[b"), "a_b");
        xassert_eqq(Qrequest::mangle_key("a[b.c"), "a_b_c");
        xassert_eqq(Qrequest::mangle_key("a[ b"), "a__b");
        xassert_eqq(Qrequest::mangle_key("a[[b"), "a__b");
        xassert_eqq(Qrequest::mangle_key("a]b"), "a]b");
        xassert_eqq(Qrequest::mangle_key("a\x80b"), "a\x80b");
        xassert_eqq(Qrequest::mangle_key("a[b]c[d"), "a[b]c_d");
        xassert_eqq(Qrequest::mangle_key("a[b.c]"), "a[b_c]");
        xassert_eqq(Qrequest::mangle_key("]a[b"), "]a_b");
        xassert_eqq(Qrequest::mangle_key(""), "");
    }

    #[RequirePhp("8.5")]
    function test_qrequest_mangle_key_linear_time() {
        $t0 = microtime(true);
        xassert_eqq(Qrequest::mangle_key(str_repeat("[", 200000)), str_repeat("_", 200000));
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_qrequest_nested_file_array() {
        $saved = [$_GET, $_POST, $_FILES];
        $_GET = $_POST = [];
        $_FILES = ["x" => [
            "name" => ["a" => ["b" => "f.txt"]], "type" => ["a" => ["b" => "text/plain"]],
            "size" => ["a" => ["b" => 3]], "tmp_name" => ["a" => ["b" => "/nonexistent"]],
            "error" => ["a" => ["b" => UPLOAD_ERR_OK]]
        ]];
        try {
            $qreq = Qrequest::make_global();
        } finally {
            [$_GET, $_POST, $_FILES] = $saved;
        }
        '@phan-var-force Qrequest $qreq';
        xassert(!$qreq->has_files());
        $errors = $qreq->annex("upload_errors") ?? [];
        xassert_eqq(count($errors), 1);
        xassert_eqq($errors[0]->landmark, "x");
        xassert_str_contains(Ht::fmt_feedback_msg($this->conf, $errors), "Error uploading file");
    }

    function test_is_anonymous_email() {
        xassert(Contact::is_anonymous_email("anonymous"));
        xassert(Contact::is_anonymous_email("anonymous1"));
        xassert(Contact::is_anonymous_email("anonymous10"));
        xassert(Contact::is_anonymous_email("anonymous9"));
        xassert(!Contact::is_anonymous_email("anonymous@example.com"));
        xassert(!Contact::is_anonymous_email("example@anonymous"));
    }

    function test_is_plausible_email() {
        xassert(!Contact::is_plausible_email("anonymous"));
        xassert(!Contact::is_plausible_email("anonymous1"));
        xassert(!Contact::is_plausible_email("anonymous10"));
        xassert(!Contact::is_plausible_email("anonymous9"));
        xassert(!Contact::is_plausible_email("anonymous@example.com"));
        xassert(!Contact::is_plausible_email("example@anonymous")); // not enough dots
        xassert(Contact::is_plausible_email("example@anonymous.com"));
        xassert(Contact::is_plausible_email("ass@butt.com"));
        xassert(Contact::is_plausible_email("ass@fxample.edu"));
        xassert(!Contact::is_plausible_email("ass@_.com"));
        xassert(!Contact::is_plausible_email("ass@_.co.uk"));
        xassert(Contact::is_plausible_email("ass@underscore.com"));
        xassert(!Contact::is_plausible_email("ass@foo.example"));
        xassert(!Contact::is_plausible_email("ass@foo.f"));
        xassert(!Contact::is_plausible_email("ass@foo.tld"));
        xassert(!Contact::is_plausible_email("ass@foo.invalid"));
        xassert(Contact::is_plausible_email("ass@invalid.foo"));
        xassert(!Contact::is_plausible_email("ass@invalid.test"));
        xassert(Contact::is_plausible_email("ass@invalid.test.tst"));
    }

    function test_is_example_email() {
        xassert(!Contact::is_example_email("anonymous"));
        xassert(!Contact::is_example_email("anonymous1"));
        xassert(!Contact::is_example_email("anonymous10"));
        xassert(!Contact::is_example_email("anonymous9"));
        xassert(Contact::is_example_email("anonymous@example.com"));
        xassert(!Contact::is_example_email("example@anonymous")); // not enough dots
        xassert(!Contact::is_example_email("example@anonymous.com"));
        xassert(!Contact::is_example_email("ass@butt.com"));
        xassert(!Contact::is_example_email("ass@fxample.edu"));
        xassert(Contact::is_example_email("ass@_.com"));
        xassert(!Contact::is_example_email("ass@_.co.uk"));
        xassert(!Contact::is_example_email("ass@underscore.com"));
        xassert(Contact::is_example_email("ass@foo.example"));
        xassert(!Contact::is_example_email("ass@foo.f"));
        xassert(!Contact::is_example_email("ass@foo.tld"));
        xassert(!Contact::is_example_email("ass@foo.invalid"));
        xassert(!Contact::is_example_email("ass@invalid.foo"));
        xassert(Contact::is_example_email("ass@invalid.test"));
        xassert(!Contact::is_example_email("ass@invalid.test.tst"));
    }

    function test_valid_email() {
        xassert(Contact::make_email($this->conf, "ass@butt.com")->can_receive_mail());
        xassert(Contact::make_email($this->conf, "ass@fxample.edu")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@_.com")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@_.co.uk")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@example.com")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@example.org")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@example.net")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@Example.com")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@Example.ORG")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@Example.net")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@example.edu")->can_receive_mail());
        xassert(!Contact::make_email($this->conf, "ass@fart.example.edu")->can_receive_mail());
    }

    function test_sensitive_mail_preparation() {
        $prep1 = new MailPreparation($this->conf, Contact::make_email($this->conf, "ass@butt.com"));
        $prep2 = new MailPreparation($this->conf, Contact::make_email($this->conf, "ass@example.edu"));
        $prep1->sensitive = $prep2->sensitive = true;
        xassert(!$this->conf->opt("sendEmail") && $this->conf->opt("debugShowSensitiveEmail"));
        $this->conf->set_opt("sendEmail", true);
        $this->conf->set_opt("debugShowSensitiveEmail", false);
        xassert($prep1->can_send());
        xassert($prep2->can_send());
        $this->conf->set_opt("sendEmail", false);
        xassert(!$prep1->can_send());
        xassert(!$prep2->can_send());
        $this->conf->set_opt("debugShowSensitiveEmail", true);
    }

    function test_base48() {
        for ($i = 0; $i !== 1000; ++$i) {
            $n = mt_rand(0, 99);
            $b = $n === 0 ? "" : random_bytes($n);
            $t = base48_encode($b);
            xassert(strspn($t, "abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXY") === strlen($t));
            xassert_eqq(base48_decode($t), $b);
        }
    }

    function test_mailer_expand_percent() {
        $mailer = new HotCRPMailer($this->u_root, null, ["width" => 0]);
        xassert_eqq($mailer->expand("%CONFNAME%//%CONFLONGNAME%//%CONFSHORTNAME%"),
            "Test Conference I (Testconf I)//Test Conference I//Testconf I\n");
        xassert_eqq($mailer->expand("%SITECONTACT%//%ADMINEMAIL%"),
            "Eddie Kohler <ekohler@hotcrp.lcdf.org>//ekohler@hotcrp.lcdf.org\n");
        xassert_eqq($mailer->expand("%URLENC(ADMINEMAIL)% : %OPT(ADMINEMAIL)% : %OPT(NULL)% : %OPT(EMAIL)%"),
            "ekohler%40hotcrp.lcdf.org : ekohler@hotcrp.lcdf.org : : %OPT(EMAIL)%\n");
        $mailer->reset(null, [
            "requester_contact" => Author::make_tabbed("Bob\tJones\tbobjones@a.com"),
            "reviewer_contact" => Author::make_tabbed("France \"Butt\"\tvon Ranjanath\tvanraj@b.com"),
            "other_contact" => Author::make_email("noname@c.com")
        ]);
        xassert_eqq($mailer->expand("%REQUESTERFIRST%"), "Bob\n");
        xassert_eqq($mailer->expand("%REQUESTERFIRST%", "to"), "Bob");
        xassert_eqq($mailer->expand("%REQUESTERNAME%"), "Bob Jones\n");
        xassert_eqq($mailer->expand("%REQUESTERNAME%", "to"), "Bob Jones");
        xassert_eqq($mailer->expand("%REVIEWERFIRST%"), "France \"Butt\"\n");
        xassert_eqq($mailer->expand("%REVIEWERFIRST%", "to"), "\"France \\\"Butt\\\"\"");
        xassert_eqq($mailer->expand("%REVIEWERNAME%"), "France \"Butt\" von Ranjanath\n");
        xassert_eqq($mailer->expand("%REVIEWERNAME%", "to"), "\"France \\\"Butt\\\" von Ranjanath\"");
        xassert_eqq($mailer->expand("%OTHERNAME%"), "noname@c.com\n");
        xassert_eqq($mailer->expand("%OTHERNAME%", "to"), "");
        xassert_eqq($mailer->expand("%OTHERCONTACT%"), "noname@c.com\n");
        xassert_eqq($mailer->expand("%OTHERCONTACT%", "to"), "noname@c.com");

        xassert_eqq($mailer->expand(" %IF(NULL)%A%ELSE%Y%ENDIF%"), " Y\n");
        xassert_eqq($mailer->expand(" %IF(CONFLONGNAME)%A%ELSE%Y%ENDIF%"), " A\n");
        xassert_eqq($mailer->expand(" %IF(NULL)%A%ELIF(UNKNOWN)%Y%ENDIF%"), " %IF(UNKNOWN)%Y%ENDIF%\n");
        xassert_eqq($mailer->expand(" %IF(NULL)%A%ELIF(UNKNOWN)%Y"), " %IF(UNKNOWN)%Y%ENDIF%\n");
        xassert_eqq($mailer->expand("Hello\n%IF(CONFLONGNAME)%\nHello\n\n%ENDIF%\n\nGoodbye\n"),
            "Hello\nHello\n\nGoodbye\n");
    }

    function test_mailer_expand_brace() {
        $mailer = new HotCRPMailer($this->u_root, null, ["width" => 0]);
        xassert_eqq($mailer->expand("{{CONFNAME}}//{{CONFLONGNAME}}//{{CONFSHORTNAME}}"),
            "Test Conference I (Testconf I)//Test Conference I//Testconf I\n");
        xassert_eqq($mailer->expand("{{SITECONTACT}}//{{ADMINEMAIL}}"),
            "Eddie Kohler <ekohler@hotcrp.lcdf.org>//ekohler@hotcrp.lcdf.org\n");
        xassert_eqq($mailer->expand("{{URLENC(ADMINEMAIL)}} : {{OPT(ADMINEMAIL)}} : {{OPT(NULL)}} : {{OPT(EMAIL)}}"),
            "ekohler%40hotcrp.lcdf.org : ekohler@hotcrp.lcdf.org : : {{OPT(EMAIL)}}\n");
        $mailer->reset(null, [
            "requester_contact" => Author::make_tabbed("Bob\tJones\tbobjones@a.com"),
            "reviewer_contact" => Author::make_tabbed("France \"Butt\"\tvon Ranjanath\tvanraj@b.com"),
            "other_contact" => Author::make_email("noname@c.com")
        ]);
        xassert_eqq($mailer->expand("{{REQUESTERFIRST}}"), "Bob\n");
        xassert_eqq($mailer->expand("{{REQUESTERFIRST}}", "to"), "Bob");
        xassert_eqq($mailer->expand("{{REQUESTERNAME}}"), "Bob Jones\n");
        xassert_eqq($mailer->expand("{{REQUESTERNAME}}", "to"), "Bob Jones");
        xassert_eqq($mailer->expand("{{REVIEWERFIRST}}"), "France \"Butt\"\n");
        xassert_eqq($mailer->expand("{{REVIEWERFIRST}}", "to"), "\"France \\\"Butt\\\"\"");
        xassert_eqq($mailer->expand("{{REVIEWERNAME}}"), "France \"Butt\" von Ranjanath\n");
        xassert_eqq($mailer->expand("{{REVIEWERNAME}}", "to"), "\"France \\\"Butt\\\" von Ranjanath\"");
        xassert_eqq($mailer->expand("{{OTHERNAME}}"), "noname@c.com\n");
        xassert_eqq($mailer->expand("{{OTHERNAME}}", "to"), "");
        xassert_eqq($mailer->expand("{{OTHERCONTACT}}"), "noname@c.com\n");
        xassert_eqq($mailer->expand("{{OTHERCONTACT}}", "to"), "noname@c.com");

        xassert_eqq($mailer->expand(" {{IF(NULL)}}A{{ELSE}}Y{{ENDIF}}"), " Y\n");
        xassert_eqq($mailer->expand(" {{IF(UNKNOWN)}}A{{ELSE}}Y{{ENDIF}}"), " {{IF(UNKNOWN)}}A{{ELSE}}Y{{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(UNKNOWN)}}A{{ELIF(NULL)}}Y{{ENDIF}}"), " {{IF(UNKNOWN)}}A{{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(CONFLONGNAME)}}A{{ELIF(UNKNOWN)}}Y{{ENDIF}}"), " A\n");
        xassert_eqq($mailer->expand(" {{IF(UNKNOWN)}}A{{ELIF(CONFLONGNAME)}}Y{{ELIF(BOO)}}Z{{ENDIF}}"), " {{IF(UNKNOWN)}}A{{ELSE}}Y{{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(CONFLONGNAME)}}{{IF(UNKNOWN)}}A{{ELSE}}B{{ENDIF}}{{ELIF(UNKNOWN)}}Y{{ENDIF}}"), " {{IF(UNKNOWN)}}A{{ELSE}}B{{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(UNKNOWN)}}{{IF(CONFLONGNAME)}}A{{ELSE}}B{{ENDIF}}{{ELIF(UNKNOWN2)}}Y{{ENDIF}}"), " {{IF(UNKNOWN)}}A{{ELIF(UNKNOWN2)}}Y{{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(UNKNOWN)}} a {{ELIF(NULL)}} b {{ELIF(NULL)}} c {{ELSE}} d {{ENDIF}} "),
            " {{IF(UNKNOWN)}} a {{ELSE}} d {{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(UNKNOWN)}} a {{ELIF(NULL)}} b {{ELIF(NULL)}} c {{ENDIF}} "),
            " {{IF(UNKNOWN)}} a {{ENDIF}}\n");
        xassert_eqq($mailer->expand(" {{IF(NULL)}}A{{ELIF(UNKNOWN)}}Y{{ENDIF}}"), " {{IF(UNKNOWN)}}Y{{ENDIF}}\n");
    }

    function test_mailer_expand_no_reexpansion() {
        // keywords in an expansion's value are text, even on `* {{KW}}: ...` lines
        $mailer = new HotCRPMailer($this->u_root, null, [
            "width" => 0,
            "requester_contact" => Author::make_tabbed("{{CONFSHORTNAME}}\t%CONFSHORTNAME%\tbobjones@a.com")
        ]);
        $n = "{{CONFSHORTNAME}} %CONFSHORTNAME%";
        xassert_eqq($mailer->expand("{{REQUESTERNAME}}"), "{$n}\n");
        xassert_eqq($mailer->expand("{{REQUESTERNAME}}: {{CONFSHORTNAME}}"), "{$n}: Testconf I\n");
        xassert_eqq($mailer->expand("* Name: {{REQUESTERNAME}}"), "* Name: {$n}\n");
        xassert_eqq($mailer->expand("* {{REQUESTERNAME}}: Hello"), "* {$n}: Hello\n");
        xassert_eqq($mailer->expand("* {{REQUESTERNAME}}: {{CONFSHORTNAME}}"), "* {$n}: Testconf I\n");
        xassert_eqq($mailer->expand("* {{REQUESTERNAME}}: %CONFSHORTNAME% {{CONFSHORTNAME}}!"), "* {$n}: Testconf I Testconf I!\n");
        xassert_eqq($mailer->expand("  %REQUESTERNAME%: {{REQUESTERNAME}}"), "  {$n}: {$n}\n");
        xassert_eqq($mailer->expand("* {{CONFSHORTNAME}}: {{REQUESTERNAME}}"), "* Testconf I: {$n}\n");
    }

    function test_mailer_expand_bullet_keeps_unexpanded() {
        // a bulleted keyword that cannot expand stays; the rest of the line expands
        $mailer = new HotCRPMailer($this->u_root, null, ["width" => 0]);
        xassert_eqq($mailer->expand("* {{TITLE}}: hello"), "* {{TITLE}}: hello\n");
        xassert_eqq($mailer->expand("* {{TITLE}}: {{CONFSHORTNAME}}"), "* {{TITLE}}: Testconf I\n");
        xassert_eqq($mailer->expand("  {{NAME}}: %CONFSHORTNAME% {{AUTHORS}}!"), "  {{NAME}}: Testconf I {{AUTHORS}}!\n");
        // ...with the same hanging indent an expanded keyword would get
        $mailer = new HotCRPMailer($this->u_root, null, [
            "width" => 20,
            "requester_contact" => Author::make_tabbed("Robert\tJones\tbobjones@a.com")
        ]);
        xassert_eqq($mailer->expand("* {{REQUESTERNAME}}: {{CONFLONGNAME}}"), "* Robert Jones: Test\n  Conference I\n");
        xassert_eqq($mailer->expand("* {{TITLE}}: {{CONFLONGNAME}}"), "* {{TITLE}}: Test\n  Conference I\n");
        xassert_eqq($mailer->expand("  {{NAME}}: {{CONFLONGNAME}}"), "  {{NAME}}: Test\n            Conference\n            I\n");
    }

    function test_mailer_expand_halfbrace() {
        $mailer = new HotCRPMailer($this->u_root, null, ["width" => 0]);
        xassert_eqq($mailer->expand("{{CONFNAME%//%CONFLONGNAME}}"),
            "{{CONFNAME%//%CONFLONGNAME}}\n");
    }

    function test_mailer_expand_merge_space() {
        $mailer = new HotCRPMailer($this->u_root, null, ["width" => 0, "reason" => ""]);
        xassert_eqq($mailer->expand("Hello\n\n{{OPT(REASON)}}\n\nGoodbye\n"),
            "Hello\n\nGoodbye\n");
        xassert_eqq($mailer->expand("Hello\n\n\n{{OPT(REASON)}}\n\nGoodbye\n"),
            "Hello\n\n\nGoodbye\n");
        xassert_eqq($mailer->expand("Hello\n\n{{OPT(REASON)}}\n \n \nGoodbye\n"),
            "Hello\n\n\nGoodbye\n");
        xassert_eqq($mailer->expand("Hello\n{{OPT(REASON)}}\n\nGoodbye\n"),
            "Hello\n\nGoodbye\n");

        xassert_eqq($mailer->expand("Hello  {{OPT(REASON)}}  Goodbye\n"),
            "Hello  Goodbye\n");
        xassert_eqq($mailer->expand("Hello   {{OPT(REASON)}}  Goodbye\n"),
            "Hello   Goodbye\n");
        xassert_eqq($mailer->expand("Hello  {{OPT(REASON)}}   Goodbye\n"),
            "Hello   Goodbye\n");
        xassert_eqq($mailer->expand("Hello {{OPT(REASON)}}  Goodbye\n"),
            "Hello  Goodbye\n");
    }

    function test_mailer_expand_unbalanced() {
        $mailer = new HotCRPMailer($this->u_root, null, ["width" => 0]);
        xassert_eqq($mailer->expand("{{OPT(CONFSHORTNAME)}} {{B( {{OPT(CONFSHORTNAME)}}"),
            "Testconf I {{B( Testconf I\n");
        xassert_eqq($mailer->expand("{{IF(NULL)}}A{{ELSE}}Y{{ENDIF}} {{IF("),
            "Y {{IF(\n");
        // repeated scans of unbalanced arguments eventually give up
        foreach (["{{B(", "%B(", "{{IF(", "{{B(\\\""] as $t) {
            $t = str_repeat($t, 1000);
            xassert_eqq($mailer->expand("{$t} {{CONFSHORTNAME}} {{OPT(CONFSHORTNAME)}}"),
                "{$t} Testconf I {{OPT(CONFSHORTNAME)}}\n");
        }
        // but balanced arguments are not affected
        xassert_eqq($mailer->expand(str_repeat("* {{OPT(CONFSHORTNAME)}}: {{URLENC(OPT(CONFSHORTNAME))}}\n", 1000)),
            str_repeat("* Testconf I: Testconf+I\n", 1000));
    }

    function test_collator() {
        $collator = $this->conf->collator();
        xassert($collator->compare("aé", "af") < 0);
        xassert($collator->compare("ad", "aé") < 0);
        xassert($collator->compare("é", "F") < 0);
        xassert($collator->compare("D", "é") < 0);
        xassert($collator->compare("É", "f") < 0);
        xassert($collator->compare("d", "É") < 0);
    }

    function test_tag_sort() {
        $dt = $this->conf->tags();
        xassert_eqq($dt->sort_string(""), "");
        xassert_eqq($dt->sort_string(" a"), " a");
        xassert_eqq($dt->sort_string(" a1 a10 a100 a2"), " a1 a2 a10 a100");
    }

    function test_ini_get_bytes() {
        xassert_eqq(ini_get_bytes("", "1"), 1);
        xassert_eqq(ini_get_bytes("", "1 M"), 1 * (1 << 20));
        xassert_eqq(ini_get_bytes("", "1.2k"), 1229);
        xassert_eqq(ini_get_bytes("", "20G"), 20 * (1 << 30));
    }

    function test_split_name() {
        xassert_eqq((Text::split_name("Bob Kennedy"))[0], "Bob");
        xassert_eqq((Text::split_name("Bob Kennedy"))[1], "Kennedy");
        xassert_eqq((Text::split_name("Bob Kennedy (Butt Pants)"))[0], "Bob");
        xassert_eqq((Text::split_name("Bob Kennedy (Butt Pants)"))[1], "Kennedy (Butt Pants)");
        xassert_eqq((Text::split_name("Bob Kennedy, Esq."))[0], "Bob");
        xassert_eqq((Text::split_name("Bob Kennedy, Esq."))[1], "Kennedy, Esq.");
        xassert_eqq((Text::split_name("Bob Kennedy, Esq. (Butt Pants)"))[0], "Bob");
        xassert_eqq((Text::split_name("Bob Kennedy, Esq. (Butt Pants)"))[1], "Kennedy, Esq. (Butt Pants)");
        xassert_eqq((Text::split_name("Bob Kennedy, Jr., Esq."))[0], "Bob");
        xassert_eqq((Text::split_name("Bob Kennedy, Jr., Esq."))[1], "Kennedy, Jr., Esq.");
        xassert_eqq((Text::split_name("Bob Kennedy, Jr., Esq. (Butt Pants)"))[0], "Bob");
        xassert_eqq((Text::split_name("Bob Kennedy, Jr., Esq. (Butt Pants)"))[1], "Kennedy, Jr., Esq. (Butt Pants)");
        xassert_eqq((Text::split_name("Kennedy, Bob, Jr., Esq."))[0], "Bob");
        xassert_eqq((Text::split_name("Kennedy, Bob, Jr., Esq."))[1], "Kennedy, Jr., Esq.");
        xassert_eqq((Text::split_name("Kennedy, Bob, Jr., Esq. (Butt Pants)"))[0], "Bob");
        xassert_eqq((Text::split_name("Kennedy, Bob, Jr., Esq. (Butt Pants)"))[1], "Kennedy, Jr., Esq. (Butt Pants)");
        xassert_eqq((Text::split_name("Kennedy, Bob"))[0], "Bob");
        xassert_eqq((Text::split_name("Kennedy, Bob"))[1], "Kennedy");
        xassert_eqq((Text::split_name("Kennedy, Bob (Butt Pants)"))[0], "Bob (Butt Pants)");
        xassert_eqq((Text::split_name("Kennedy, Bob (Butt Pants)"))[1], "Kennedy");
    }

    function test_split_name_long_suffixes() {
        // long separator and suffix runs split in linear time
        $jrs = str_repeat(", Jr", 20000);
        xassert_eqq(Text::split_name("A{$jrs}"), ["A", $jrs, null]);
        xassert_eqq(Text::split_name("A{$jrs} Smith"), ["Jr Smith", "A" . substr($jrs, 4), null]);
        xassert_eqq(Text::split_name("A" . str_repeat(" I", 20000) . " Smith"), ["A" . str_repeat(" I", 20000), "Smith", null]);
        $commas = str_repeat(",", 50000);
        xassert_eqq(Text::split_name("{$commas}!"), ["!", substr($commas, 1), null]);
    }

    function test_split_name_quoted_email() {
        xassert_eqq(Text::split_name("\"Bob Kennedy\" bob@kennedy.org", true), ["Bob", "Kennedy", "bob@kennedy.org"]);
        xassert_eqq(Text::split_name("\"Bob Kennedy\" @b@c", true), ["Bob", "Kennedy", "@b@c"]);
        xassert_eqq(Text::split_name("\"Bob Kennedy\" bob@", true), ["\"Bob", "Kennedy\"", "bob@"]);
    }

    #[RequirePhp("8.5")]
    function test_split_name_quoted_email_complexity() {
        // long runs of `@` split in linear time
        $ats = str_repeat("@", 100000);
        $t0 = microtime(true);
        xassert_eqq(Text::split_name("\"\" {$ats} b", true), ["", "b", "\"\" {$ats}"]);
        xassert_eqq(Text::split_name("\"\" {$ats}", true), ["", "", $ats]);
        xassert_lt(microtime(true) - $t0, 0.5);
    }

    function test_le_von() {
        xassert_eqq((Text::split_name("Claire Le Goues"))[1], "Le Goues");
        xassert_eqq((Text::split_name("Claire Von La Le Goues"))[1], "Von La Le Goues");
        xassert_eqq((Text::split_name("CLAIRE VON LA LE GOUES"))[1], "VON LA LE GOUES");
        xassert_eqq((Text::split_name("C. Von La Le Goues"))[1], "Von La Le Goues");
        xassert_eqq(Text::analyze_von("Von Le Goues"), null);
        xassert_eqq(Text::analyze_von("von le Goues"), ["von le", "Goues"]);
        xassert_eqq((Text::split_name("Amir Al Sadi"))[1], "Al Sadi");
    }

    function test_prefix_suffix() {
        xassert_eqq((Text::split_name("Brivaldo Junior"))[0], "Brivaldo");
        xassert_eqq((Text::split_name("Brivaldo Junior"))[1], "Junior");
        xassert_array_eqq(Text::split_first_prefix("Dr."), ["Dr.", ""]);
        xassert_array_eqq(Text::split_first_prefix("Dr. John"), ["John", "Dr."]);
        xassert_array_eqq(Text::split_first_prefix("Dr. Prof."), ["Prof.", "Dr."]);
        xassert_array_eqq(Text::split_first_prefix("Dr. Prof. Mr. Bob"), ["Bob", "Dr. Prof. Mr."]);
    }

    function test_unsplit_name() {
        xassert_eqq(Text::name("Bob", "Jones", "", 0), "Bob Jones");
        xassert_eqq(Text::name("Bob", "Jones", "", NAME_L), "Jones, Bob");
        xassert_eqq(Text::name("Bob", "Jones", "", NAME_PARSABLE), "Bob Jones");
        xassert_eqq(Text::name("Bob", "von Jones", "", 0), "Bob von Jones");
        xassert_eqq(Text::name("Bob", "von Jones", "", NAME_L), "von Jones, Bob");
        xassert_eqq(Text::name("Bob", "von Jones", "", NAME_PARSABLE), "Bob von Jones");
        xassert_eqq(Text::name("Bob", "Ferreira Costa", "", 0), "Bob Ferreira Costa");
        xassert_eqq(Text::name("Bob", "Ferreira Costa", "", NAME_L), "Ferreira Costa, Bob");
        xassert_eqq(Text::name("Bob", "Ferreira Costa", "", NAME_PARSABLE), "Ferreira Costa, Bob");
    }

    /** Unfold a To: header and remove its display names (quoted-strings
     * and encoded-words), leaving the mailbox skeleton.
     * @param string $hdr
     * @return string */
    static function mail_header_skeleton($hdr) {
        xassert_str_starts_with($hdr, "To: ");
        $s = preg_replace('/\r\n[ \t]/', " ", substr($hdr, 4));
        $s = preg_replace('/"(?:[^"\\\\]|\\\\.)*"|=\?utf-8\?q\?[^?\s]*\?=/i', "", $s);
        $s = preg_replace('/(?:[^\s<>@,;"]+\s+)+(?=<)/', "", $s);
        return "To: " . simplify_whitespace($s);
    }

    /** @param string $hdr */
    static function xassert_clean_wire($hdr) {
        xassert(is_string($hdr));
        // folds are `CRLF SP`; nothing else outside printable ASCII
        xassert(!preg_match('/\r(?!\n )|(?<!\r)\n/', $hdr));
        xassert(!preg_match('/[^\x20-\x7E\r\n]/', $hdr));
    }

    function test_mailquote_name() {
        // `NAME_MAILQUOTE` output is joined into an address list that
        // `MimeText::encode_email_header` parses again, so a name must survive
        // that parse as one mailbox with its display name intact.
        $email = "bob@example.com";
        $mt = new MimeText("\r\n");
        foreach ([["Bob", "Jones"], ["Bob", "Jones Jr."], ["Bob", "Jones, Jr."],
                  ["Bob \"Bobby\"", "Jones"], ["Bob “Bobby”", "Jones"],
                  ["Bob", "Jones <other@example.com>"],
                  ["Bob", "Jones” <other@example.com>, “Bob"],
                  ["Bob", "\" <other@example.com>, \""],
                  ["Bob", "\\\" <other@example.com>, \\\""],
                  ["Bob\\", "Jones"],
                  ["Bob", "=?utf-8?q?Jones?="],
                  ["Bob \"Bobby\"", "Kö"],
                  ["Bob\\", "Kö"],
                  ["Bob \"Bobby\"", "Jones” <other@example.com>, “Bob"]] as $fl) {
            $n = Text::name($fl[0], $fl[1], $email, NAME_MAILQUOTE | NAME_E);
            xassert_str_ends_with($n, " <{$email}>");
            $hdr = $mt->encode_email_header("To", $n);
            self::xassert_clean_wire($hdr);
            xassert_eqq(self::mail_header_skeleton($hdr), "To: <{$email}>");
            // the display name round-trips, whatever form it took
            $name = substr($hdr, 4, -strlen(" <{$email}>"));
            $plain = "{$fl[0]} {$fl[1]}";
            if ($name[0] === "\"") {
                xassert_eqq(stripcslashes(substr($name, 1, -1)), $plain);
            } else if (str_starts_with($name, "=?")) {
                $d = MimeText::decode_email_header($name);
                if (str_starts_with($d, "\"")) {
                    $d = preg_replace('/\\\\(.)/s', '$1', substr($d, 1, -1));
                }
                xassert_eqq($d, $plain);
            } else {
                xassert_eqq($name, $plain);
            }
        }
        // ASCII names without specials are not quoted at all
        xassert_eqq($mt->encode_email_header("To", Text::name("Bob", "Jones", $email, NAME_MAILQUOTE | NAME_E)),
                    "To: Bob Jones <{$email}>");
    }

    function test_mailquote_injection() {
        // A display name chosen by someone else must never add, split, or
        // extend a recipient, even when merged with other recipients.
        $evil = "evil@attacker.net";
        $mt = new MimeText("\r\n");
        foreach (["” <{$evil}>, “Christian",
                  "\" <{$evil}>, \"",
                  "\\\" <{$evil}>, \\\"",
                  "\\\\\" <{$evil}>, \\\\\"",
                  "\\",
                  "<{$evil}>",
                  ", {$evil}",
                  "; {$evil}",
                  "“{$evil}”",
                  "\r\nBcc: {$evil}",
                  "\nBcc: {$evil}",
                  "=?utf-8?q?V=0D=0ABcc=3A_evil=40attacker=2Enet?=",
                  "=?utf-8?q?=22_=3C{$evil}=3E=2C_=22?=",
                  "Bob =?utf-8?q?x?= Jones",
                  "Bob\x7FJones",
                  "Bob\x00Jones",
                  "Bob\tJones",
                  "none", "hidden", "<none>",
                  str_repeat("a”", 100) . " <{$evil}>, “x"] as $last) {
            foreach ([["Eve", $last], ["", $last], [$last, "Eve"]] as $fl) {
                $a1 = Text::name($fl[0], $fl[1], "victim@_.com", NAME_MAILQUOTE | NAME_E);
                $a2 = Text::name($fl[0], $fl[1], "second@_.com", NAME_MAILQUOTE | NAME_E);
                $hdr = $mt->encode_email_header("To", "{$a1}, {$a2}, Bob <third@_.com>");
                self::xassert_clean_wire($hdr);
                xassert_eqq(self::mail_header_skeleton($hdr),
                            "To: <victim@_.com>, <second@_.com>, <third@_.com>");
            }
        }
    }

    function test_mime_quote() {
        xassert_eqq(mime_quote_string("Bob"), "\"Bob\"");
        xassert_eqq(mime_quote_string("a\"b"), "\"a\\\"b\"");
        xassert_eqq(mime_quote_string("a\\b"), "\"a\\\\b\"");
        xassert_eqq(mime_quote_string("a\\\"b"), "\"a\\\\\\\"b\"");
        xassert_eqq(mime_quote_string("\\"), "\"\\\\\"");
        // control characters are dropped, tabs kept, folds unfolded
        xassert_eqq(mime_quote_string("a\x01b"), "\"ab\"");
        xassert_eqq(mime_quote_string("a\tb"), "\"a\tb\"");
        xassert_eqq(mime_quote_string("a\rb\nc"), "\"abc\"");
        xassert_eqq(mime_quote_string("Bob\r\n Jones"), "\"Bob Jones\"");
        xassert_eqq(mime_quote_string("Bob\n\tJones"), "\"Bob\tJones\"");

        xassert_eqq(mime_token_quote("plain-token_1.pdf"), "plain-token_1.pdf");
        xassert_eqq(mime_token_quote("a b"), "\"a b\"");
        xassert_eqq(mime_token_quote("a\\b"), "\"a\\\\b\"");
        xassert_eqq(mime_token_quote("a\"b"), "\"a\\\"b\"");
        xassert_eqq(mime_token_quote("a[b]"), "\"a[b]\"");
        xassert_eqq(mime_token_quote("a=b"), "\"a=b\"");
        xassert_eqq(mime_token_quote("Kö"), "\"Kö\"");
        xassert_eqq(mime_token_quote(""), "\"\"");

        xassert_eqq(rfc2822_words_quote("Bob Jones"), "Bob Jones");
        xassert_eqq(rfc2822_words_quote("O'Brien"), "\"O'Brien\"");
        xassert_eqq(rfc2822_words_quote("J. R. Jones"), "\"J. R. Jones\"");
        xassert_eqq(rfc2822_words_quote("a\\\"b"), "\"a\\\\\\\"b\"");
    }

    function test_encode_email_header() {
        $mt = new MimeText("\r\n");
        $enc = function ($s) use ($mt) {
            $r = $mt->encode_email_header("To", $s);
            xassert(($r === false) === ($mt->mi !== null));
            return $r === false ? $mt->mi->message : $r;
        };

        // mailbox forms
        xassert_eqq($enc("a@b.com"), "To: a@b.com");
        xassert_eqq($enc("<a@b.com>"), "To: a@b.com");
        xassert_eqq($enc("Bob Jones <a@b.com>"), "To: Bob Jones <a@b.com>");
        xassert_eqq($enc("Bob < a@b.com >"), "To: Bob <a@b.com>");
        xassert_eqq($enc("\"Jones, Bob\" <a@b.com>"), "To: \"Jones, Bob\" <a@b.com>");
        xassert_eqq($enc("J.R. Jones <a@b.com>"), "To: \"J.R. Jones\" <a@b.com>");
        xassert_eqq($enc("O'Brien <a@b.com>"), "To: \"O'Brien\" <a@b.com>");
        xassert_eqq($enc("Bob\\'s <a@b.com>"), "To: \"Bob's\" <a@b.com>");
        xassert_eqq($enc("Bob a@b.com"), "To: Bob <a@b.com>");
        xassert_eqq($enc("Bob Jones a@b.com, Eve c@d.com"), "To: Bob Jones <a@b.com>, Eve <c@d.com>");
        xassert_eqq($enc("a@b.com,\r\n c@d.com;e@f.com"), "To: a@b.com, c@d.com, e@f.com");

        // curly quotes typed as delimiters are straightened
        xassert_eqq($enc("“Jones, Bob” <a@b.com>"), "To: \"Jones, Bob\" <a@b.com>");
        xassert_eqq($enc("“Bob\" <a@b.com>"), "To: \"Bob\" <a@b.com>");
        // but curly quotes inside a quoted-string are content
        xassert_eqq($enc("\"a”b\" <a@b.com>"), "To: =?utf-8?q?a=E2=80=9Db?= <a@b.com>");

        // unquoted encoded-words are decoded; text that still looks like
        // one is re-encoded rather than quoted
        xassert_eqq($enc("=?utf-8?q?Bob?= <a@b.com>"), "To: Bob <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?K=C3=B6?= <a@b.com>"), "To: =?utf-8?q?K=C3=B6?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?V=0D=0ABcc=3A_x?= <a@b.com>"), "To: =?utf-8?q?V=0D=0ABcc=3A_x?= <a@b.com>");
        $hdr = $enc("\"=?utf-8?q?V=0D=0A?=\" <a@b.com>");
        self::xassert_clean_wire($hdr);
        xassert_not_str_contains($hdr, "\"=?");
        xassert_eqq(MimeText::decode_email_header(substr($hdr, 4, -strlen(" <a@b.com>"))), "\"=?utf-8?q?V=0D=0A?=\"");
        xassert_eqq($enc("\"a =? b\" <a@b.com>"), "To: =?utf-8?q?a_=3D=3F_b?= <a@b.com>");

        // control characters and DEL never reach the wire
        foreach (["Bob\x7FJones", "\"Bob\x01Jones\"", "\"Bob\x7FJones\""] as $name) {
            $hdr = $enc("{$name} <a@b.com>");
            self::xassert_clean_wire($hdr);
            xassert_str_starts_with($hdr, "To: =?utf-8?q?");
        }
        // whitespace runs collapse; a whitespace-only name is no name
        xassert_eqq($enc("\"Bob\tJones\" <a@b.com>"), "To: \"Bob Jones\" <a@b.com>");
        xassert_eqq($enc("Bob \t Jones <a@b.com>"), "To: Bob Jones <a@b.com>");
        xassert_eqq($enc("\"  Bob  \" <a@b.com>"), "To: \"Bob\" <a@b.com>");
        xassert_eqq($enc("\" \" <a@b.com>"), "To: a@b.com");
        xassert_eqq($enc("=?utf-8?q?_?= <a@b.com>"), "To: a@b.com");
        xassert_eqq($enc("=?utf-8?q?_Bob_?= <a@b.com>"), "To: Bob <a@b.com>");

        // a quoted name is Q-encoded with its quoted-pairs undone, so the
        // recipient sees the name, not its escaping
        xassert_eqq($enc("\"K\xC3\xB6 \\\"x\\\"\" <a@b.com>"), "To: =?utf-8?q?K=C3=B6_=22x=22?= <a@b.com>");
        xassert_eqq($enc("\"a\\\\b K\xC3\xB6\" <a@b.com>"), "To: =?utf-8?q?a=5Cb_K=C3=B6?= <a@b.com>");
        xassert_eqq($enc("\"=? \\\"q\\\"\" <a@b.com>"), "To: =?utf-8?q?=3D=3F_=22q=22?= <a@b.com>");
        xassert_eqq($enc("\"a\\\"b\" <a@b.com>"), "To: \"a\\\"b\" <a@b.com>");
        // a truncated UTF-8 sequence at the end of a name is not a curly quote
        xassert_eqq($enc("\"=? \xE2\x80\" <a@b.com>"), "To: =?utf-8?q?=3D=3F_=E2=80?= <a@b.com>");
        xassert_eqq($enc("Bob\x01Jones <a@b.com>"), "<0>Invalid destination (possible quoting problem)");

        // none/hidden
        xassert_eqq($enc("none"), "To: ");
        xassert_eqq($enc("Bob <NONE>, a@b.com, Eve <Hidden>"), "To: a@b.com");
        xassert_eqq($enc("nonea@b.com"), "To: nonea@b.com");

        // whitespace-separated addresses are accepted only when unambiguous
        xassert_eqq($enc("<a@b.com> <c@d.com>"), "To: a@b.com, c@d.com");
        xassert_eqq($enc("a@b.com c@d.com"), "To: a@b.com, c@d.com");
        xassert_eqq($enc("a@b.com <c@d.com>"), "<0>Destinations must be separated with commas");
        xassert_eqq($enc("Bob <a@b.com> <c@d.com>"), "<0>Destinations must be separated with commas");
        xassert_eqq($enc("Bob a@b.com <c@d.com>"), "<0>Destinations must be separated with commas");
        xassert_eqq($enc("Bob <a@b.com> Eve <c@d.com>"), "<0>Destinations must be separated with commas");
        xassert_eqq($enc("Bob <a@b.com> c@d.com"), "<0>Destinations must be separated with commas");

        // errors
        xassert_eqq($enc("<a@b.com"), "<0>Invalid destination (possible quoting problem)");
        xassert_eqq($enc("Bob (x) <a@b.com>"), "<0>Invalid destination (possible quoting problem)");
        xassert_eqq($enc("Bob"), "<0>Invalid email address");
        xassert_eqq($enc("\"unterminated <a@b.com>"), "<0>Invalid destination (possible quoting problem)");
        xassert_eqq($enc("<bad>"), "<0>Invalid email address");
        xassert_eqq($enc("bad@"), "<0>Invalid email address");
        xassert_eqq($enc("Bob <a@b>"), "<0>Invalid email address");
    }

    function test_encode_email_header_unclosed_delimiters() {
        $mt = new MimeText("\r\n");
        // an unclosed delimiter does not affect earlier words
        xassert_eqq($mt->encode_email_header("Cc", "\"A, B\" <a@b.com>, “C” <c@d.com>, \"D <d@e.com>"), false);
        xassert_eqq($mt->mi->pos1, 37);
        // a straight quote with no straight close can be closed by a curly quote
        xassert_eqq($mt->encode_email_header("Cc", "\"A” <a@b.com>, “B\\\"C” <c@d.com>"), "Cc: \"A\" <a@b.com>, \"B\\\"C\" <c@d.com>");
        // an unclosed encoded-word does not affect later words
        xassert_eqq($mt->encode_email_header("Cc", "=?utf-8?q?a@b.com, é =?utf-8?q?C?= <c@d.com>"), "Cc: =?utf-8?q?a@b.com, =?utf-8?q?=C3=A9_C?= <c@d.com>");
    }

    #[RequirePhp("8.5")]
    function test_encode_email_header_unclosed_delimiters_complexity() {
        $mt = new MimeText("\r\n");
        // searching for closing delimiters must not take quadratic time
        $t0 = microtime(true);
        foreach (["\\\"", "\\“", "\"a” \\", "<", "=?utf-8?q?a,"] as $s) {
            xassert_eqq($mt->encode_email_header("Cc", str_repeat($s, 20000)), false);
        }
        xassert_neqq($mt->encode_email_header("Cc", str_repeat("=?utf-8?q?a@b.com,", 20000)), false);
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_encode_email_header_encoded_words() {
        // Unquoted encoded-words are decoded anywhere in a display name;
        // adjacent ones join without the whitespace between them
        // (RFC 2047 §6.2); decoded bytes are text, never syntax.
        $mt = new MimeText("\r\n");
        $enc = function ($s) use ($mt) {
            $r = $mt->encode_email_header("To", $s);
            return $r === false ? $mt->mi->message : $r;
        };

        // position in the phrase
        xassert_eqq($enc("=?utf-8?q?Bob?= <a@b.com>"), "To: Bob <a@b.com>");
        xassert_eqq($enc("=?UTF-8?Q?Bob?= Jones <a@b.com>"), "To: Bob Jones <a@b.com>");
        xassert_eqq($enc("Bob =?utf-8?q?Jones?= <a@b.com>"), "To: Bob Jones <a@b.com>");
        xassert_eqq($enc("Bob =?utf-8?q?K=C3=B6?= Jones <a@b.com>"), "To: =?utf-8?q?Bob_K=C3=B6_Jones?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?Bob?= <a@b.com>, Eve =?utf-8?q?K=C3=B6?= <c@d.com>"),
                    "To: Bob <a@b.com>, =?utf-8?q?Eve_K=C3=B6?= <c@d.com>");

        // adjacent encoded-words: separating whitespace is dropped
        xassert_eqq($enc("=?utf-8?q?K=C3=B6?= =?utf-8?q?hler?= <a@b.com>"), "To: =?utf-8?q?K=C3=B6hler?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?K=C3=B6?=\r\n =?utf-8?q?hler?= <a@b.com>"), "To: =?utf-8?q?K=C3=B6hler?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?K=C3=B6?=\t \t=?utf-8?q?hler?= <a@b.com>"), "To: =?utf-8?q?K=C3=B6hler?= <a@b.com>");
        xassert_eqq($enc("Eddie =?utf-8?q?K=C3=B6?= =?utf-8?q?hler?= Jr <a@b.com>"), "To: =?utf-8?q?Eddie_K=C3=B6hler_Jr?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?a?= =?utf-8?q?_b?= <a@b.com>"), "To: a b <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?a?= b =?utf-8?q?c?= <a@b.com>"), "To: a b c <a@b.com>");
        // a long folded name, as produced by the encoder itself
        $long = str_repeat("Ünï ", 30) . "Jones";
        $hdr = $mt->encode_email_header("To", "{$long} <a@b.com>");
        xassert_str_contains($hdr, "?=\r\n =?");
        xassert_eqq($enc(substr($hdr, 4)), $hdr);

        // decoded bytes are text: quotes, address syntax, separators, and
        // keywords inside an encoded-word do not become syntax
        xassert_eqq($enc("=?utf-8?q?=22Bob=22?= <a@b.com>"), "To: \"\\\"Bob\\\"\" <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?Bob_=3Cx=40y=3E?= <a@b.com>"), "To: \"Bob <x@y>\" <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?a=2C_b?= <a@b.com>, c@d.com"), "To: \"a, b\" <a@b.com>, c@d.com");
        xassert_eqq($enc("=?utf-8?q?a=40b=2Ecom?= <c@d.com>"), "To: \"a@b.com\" <c@d.com>");
        xassert_eqq($enc("=?utf-8?q?none?= <a@b.com>"), "To: none <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?=3Cnone=3E?= <a@b.com>"), "To: \"<none>\" <a@b.com>");
        xassert_eqq($enc("=?utf-8?Q?=22x=0Ay=3A=22?= <a@b.com>"), "To: =?utf-8?q?=22x=0Ay=3A=22?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?V=0D=0ABcc=3A_x?= <a@b.com>"), "To: =?utf-8?q?V=0D=0ABcc=3A_x?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?a?= =?utf-8?q?=3D=3Futf-8=3Fq=3Fb=3F=3D?= <a@b.com>"),
                    "To: =?utf-8?q?a=3D=3Futf-8=3Fq=3Fb=3F=3D?= <a@b.com>");

        // things that are not utf-8 Q encoded-words stay literal text
        xassert_eqq($enc("=?iso-8859-1?q?Andr=E9?= <a@b.com>"), "To: =?utf-8?q?=3D=3Fiso-8859-1=3Fq=3FAndr=3DE9=3F=3D?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?b?Qm9i?= <a@b.com>"), "To: =?utf-8?q?=3D=3Futf-8=3Fb=3FQm9i=3F=3D?= <a@b.com>");
        xassert_eqq($enc("=?utf-8?q?unterminated <a@b.com>"), "To: =?utf-8?q?=3D=3Futf-8=3Fq=3Funterminated?= <a@b.com>");
        xassert_eqq($enc("\"=?utf-8?q?Bob?=\" <a@b.com>"), "To: =?utf-8?q?=3D=3Futf-8=3Fq=3FBob=3F=3D?= <a@b.com>");
        xassert_eqq($enc("Bob=?utf-8?q?x?= <a@b.com>"), "To: =?utf-8?q?Bob=3D=3Futf-8=3Fq=3Fx=3F=3D?= <a@b.com>");
    }

    function test_decode_email_header() {
        $mt = new MimeText("\r\n");
        $dec = "MimeText::decode_email_header";

        // adjacent encoded-words join without the whitespace between them;
        // other whitespace after an encoded-word becomes one space
        xassert_eqq($dec(""), "");
        xassert_eqq($dec("Bob Jones <a@b.com>"), "Bob Jones <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6hler?="), "Köhler");
        xassert_eqq($dec("Eddie =?utf-8?q?K=C3=B6hler?= <a@b.com>"), "Eddie Köhler <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?= =?utf-8?q?hler?= <a@b.com>"), "Köhler <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?=\r\n =?utf-8?q?hler?=\r\n <a@b.com>"), "Köhler <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?= \t \r\n\t=?utf-8?q?hler?="), "Köhler");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?=\r\n <a@b.com>"), "Kö <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?=  \t<a@b.com>"), "Kö <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?a?= "), "a");
        xassert_eqq($dec("=?utf-8?q?a?= =?utf-8?q?_b?="), "a b");
        // decoded text that would not re-parse as a phrase is quoted
        xassert_eqq($dec("=?utf-8?q?a=3D=3F_=5F?="), "\"a=? _\"");
        xassert_eqq($dec("=?utf-8?q?Jones=2C_K=C3=B6?= <a@b.com>"), "\"Jones, Kö\" <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6_=22x=22?= <a@b.com>"), "\"Kö \\\"x\\\"\" <a@b.com>");
        xassert_eqq($dec("=?UTF-8?Q?K=C3=B6?="), "Kö");
        xassert_eqq($dec("=?utf-8?q?K=c3=b6?="), "Kö");
        // and text that decodes to control characters stays encoded
        xassert_eqq($dec("=?utf-8?q?V=0D=0ABcc=3A_x?="), "=?utf-8?q?V=0D=0ABcc=3A_x?=");
        xassert_eqq($dec("=?utf-8?q?a?= =?utf-8?q?=7F?= <a@b.com>"), "=?utf-8?q?a?= =?utf-8?q?=7F?= <a@b.com>");
        xassert_eqq($dec("=?utf-8?q?a=3F?=b?= c"), "\"a?\"b?= c");

        // not decoded: inside quoted-strings, other charsets or encodings,
        // unterminated words, and a word glued to other text
        xassert_eqq($dec("\"=?utf-8?q?Bob?=\" <a@b.com>"), "\"=?utf-8?q?Bob?=\" <a@b.com>");
        xassert_eqq($dec("\"a =?utf-8?q?b?= c\" =?utf-8?q?d?="), "\"a =?utf-8?q?b?= c\" d");
        xassert_eqq($dec("=?iso-8859-1?q?Andr=E9?= <a@b.com>"), "=?iso-8859-1?q?Andr=E9?= <a@b.com>");
        xassert_eqq($dec("=?utf-8?b?Qm9i?="), "=?utf-8?b?Qm9i?=");
        xassert_eqq($dec("Re: =?utf-8?q?unterminated"), "Re: =?utf-8?q?unterminated");
        xassert_eqq($dec("=?utf-8?q?a?= =?bad?= =?utf-8?q?b?="), "a =?bad?= b");
        xassert_eqq($dec("Re: 50=? =?x =?utf-8?q?y?="), "Re: 50=? =?x y");
        xassert_eqq($dec("x=?utf-8?q?y?="), "x=?utf-8?q?y?=");
        xassert_eqq($dec("\"unterminated <a@b.com>"), "\"unterminated <a@b.com>");

        // decoded text containing a curly quote anywhere is quoted, since an
        // unquoted curly quote would start a quoted-string on re-parse
        xassert_eqq($dec("=?utf-8?q?Jane_=E2=80=9CJJ_Doe?= <j@x.com>"), "\"Jane “JJ Doe\" <j@x.com>");
        xassert_eqq($dec("=?utf-8?q?Jane_JJ=E2=80=9D_Doe?= <j@x.com>"), "\"Jane JJ” Doe\" <j@x.com>");
        xassert_eqq($dec("=?utf-8?q?=E2=80=9CJJ=E2=80=9D?= <j@x.com>"), "\"“JJ”\" <j@x.com>");
        xassert_eqq($dec("=?utf-8?q?Jane_=E2=80=94_Doe?= <j@x.com>"), "Jane — Doe <j@x.com>");
        xassert_eqq($dec("=?utf-8?q??= <j@x.com>"), "\"\" <j@x.com>");
        foreach (["\"Jane “JJ Doe\" <j@x.com>", "\"Jane JJ” Doe\" <j@x.com>", "\"“JJ”\" <j@x.com>"] as $h) {
            $dec1 = $dec(substr($mt->encode_email_header("Cc", $h), 4));
            xassert_eqq($dec1, $h);
            xassert_neqq($mt->encode_email_header("Cc", $dec1), false);
        }

        // round trip through the address encoder
        foreach (["Kö <a@b.com>", "Kö <a@b.com>, " . str_repeat("Ünï ", 20) . "Jr <c@d.com>"] as $to) {
            $hdr = $mt->encode_email_header("To", $to);
            $dec1 = $dec(substr($hdr, 4));
            xassert_not_str_contains($dec1, "=?");
            xassert_eqq($mt->encode_email_header("To", $dec1), $hdr);
        }
    }

    function test_text_header() {
        $mt = new MimeText("\r\n");
        $enc = function ($s) use ($mt) {
            $hdr = $mt->encode_text_header("Subject", $s);
            xassert_str_starts_with($hdr, "Subject: ");
            xassert(!preg_match('/[^\x20-\x7E\t\r\n]/', $hdr));
            return substr($hdr, 9);
        };
        $dec = "MimeText::decode_text_header";

        // encoding: plain text stays plain, tab included (it is legal
        // whitespace in an unstructured header); non-ASCII, `=?`, and other
        // control characters are Q-encoded, tabs along with them
        xassert_eqq($enc("plain ascii"), "plain ascii");
        xassert_eqq($enc("Re: Kö"), "=?utf-8?q?Re:_K=C3=B6?=");
        xassert_eqq($enc("Re: =?utf-8?q?x?="), "=?utf-8?q?Re:_=3D=3Futf-8=3Fq=3Fx=3F=3D?=");
        xassert_eqq($enc("tab\there"), "tab\there");
        xassert_eqq($enc("Kö\tx"), "=?utf-8?q?K=C3=B6=09x?=");
        xassert_eqq($enc("a\x01b"), "=?utf-8?q?a=01b?=");
        xassert_eqq($enc("a\x7Fb"), "=?utf-8?q?a=7Fb?=");
        xassert_eqq($enc("line\r\nbreak"), "line break");

        // decoding is the display form: it never quotes or re-parses
        xassert_eqq($dec("plain ascii"), "plain ascii");
        xassert_eqq($dec("=?utf-8?q?Re:_K=C3=B6?="), "Re: Kö");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?= =?utf-8?q?hler?="), "Köhler");
        xassert_eqq($dec("=?utf-8?q?K=C3=B6?=\r\n =?utf-8?q?hler?= x"), "Köhler x");
        xassert_eqq($dec("=?utf-8?q?=22Jones=2C_Bob=22?="), "\"Jones, Bob\"");
        xassert_eqq($dec("\"=?utf-8?q?x?=\""), "\"=?utf-8?q?x?=\"");
        xassert_eqq($dec("=?iso-8859-1?q?Andr=E9?="), "=?iso-8859-1?q?Andr=E9?=");
        xassert_eqq($dec("Re: 50=?"), "Re: 50=?");
        foreach (["Re: Kö", "Re: " . str_repeat("Ünï ", 40) . "end", "plain ascii =? subject",
                  "Re: 100% =?utf-8?q?not_encoded?=", "\"Jones, Kö\" <a@b.com>", "tab\there"] as $subj) {
            xassert_eqq($dec($enc($subj)), $subj);
        }
    }

    #[RequirePhp("8.5")]
    function test_text_header_folding_linear() {
        // folding does not recopy the rest of the value for each skipped
        // space or each output line
        $mt = new MimeText("\r\n");
        $t0 = microtime(true);
        $hdr = $mt->encode_text_header("Subject", "a" . str_repeat(" ", 800000) . "b");
        xassert_lt(microtime(true) - $t0, 1.0);
        xassert_eqq($hdr, "Subject: a" . str_repeat(" ", 67) . "\r\n b");
        $t0 = microtime(true);
        $hdr = $mt->encode_text_header("Subject", str_repeat("ab ", 1000000) . "c");
        xassert_lt(microtime(true) - $t0, 1.0);
        xassert_eqq(str_replace("\r\n", "", $hdr), "Subject: " . str_repeat("ab ", 1000000) . "c");
    }

    /** @suppress PhanAccessReadOnlyProperty */
    function test_expand_email_header_macros() {
        $conf = $this->conf;
        $save = [$conf->short_name, $conf->confid];
        $conf->confid = "osdi26";
        $mt = new MimeText("\r\n");
        // encode the expansion and return [display name, email] of its
        // one mailbox
        $one = function ($tpl, $email) use ($conf, $mt) {
            $x = $mt->expand_email_header_macros($conf, $tpl);
            $h = $mt->encode_email_header("To", $x);
            xassert(is_string($h), $x);
            self::xassert_clean_wire($h);
            xassert_eqq(self::mail_header_skeleton($h), "To: <{$email}>");
            $d = MimeText::decode_email_header(substr($h, 4, -strlen(" <{$email}>")));
            return str_starts_with($d, "\"") ? preg_replace('/\\\\(.)/s', '$1', substr($d, 1, -1)) : $d;
        };
        $tpl = '"${confshortname} Chairs" <noreply-${confid}@usenix.org>';
        $bare = '${confshortname} <pc@x.org>';
        $curly = '“${confshortname}” <pc@x.org>';

        // the deployed shape, with every kind of short name, which always
        // comes through intact
        foreach (["OSDI", "OSDI '26", "Kö", "Kö, Conf", "Conf \"26", "A\\B", "Conf: 2026",
                  "Conf (Fall)", "Conf@Home", "Conf <x@y.org>", "Conf “X”", "Conf “X", "=?utf-8?q?Evil?=",
                  "Conf $1 \\1", "\" <evil@attacker.net>, \"", "” <evil@attacker.net>, “",
                  "\\\" <evil@attacker.net>, \\\""] as $sn) {
            $conf->short_name = $sn;
            xassert_eqq($one($tpl, "noreply-osdi26@usenix.org"), "{$sn} Chairs");
            xassert_eqq($one($bare, "pc@x.org"), $sn);
            xassert_eqq($one($curly, "pc@x.org"), $sn);
        }

        // no macro, nothing changes
        $conf->short_name = "OSDI";
        foreach (['"$5 Club" <pc@x.org>', '“$5” <pc@x.org>', 'PC <pc@x.org>', '$confshortnames <pc@x.org>'] as $s) {
            xassert_eqq($mt->expand_email_header_macros($conf, $s), $s);
        }
        // forms and positions
        xassert_eqq($mt->expand_email_header_macros($conf, '$confshortname <pc@x.org>'), "OSDI <pc@x.org>");
        xassert_eqq($mt->expand_email_header_macros($conf, 'x${confshortname}y ${confid} <pc@x.org>'), "xOSDIy osdi26 <pc@x.org>");
        xassert_eqq($mt->expand_email_header_macros($conf, '${confshortname}${confshortname} <pc@x.org>'), "OSDIOSDI <pc@x.org>");
        xassert_eqq($mt->expand_email_header_macros($conf, 'A <a@x.org>, ${confshortname} <b@x.org>'), "A <a@x.org>, OSDI <b@x.org>");
        // inside an address, a macro expands only to something that can be
        // part of an address
        xassert_eqq($mt->expand_email_header_macros($conf, 'PC <pc-${confid}@x.org>'), "PC <pc-osdi26@x.org>");
        xassert_eqq($mt->expand_email_header_macros($conf, '${confshortname}@x.org'), "OSDI@x.org");
        $conf->short_name = "OSDI '26";
        xassert_eqq($mt->expand_email_header_macros($conf, 'PC <${confshortname}@x.org>'), 'PC <${confshortname}@x.org>');
        $conf->short_name = "OSDI";
        // a bare word is quoted only when the expansion needs it
        $conf->short_name = "Kö, Conf";
        xassert_eqq($mt->expand_email_header_macros($conf, $bare), "\"Kö, Conf\" <pc@x.org>");
        $conf->short_name = "Conf@Home";
        xassert_eqq($mt->expand_email_header_macros($conf, $bare), "\"Conf@Home\" <pc@x.org>");
        $conf->short_name = "OSDI '26";
        xassert_eqq($mt->expand_email_header_macros($conf, $bare), "OSDI '26 <pc@x.org>");
        xassert_eqq($mt->expand_email_header_macros($conf, 'O\'Brien\\\'s ${confshortname} <pc@x.org>'), "O'Brien\\'s OSDI '26 <pc@x.org>");
        // inside quotes the expansion is escaped; a curly-delimited word
        // that receives a curly quote is straightened so the quote is content
        $conf->short_name = "Conf \"26 \\ ”";
        xassert_eqq($mt->expand_email_header_macros($conf, $tpl), "\"Conf \\\"26 \\\\ ” Chairs\" <noreply-osdi26@usenix.org>");
        xassert_eqq($mt->expand_email_header_macros($conf, $curly), "\"Conf \\\"26 \\\\ ”\" <pc@x.org>");
        $conf->short_name = "Kö";
        xassert_eqq($mt->expand_email_header_macros($conf, $curly), "“Kö” <pc@x.org>");

        [$conf->short_name, $conf->confid] = $save;
    }

    function test_score_sort_counts() {
        $s = [];
        foreach (["1,2,3,4,5", "1,2,3,5,5", "3,5,5", "3,3,5,5", "2,3,3,5,5"] as $st) {
            $s[] = new ScoreInfo($st);
        }
        xassert($s[0]->compare_by($s[0], "counts") === 0);
        xassert($s[0]->compare_by($s[1], "counts") < 0);
        xassert($s[0]->compare_by($s[2], "counts") < 0);
        xassert($s[0]->compare_by($s[3], "counts") < 0);
        xassert($s[1]->compare_by($s[1], "counts") === 0);
        xassert($s[1]->compare_by($s[2], "counts") < 0);
        xassert($s[1]->compare_by($s[3], "counts") < 0);
        xassert($s[2]->compare_by($s[2], "counts") === 0);
        xassert($s[2]->compare_by($s[3], "counts") < 0);
        xassert($s[3]->compare_by($s[0], "counts") > 0);
        xassert($s[3]->compare_by($s[1], "counts") > 0);
        xassert($s[3]->compare_by($s[2], "counts") > 0);
        xassert($s[3]->compare_by($s[3], "counts") === 0);
        xassert($s[3]->compare_by($s[4], "counts") > 0);

        xassert_eqq(ScoreInfo::parse_score_sort("avg"), "average");
        xassert_eqq(ScoreInfo::parse_score_sort("A"), "average");
        xassert_eqq(ScoreInfo::parse_score_sort("myscore"), "my");
        xassert_eqq(ScoreInfo::parse_score_sort("C"), "counts");
    }

    function test_qreq_make_url() {
        $user = Contact::make($this->conf);
        $qreq = TestQreq::post(["email" => "foo@x.com"])->set_page("signin")->set_path("");
        xassert_eqq($qreq->page(), "signin");
        xassert_eqq($qreq->path(), "");
        xassert_eqq($qreq->method(), "POST");
        xassert($qreq->valid_post());
        xassert_eqq($qreq["email"], "foo@x.com");

        $qreq = TestQreq::post(["email" => "foo@x.com"])->set_page("signin")->set_path("/shit/yeah/");
        xassert_eqq($qreq->page(), "signin");
        xassert_eqq($qreq->path(), "/shit/yeah/");
        xassert_eqq($qreq->method(), "POST");
        xassert($qreq->valid_post());
        xassert_eqq($qreq["email"], "foo@x.com");

        $qreq = TestQreq::post_page("signin/shit/yeah/", ["e=mail" => "foo@x.com", "password" => "x"]);
        xassert_eqq($qreq->page(), "signin");
        xassert_eqq($qreq->path(), "/shit/yeah/");
        xassert_eqq($qreq->method(), "POST");
        xassert($qreq->valid_post());
        xassert_eqq($qreq["e=mail"], "foo@x.com");
        xassert_eqq($qreq["password"], "x");
    }

    function test_ftext() {
        xassert_eqq(Ftext::parse("< 0><hello"), [null, "< 0><hello"]);
        xassert_eqq(Ftext::parse("<0><hello"), [0, "<hello"]);
        xassert_eqq(Ftext::as(5, "<0><hello>"), "&lt;hello&gt;");
        xassert_eqq(Ftext::concat("<0><hello>", "<5>?"), "<5>&lt;hello&gt;?");
        xassert_eqq(Ftext::concat("<hello>", "?"), "<hello>?");
        xassert_eqq(Ftext::concat("<0><hello>", "?"), "<0><hello>?");
    }

    function test_ftext_html() {
        xassert_eqq(Ftext::convert_to(0, 5, "<dl><dt>a</dt><dt>b</dt><dd>c</dd></dl>"),
                    "a\nb\n-> c\n");
    }

    function test_str_list_lower_bound() {
        xassert_eqq(str_list_lower_bound("a", ["0", "ab", "ac", "ad"]), 1);
        xassert_eqq(str_list_lower_bound("aa", ["0", "ab", "ac", "ad"]), 1);
        xassert_eqq(str_list_lower_bound("ab", ["0", "ab", "ac", "ad"]), 1);
        xassert_eqq(str_list_lower_bound("abb", ["0", "ab", "ac", "ad"]), 2);
        xassert_eqq(str_list_lower_bound("af", ["0", "ab", "ac", "ad"]), 4);
        xassert_eqq(str_list_lower_bound("a", ["0", "1", "2", "ab", "ac", "ad"]), 3);
        xassert_eqq(str_list_lower_bound("aa", ["0", "1", "2", "ab", "ac", "ad"]), 3);
        xassert_eqq(str_list_lower_bound("ab", ["0", "1", "2", "ab", "ac", "ad"]), 3);
        xassert_eqq(str_list_lower_bound("abb", ["0", "1", "2", "ab", "ac", "ad"]), 4);
        xassert_eqq(str_list_lower_bound("ad", ["0", "1", "2", "ab", "ac", "ad"]), 5);
        xassert_eqq(str_list_lower_bound("ad1", ["0", "1", "2", "ab", "ac", "ad"]), 6);
        xassert_eqq(str_list_lower_bound("af", ["0", "1", "2", "ab", "ac", "ad"]), 6);
    }

    function test_glob_to_regex() {
        xassert_eqq(glob_to_regex("*foo{a,b}?"), ".*foo\\{a,b\\}.");
        xassert_eqq(glob_to_regex("*foo{a,b}?|", GLOB_BRACE), ".*foo(?:a|b).\\|");
        xassert_eqq(glob_to_regex("x.txt", GLOB_BRACE), "x\\.txt");
    }

    function test_topic_set() {
        $ts = new TopicSet($this->conf);
        $ts->__add(1, "None of the above");
        $ts->__add(2, "Other");
        $ts->__add(3, "Fudge");
        $ts->__add(4, "Fudge: Packing");
        $ts->__add(5, "Fudge: Opening");
        $ts->__add(6, "Fudge: Others");
        $ts->__add(7, "Fudge: Really");
        $ts->__add(8, "Fudgey");
        $ts->__add(9, "Fudge: All of them");
        xassert_eqq(json_encode($ts->as_array()), '{"1":"None of the above","2":"Other","3":"Fudge","4":"Fudge: Packing","5":"Fudge: Opening","6":"Fudge: Others","7":"Fudge: Really","8":"Fudgey","9":"Fudge: All of them"}');

        $ts->sort_by_name();
        xassert_eqq(json_encode($ts->as_array()), '{"3":"Fudge","9":"Fudge: All of them","5":"Fudge: Opening","4":"Fudge: Packing","7":"Fudge: Really","6":"Fudge: Others","8":"Fudgey","1":"None of the above","2":"Other"}');

        $ts->__add(10, "Fudge:Questions");
        $ts->sort_by_name();
        xassert_eqq(json_encode($ts->as_array()), '{"3":"Fudge","9":"Fudge: All of them","5":"Fudge: Opening","4":"Fudge: Packing","7":"Fudge: Really","10":"Fudge:Questions","6":"Fudge: Others","8":"Fudgey","1":"None of the above","2":"Other"}');
    }

    function test_friendly_boolean() {
        xassert_eqq(friendly_boolean(""), false);
        xassert_eqq(friendly_boolean("0"), false);
        xassert_eqq(friendly_boolean("1"), true);
        xassert_eqq(friendly_boolean("ON"), true);      // case-insensitive
        xassert_eqq(friendly_boolean("No"), false);
        xassert_eqq(friendly_boolean(" "), null);        // no longer trims
        xassert_eqq(friendly_boolean(" 1 "), null);      // no longer trims
        xassert_eqq(friendly_boolean("00"), null);
        xassert_eqq(friendly_boolean("2"), null);
        xassert_eqq(friendly_boolean(1), true);
        xassert_eqq(friendly_boolean(0), false);
        xassert_eqq(friendly_boolean("!#($!"), null);
    }

    function test_merge_whitespace() {
        xassert_eqq(Text::merge_whitespace("a", "b"), "ab");
        xassert_eqq(Text::merge_whitespace("a ", "b"), "a b");
        xassert_eqq(Text::merge_whitespace("a  ", " b"), "a  b");
        xassert_eqq(Text::merge_whitespace("a   ", ""), "a   ");
        xassert_eqq(Text::merge_whitespace("a \t ", " b"), "a \t b");
        xassert_eqq(Text::merge_whitespace("a ", "   b"), "a   b");
        xassert_eqq(Text::merge_whitespace("  ", "   "), "   ");
        xassert_eqq(Text::merge_whitespace("a   ", " \nb"), "a\nb");
        xassert_eqq(Text::merge_whitespace("a  \n  ", " \n b"), "a\n b");
        xassert_eqq(Text::merge_whitespace("a\n", "b"), "a\nb");
        xassert_eqq(Text::merge_whitespace("a\n", "   b"), "a\n   b");
        xassert_eqq(Text::merge_whitespace("a\n\n", "\nb"), "a\n\nb");
        xassert_eqq(Text::merge_whitespace("a\n", "\n\nb"), "a\n\nb");
        xassert_eqq(Text::merge_whitespace("a\n", "\n   b"), "a\n   b");
    }

    #[RequirePhp("8.5")]
    function test_merge_whitespace_long() {
        // whitespace that remains in the result is not rescanned on every call
        $sp = str_repeat(" ", 100000);
        $time0 = microtime(true);
        $a = "a{$sp}";
        for ($i = 0; $i !== 2000; ++$i) {
            $a = Text::merge_whitespace($a, "");
        }
        xassert_eqq($a, "a{$sp}");
        for ($i = 0; $i !== 2000; ++$i) {
            $a = Text::merge_whitespace("a", $sp);
        }
        xassert_eqq($a, "a{$sp}");
        xassert_lt(microtime(true) - $time0, 2.0);
    }

    function test_search_word_unquote() {
        xassert_eqq(SearchWord::unquote("abc"), "abc");
        xassert_eqq(SearchWord::unquote("\"abc"), "abc");
        xassert_eqq(SearchWord::unquote("abc\""), "abc\"");
        xassert_eqq(SearchWord::unquote("\"abc\""), "abc");
        xassert_eqq(SearchWord::unquote("“abc\""), "abc");
        xassert_eqq(SearchWord::unquote("”abc\""), "abc");
        xassert_eqq(SearchWord::unquote("“abc”"), "abc");
        xassert_eqq(SearchWord::unquote("\"abc”"), "abc");
        xassert_eqq(SearchWord::unquote("\"abc“"), "abc");
        xassert_eqq(SearchWord::unquote("\"abc\\\"def\""), "abc\"def");
        xassert_eqq(SearchWord::quote("abc\"def"), "\"abc\\\"def\"");
        xassert_eqq(SearchWord::quote("abcdef\\"), "\"abcdef\\\\\"");
        xassert_eqq(SearchWord::quote("abcdef\\\""), "\"abcdef\\\"\"");
    }

    function test_view_option_schema() {
        $sort_schema = "asc,ascending,up|desc,descending,down|forward|reverse";
        xassert_eqq(ViewOptionType::parse_enum("ascending", $sort_schema), "asc");
        xassert_eqq(ViewOptionType::parse_enum("asc", $sort_schema), "asc");
        xassert_eqq(ViewOptionType::parse_enum("descending", $sort_schema), "desc");
        xassert_eqq(ViewOptionType::parse_enum("forward", $sort_schema), "forward");
        xassert_eqq(ViewOptionType::parse_enum("reverse", $sort_schema), "reverse");
        xassert_eqq(ViewOptionType::parse_enum("fart", $sort_schema), null);
        xassert_eqq(ViewOptionType::parse_enum("asc,ascending", $sort_schema), null);

        $vos = new ViewOptionSchema;
        xassert_eqq($vos->define_check("display=row|col,column"), true);
        xassert_eqq($vos->define_check((object) ["name" => "sort", "enum" => $sort_schema, "lifted" => true]), true);
        xassert_eqq($vos->define_check((object) ["name" => "test", "enum" => "all,yes|none,no|some"]), true);
        xassert_eqq($vos->define_check("fart$^"), true);
        xassert_eqq($vos->define_check(null), false);

        xassert_eqq($vos->validate("display", "row"), ["display", "row"]);
        xassert_eqq($vos->validate("display", "col"), ["display", "col"]);
        xassert_eqq($vos->validate("display", "column"), ["display", "col"]);
        xassert_eqq($vos->validate("display", true), null);
        xassert_eqq($vos->validate("sort", "up"), ["sort", "asc"]);
        xassert_eqq($vos->validate("up", true), ["sort", "asc"]);
        xassert_eqq($vos->validate("shit", true), ["fart", "shit"]);
        xassert_eqq($vos->validate("test", true), ["test", "all"]);
        xassert_eqq($vos->validate("test", false), ["test", "none"]);
        xassert_eqq($vos->validate("test", "yes"), ["test", "all"]);

        $vos = new ViewOptionSchema;
        $vos->define("display=row|col,column^");
        $vos->define("sort={$sort_schema}^");
        xassert_eqq($vos->validate("reverse", true), ["sort", "reverse"]);

        // extensible enum: `$` accepts arbitrary values, but does not lift
        $dt_schema = "final|paper,submission|\$";
        xassert_eqq(ViewOptionType::parse_enum("final", $dt_schema), "final");
        xassert_eqq(ViewOptionType::parse_enum("submission", $dt_schema), "paper");
        xassert_eqq(ViewOptionType::parse_enum("thingie", $dt_schema), "thingie");
        xassert_eqq(ViewOptionType::parse_enum("thingie", $dt_schema, true), null);
        xassert_eqq(ViewOptionType::parse_enum("thingie", "final|paper"), null);

        $vos = new ViewOptionSchema;
        xassert_eqq($vos->define_check("dt=final|paper,submission|\$^"), true);
        xassert_eqq($vos->validate("dt", "final"), ["dt", "final"]);
        xassert_eqq($vos->validate("dt", "paper"), ["dt", "paper"]);
        xassert_eqq($vos->validate("dt", "submission"), ["dt", "paper"]);
        xassert_eqq($vos->validate("dt", "thingie"), ["dt", "thingie"]);
        xassert_eqq($vos->validate("final", true), ["dt", "final"]);
        xassert_eqq($vos->validate("submission", true), ["dt", "paper"]);
        xassert_eqq($vos->validate("thingie", true), null);

        $dtx = ViewOptionType::make("dt=final|paper,submission|\$^")->unparse_export();
        xassert_eqq($dtx["enum"], ["final", "paper"]);
        xassert_eqq($dtx["extensible"] ?? null, true);
    }

    function test_utf16_incomplete_suffix_length() {
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xFF\xFF", false), 0);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("", false), 0);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xFF", false), 1);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xD8\xDC", false), 2);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xD8\xDC\xDC", false), 3);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xD8\xDC\xDC\xDC", false), 0);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xD8\xDC", true), 0);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xD8\xDC\xDC", true), 1);
        xassert_eqq(UnicodeHelper::utf16_incomplete_suffix_length("\xD8\xDC\xDC\xD8", true), 2);
    }

    function one_test_convert_to_utf8($s, $expect) {
        xassert_eqq(convert_to_utf8($s), $expect);

        $stream = fopen("php://memory", "rb+");
        fwrite($stream, $s);
        rewind($stream);
        UTF8ConversionFilter::append($stream);
        xassert_eqq(stream_get_contents($stream), $expect);
    }

    function one_test_streaming_convert_to_utf8($ss, $expect) {
        $cmd = "";
        foreach ($ss as $i => $s) {
            if ($i > 0) {
                $cmd .= "; sleep 0.001; ";
            }
            $arg = "";
            foreach (str_split($s) as $ch) {
                $arg .= sprintf("\\%03o", ord($ch));
            }
            $cmd .= "printf " . escapeshellarg($arg);
        }
        $xcmd = "/bin/sh -c " . escapeshellarg($cmd);
        $p = proc_open($xcmd, [["file", "/dev/null", "rb"], ["pipe", "w"]], $pipes);
        UTF8ConversionFilter::append($pipes[1]);
        xassert_eqq(stream_get_contents($pipes[1]), $expect);
        proc_close($p);
    }

    function test_convert_to_utf8() {
        $this->one_test_convert_to_utf8("\xEF\xBB\xBFHello", "Hello");
        $this->one_test_convert_to_utf8("\xFE\xFF\x00H\x00e\x00l\x00l\x00o", "Hello");
        $this->one_test_convert_to_utf8("\xFF\xFEH\x00e\x00l\x00l\x00o\x00", "Hello");
        $this->one_test_convert_to_utf8("\x00H\x00e\x00l\x00l\x00o", "Hello");
        $this->one_test_convert_to_utf8("H\x00e\x00l\x00l\x00o\x00", "Hello");
        $this->one_test_convert_to_utf8("\xFF\xFE\x3D\xD8\x00\xDE", "\xF0\x9F\x98\x80");
        $this->one_test_convert_to_utf8("\xFE\xFF\xD8\x3D\xDE\x00", "\xF0\x9F\x98\x80");
        $this->one_test_convert_to_utf8("\xC2llo!", "Âllo!");
    }

    function test_streaming_convert_to_utf8() {
        $spread = str_repeat("a", 128);
        $spread_half = str_repeat("a", 64);
        $spread_le = str_repeat("a\x00", 64);
        $spread_be = str_repeat("\x00a", 64);
        $this->one_test_streaming_convert_to_utf8(
            ["\xEF\xBB\xBFHello"],
            "Hello"
        );
        $this->one_test_streaming_convert_to_utf8(
            ["\xEF", "\xBB", "\xBFHello"],
            "Hello"
        );
        $this->one_test_streaming_convert_to_utf8(
            ["\xFF\xFE", $spread_le, "H", "\x00e", "\x00l", "\x00l\x00o", "\x00"],
            $spread_half . "Hello"
        );
        $this->one_test_streaming_convert_to_utf8(
            ["\xFE\xFF", $spread_be, "\x00", "H\x00e", "\x00l\x00l", "\x00o"],
            $spread_half . "Hello"
        );
    }

    function test_hash_analysis() {
        $ha = HashAnalysis::make_partial("abcdef");
        xassert(!$ha->partial());
        $ha = HashAnalysis::make_partial("sha2-01ABCDEF");
        xassert($ha->partial());
        xassert(!$ha->complete());
        xassert_eqq($ha->algorithm(), "sha256");
        $ha = HashAnalysis::make_partial("sha2-01ABCDEF01ABCDEF01ABCDEF01ABCDEF01ABCDEF01ABCDEF01ABCDEF01ABCDEF");
        xassert($ha->partial());
        xassert($ha->complete());
        xassert_eqq($ha->algorithm(), "sha256");
    }

    function test_header_set() {
        $hs = new HeaderSet;
        xassert_eqq(count($hs), 0);
        xassert(!$hs->has("Content-Length"));

        $hs->set("Content-Length: 100");
        xassert($hs->has("content-Length"));
        xassert_eqq($hs->get("content-length"), "100");
        xassert_eqq($hs->get_all("content-length"), ["100"]);
        xassert_eqq($hs->get("x-content-length"), null);
        xassert_eqq($hs->get_all("x-content-length"), []);
        $l1 = iterator_to_array($hs);
        xassert_eqq($l1, ["Content-Length: 100"]);
        $l2 = iterator_to_array($hs->by_name());
        xassert_eqq($l2, ["Content-Length" => "100"]);
        xassert_eqq($hs->count(), 1);

        $hs->set("content-length: 1000", false);
        xassert_eqq($hs->get("content-length"), "100");
        xassert_eqq($hs->get_all("content-length"), ["100", "1000"]);
        $l1 = iterator_to_array($hs);
        xassert_eqq($l1, ["Content-Length: 100", "content-length: 1000"]);
        $l = [];
        foreach ($hs->by_name() as $n => $v) {
            $l[] = "{$n}/{$v}";
        }
        xassert_eqq($l, ["Content-Length/100", "content-length/1000"]);
        xassert_eqq(count($hs), 2);

        $hs->set("content-length: 10");
        xassert_eqq($hs->get("content-length"), "10");
        xassert_eqq($hs->get_all("content-length"), ["10"]);
        xassert_eqq(count($hs), 1);
    }

    /** `emojiregex` in `scripts/script.js` runs in the browser on every
     * displayed comment. It must not backtrack catastrophically. This test
     * requires Node. */
    function test_emoji_only_regex() {
        exec("command -v node 2>/dev/null", $node);
        if (empty($node)) {
            return;
        }
        $grin = "\u{1F600}";
        $ri = "\u{1F1FA}";
        $flag = "\u{1F1FA}\u{1F1F8}";
        $thumb = "\u{1F44D}\u{1F3FB}";
        $tests = [
            ["", true],
            ["  ", true],
            [$grin, true],
            [" {$grin}", true],
            ["{$grin}{$flag}{$thumb}", true],
            ["1\u{FE0F}\u{20E3}#\u{FE0F}\u{20E3}", true],
            ["\u{2764}\u{FE0F}", true],
            ["\u{2764}", false],
            ["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", true],
            ["\u{1F44D}\u{1F3FB}\u{200D}\u{1F469}", true],
            ["\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}", true],
            [str_repeat($grin, 10), true],
            ["{$grin} {$flag}\t{$thumb} ", true],
            ["{$grin} {$grin} {$grin} {$grin}", false],
            [" {$grin} {$grin} {$grin}", false],
            ["{$grin}\n{$grin}", false],
            ["ok {$grin}", false],
            ["{$grin} ok", false],
            ["1", false],
            ["\u{200D}", false],
            // inputs that once backtracked catastrophically
            [str_repeat($ri, 41), true],
            [str_repeat($ri, 40) . "x", false],
            [str_repeat($flag, 20) . " great paper", false],
            [str_repeat($thumb, 40) . "x", false],
            [str_repeat($grin, 2000) . "x", false],
            [str_repeat("{$grin} ", 2000) . "x", false]
        ];
        $js = <<<'EOF'
const fs = require("fs"), vm = require("vm"),
    m = /^\s*emojiregex = (\/.*\/),$/m.exec(fs.readFileSync(process.argv[1], "utf8")),
    re = vm.runInNewContext(m[1]);
console.log(JSON.stringify(JSON.parse(process.argv[2]).map(s => {
    try {
        return vm.runInNewContext("re.test(s)", {re, s}, {timeout: 1000});
    } catch (err) {
        return err.message;
    }
})));
EOF;
        exec(escapeshellarg($node[0]) . " -e " . escapeshellarg($js) . " -- "
             . escapeshellarg(SiteLoader::resolve("scripts/script.js")) . " "
             . escapeshellarg(json_encode(array_column($tests, 0))), $out);
        $result = json_decode(join("", $out));
        foreach ($tests as $i => $t) {
            xassert_eqq($result[$i] ?? null, $t[1], "emojiregex test {$i}");
        }
    }

    function finalize() {
        $this->conf->set_opt("timezone", "America/New_York");
        date_default_timezone_set("America/New_York");
    }
}
