<?php
// t_tags.php -- HotCRP tests
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class Tags_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_varghese;
    /** @var Contact
     * @readonly */
    public $u_floyd;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_varghese = $conf->checked_user_by_email("varghese@ccrc.wustl.edu");
        $this->u_floyd = $conf->checked_user_by_email("floyd@ee.lbl.gov");

        $this->conf->qe("delete from PaperTag where tag='fart' or tag='chairtest' or tag=':poop:' or tag='chairtest1'");
        $this->conf->qe("insert into PaperTag (paperId, tag, tagIndex) values (1,'fart',4), (2,'fart',5), (3,'fart',6), (4,'fart',10), (5,'fart',9), (6,'fart',7), (7,'fart',11), (8,'fart',4.5)");
    }

    function test_mutual_automatic_search() {
        xassert_search_all($this->u_chair, "#up", "");
        xassert_search_all($this->u_chair, "#withdrawn", "");
        xassert_search_all($this->u_chair, "tcpanaly", "15");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "up", "search": "!#withdrawn AND tcpanaly"},
                {"tag": "withdrawn", "search": "status:withdrawn"}
            ]
        }');
        xassert($sv->execute());

        xassert_search_all($this->u_chair, "#up", "15");
        xassert_search_all($this->u_chair, "#withdrawn", "");

        xassert_assign($this->u_chair, "paper,action,notify\n15,withdraw,no\n");

        $p15 = $this->conf->checked_paper_by_id(15);
        xassert_gt($p15->timeWithdrawn, 0);

        xassert_search_all($this->u_chair, "#up", "");
        xassert_search_all($this->u_chair, "#withdrawn", "15");

        xassert_assign($this->u_chair, "paper,action,notify\n15,revive,no\n");

        xassert_search_all($this->u_chair, "#up", "15");
        xassert_search_all($this->u_chair, "#withdrawn", "");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "up", "delete": true},
                {"tag": "withdrawn", "delete": true}
            ]
        }');
        xassert($sv->execute());

        xassert_search_all($this->u_chair, "#up", "");
        xassert_search_all($this->u_chair, "#withdrawn", "");
    }

    function test_mutual_valued_automatic_search() {
        xassert_search_all($this->u_chair, "#nau", "");
        xassert_search_all($this->u_chair, "#lotsau", "");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "nau", "search": "all", "value": "au"},
                {"tag": "lotsau", "search": "#nau>3"}
            ]
        }');
        xassert($sv->execute());

        xassert_search_all($this->u_chair, "#nau 1-10 sort:id", "1 2 3 4 5 6 7 8 9 10");
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("nau"), 4.0);
        xassert_search_all($this->u_chair, "#lotsau 1-10 sort:id", "1 2 4 6 10");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "nau", "delete": true},
                {"tag": "lotsau", "delete": true}
            ]
        }');
        xassert($sv->execute());

        xassert_search_all($this->u_chair, "#nau", "");
        xassert_search_all($this->u_chair, "#lotsau", "");
    }

    function test_automatic_tag_formula_references() {
        $conf = $this->conf;
        // a value formula may use another automatic tag's value
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "nau", "search": "all", "value": "au"},
                {"tag": "nau1", "search": "all", "value": "#nau + 1"}
            ]
        }');
        xassert($sv->execute());
        xassert_eqq($conf->checked_paper_by_id(1)->tag_value("nau"), 4.0);
        xassert_eqq($conf->checked_paper_by_id(1)->tag_value("nau1"), 5.0);

        // but not its own
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [{"tag": "nau1", "search": "all", "value": "#nau1 + 1"}]
        }');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "Automatic tag #nau1 refers to itself");

        // nor may its search depend on its own value through a formula
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [{"tag": "nau1", "search": "formula:(#nau1 > 0)", "value": "1"}]
        }');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "Automatic tag #nau1 refers to itself");

        // nor may its search depend on a value that depends on its own value
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "nau", "search": "#nau1>0", "value": "1"},
                {"tag": "nau1", "search": "all", "value": "#nau + 1"}
            ]
        }');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "refers to itself");

        // nor may two value formulas depend on each other
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "nau", "search": "all", "value": "#nau1 + 1"},
                {"tag": "nau1", "search": "all", "value": "#nau + 1"}
            ]
        }');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "refers to itself");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [{"tag": "nau", "delete": true}, {"tag": "nau1", "delete": true}]
        }');
        xassert($sv->execute());
        xassert_search_all($this->u_chair, "#nau", "");
        xassert_search_all($this->u_chair, "#nau1", "");
    }

    function test_automatic_tag_formula_reference_paper_fields() {
        // a formula may refer to an automatic tag whose search reads paper
        // fields, such as the title, that search rows load only on request
        xassert_search_all($this->u_chair, "ti:scalable sort:id", "1 4 17 22");
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "tisc", "search": "ti:scalable"},
                {"tag": "tiscf", "search": "formula:(#tisc)"},
                {"tag": "tiscnf", "search": "1-10 formula:(!#tisc)"},
                {"tag": "tiscv", "search": "1-10", "value": "#tisc ? 2 : 1"},
                {"tag": "tiscvs", "search": "1-10 #tiscv<2"},
                {"tag": "tiscff", "search": "formula:(#tiscf && count(conflict)<100)"}
            ]
        }');
        xassert($sv->execute());
        $check = function () {
            xassert_search_all($this->u_chair, "#tisc sort:id", "1 4 17 22");
            xassert_search_all($this->u_chair, "#tiscf sort:id", "1 4 17 22");
            xassert_search_all($this->u_chair, "#tiscnf sort:id", "2 3 5 6 7 8 9 10");
            xassert_search_all($this->u_chair, "#tiscv#2 sort:id", "1 4");
            xassert_search_all($this->u_chair, "#tiscvs sort:id", "2 3 5 6 7 8 9 10");
            xassert_search_all($this->u_chair, "#tiscff sort:id", "1 4 17 22");
        };

        // complete and per-paper updates agree
        $this->conf->update_automatic_tags();
        $check();
        $this->conf->update_automatic_tags(range(1, 25));
        $check();

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "tisc", "delete": true}, {"tag": "tiscf", "delete": true},
                {"tag": "tiscnf", "delete": true}, {"tag": "tiscv", "delete": true},
                {"tag": "tiscvs", "delete": true}, {"tag": "tiscff", "delete": true}
            ]
        }');
        xassert($sv->execute());
        xassert_search_all($this->u_chair, "#tisc OR #tiscf OR #tiscnf OR #tiscv OR #tiscvs OR #tiscff", "");
    }

    function test_automatic_tag_search_references() {
        // a search that refers to an automatic tag must not change that
        // tag's own search
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "pna", "search": "1-10"},
                {"tag": "pnb", "search": "#pna OR 15"},
                {"tag": "pnc", "search": "#pna 21"},
                {"tag": "pnd", "search": "(#pna) OR 22"},
                {"tag": "pne", "search": "(#pna OR 23) AND (#pna OR 24)"},
                {"tag": "pnf", "search": "#pna OR ti:zzzz OR 25"},
                {"tag": "cna", "search": "ti:zzzz OR conflict:mgbaker"},
                {"tag": "cnb", "search": "#cna OR conflict:mjh"}
            ]
        }');
        xassert($sv->execute());
        xassert_search_all($this->u_chair, "#pna sort:id", "1 2 3 4 5 6 7 8 9 10");
        xassert_search_all($this->u_chair, "#pnb sort:id", "1 2 3 4 5 6 7 8 9 10 15");
        xassert_search_all($this->u_chair, "#pnc sort:id", "1 2 3 4 5 6 7 8 9 10 21");
        xassert_search_all($this->u_chair, "#pnd sort:id", "1 2 3 4 5 6 7 8 9 10 22");
        xassert_search_all($this->u_chair, "#pne sort:id", "1 2 3 4 5 6 7 8 9 10");
        xassert_search_all($this->u_chair, "#pnf sort:id", "1 2 3 4 5 6 7 8 9 10 25");
        xassert_search_all($this->u_chair, "#cna sort:id", "3 18");
        xassert_search_all($this->u_chair, "#cnb sort:id", "1 3 17 18 27 28");

        // partial updates use each tag's cached search
        $this->conf->update_automatic_tags(range(1, 30));
        xassert_search_all($this->u_chair, "#pna sort:id", "1 2 3 4 5 6 7 8 9 10");
        xassert_search_all($this->u_chair, "#pnb sort:id", "1 2 3 4 5 6 7 8 9 10 15");
        xassert_search_all($this->u_chair, "#pnc sort:id", "1 2 3 4 5 6 7 8 9 10 21");
        xassert_search_all($this->u_chair, "#pnd sort:id", "1 2 3 4 5 6 7 8 9 10 22");
        xassert_search_all($this->u_chair, "#pne sort:id", "1 2 3 4 5 6 7 8 9 10");
        xassert_search_all($this->u_chair, "#pnf sort:id", "1 2 3 4 5 6 7 8 9 10 25");
        xassert_search_all($this->u_chair, "#cna sort:id", "3 18");
        xassert_search_all($this->u_chair, "#cnb sort:id", "1 3 17 18 27 28");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "automatic_tag": [
                {"tag": "pna", "delete": true}, {"tag": "pnb", "delete": true},
                {"tag": "pnc", "delete": true}, {"tag": "pnd", "delete": true},
                {"tag": "pne", "delete": true}, {"tag": "pnf", "delete": true},
                {"tag": "cna", "delete": true}, {"tag": "cnb", "delete": true}
            ]
        }');
        xassert($sv->execute());
        xassert_search_all($this->u_chair, "#pna", "");
    }

    function test_tag_patterns() {
        $sv = new SettingValues($this->u_chair);
        xassert_eqq($sv->oldv("tag_readonly"), "accept pcpaper reject");
        xassert_eqq($sv->oldv("tag_admin_open"), "");
        $sv->add_json_string('{
            "tag_readonly": "t*",
            "tag_hidden": "top",
            "tag_sitewide": "t*"
        }');
        xassert($sv->execute());

        $ti = $this->conf->tags()->find("tan");
        xassert($ti->is(TagInfo::TF_READONLY));
        xassert(!$ti->is(TagInfo::TF_HIDDEN));
        xassert($ti->is(TagInfo::TF_ADMIN_PUBLIC));
        $ti = $this->conf->tags()->find("top");
        xassert($ti->is(TagInfo::TF_READONLY));
        xassert($ti->is(TagInfo::TF_HIDDEN));
        xassert($ti->is(TagInfo::TF_ADMIN_PUBLIC));
        $ti = $this->conf->tags()->find("tan");
        xassert($ti->is(TagInfo::TF_READONLY));
        xassert(!$ti->is(TagInfo::TF_HIDDEN));
        xassert($ti->is(TagInfo::TF_ADMIN_PUBLIC));

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "tag_readonly": "accept pcpaper reject",
            "tag_sitewide": ""
        }');
        xassert($sv->execute());
    }

    function test_wildcard_tag_search() {
        $tags = [];
        for ($i = 0; $i !== 20; ++$i) {
            $tags[] = "~" . str_repeat("a", 60) . "bc" . sprintf("%02d", $i);
        }
        xassert_assign($this->u_chair, "paper,tag\n1," . join(" ", $tags) . "\n");
        xassert_assign($this->u_chair, "paper,tag\n2,~xab ~xbxc\n");
        try {
            // results
            xassert_search($this->u_chair, "#~a*b*c*0*7", [1]);
            xassert_search($this->u_chair, "#~a*c19", [1]);
            xassert_search($this->u_chair, "#~a*c2", []);
            xassert_search($this->u_chair, "#~x*b", [2]);
            xassert_search($this->u_chair, "#~x*c", [2]);
            xassert_search($this->u_chair, "#~x*a", []);
            xassert_search($this->u_chair, "#~*b*c", [2]);
            xassert_search($this->u_chair, "#~*b*c*", [1, 2]);
            xassert_search($this->u_chair, "#~x*", [2]);
            xassert_search($this->u_chair, "#~a_*", []);
            xassert_search($this->u_chair, "#chair~a*b*c*0*7", [1]);
            xassert_search($this->u_chair, "#*~a*b*c*0*7", [1]);

            // near misses do not backtrack, in SQL or in PHP
            $t0 = microtime(true);
            xassert_search($this->u_chair, "#~a*a*a*a*a*a*b", []);
            xassert_eqq(count(search_json($this->u_chair, "-#~a*a*a*a*a*a*a*b")),
                        count(search_json($this->u_chair, "all")));
            xassert_lt(microtime(true) - $t0, 1.0);
        } finally {
            xassert_assign($this->u_chair, "paper,action,tag\n1,cleartag," . join(" ", $tags) . "\n2,cleartag,~xab ~xbxc\n");
        }
    }

    function test_tag_pattern_styles() {
        $old = $this->conf->setting_data("tag_color");
        $qtag = str_repeat("q", 75) . "y";
        try {
            $this->conf->save_refresh_setting("tag_color", 1, "a*b=red q*q*q*q*q*q*q*q*q*q*q*z=blue");
            $tags = $this->conf->tags();
            $styled = function ($tag) use ($tags) {
                return !empty($tags->find($tag)->styles ?? null);
            };
            foreach (["abb" => true, "ab" => true, "axbxb" => true, "abc" => false, "ba" => false] as $tag => $match) {
                xassert_eqq($styled($tag), $match, $tag);
                xassert_eqq($tags->color_classes(" x#1 {$tag}#2 y#3") === "tag-red tagbg", $match, $tag);
            }
            xassert_eqq($tags->color_classes("abb"), "tag-red tagbg");
            xassert_eqq($tags->color_classes(" 7~abb#1"), "tag-red tagbg");

            $t0 = microtime(true);
            for ($i = 0; $i !== 200; ++$i) {
                xassert(!$styled($qtag . $i));
                xassert_eqq($tags->color_classes(" {$qtag}{$i}#1 {$qtag}x#2"), "");
            }
            xassert_lt(microtime(true) - $t0, 1.0);
        } finally {
            $this->conf->save_refresh_setting("tag_color", $old === null ? null : 1, $old);
        }
    }

    function test_dynamic_style_names() {
        // font names use tag characters other than `*`; weights are words
        // or numbers
        $tags = $this->conf->tags();
        foreach (["font-comic_sans_ms", "font-serif", "font-ui-monospace",
                  "font-m+_1p", "font-a.b", "font-a@b:c/d",
                  "weight-600", "weight-bold"] as $s) {
            $ks = $tags->known_style($s);
            xassert_eqq($ks ? $ks->style : null, $s);
        }
        $bad = "font-x\"><script>alert(document.domain)</script>";
        foreach ([$bad, "weight-x\"><script>alert(1)</script>",
                  "font-", "weight-", "font-a;b", "font-a*b", "font-a{b}", "font-a?", "font-a!",
                  "font-a\\b", "weight-6x0", "weight-6;color:red"] as $s) {
            xassert_eqq($tags->known_style($s), null, $s);
        }

        $old = $this->conf->setting_data("tag_color");
        try {
            // the settings page refuses bad names
            $sv = SettingValues::make_request($this->u_chair, [
                "has_tag_style" => 1,
                "tag_style/1/style" => $bad,
                "tag_style/1/tags" => "nicefont"
            ]);
            xassert(!$sv->execute());
            xassert_str_contains($sv->full_feedback_text(), "Unknown tag style");
            xassert_eqq($this->conf->setting_data("tag_color"), $old);

            // stored bad names are ignored
            $this->conf->save_refresh_setting("tag_color", 1, "nicefont={$bad} goodfont=font-comic_sans_ms");
            $tags = $this->conf->tags();
            xassert_eqq($tags->color_classes("nicefont"), "");
            xassert_eqq($tags->color_classes("goodfont"), "tag-font-comic_sans_ms");
        } finally {
            $this->conf->save_refresh_setting("tag_color", $old === null ? null : 1, $old);
        }
    }

    function test_implicit_tag_patterns() {
        $ti = $this->conf->tags()->find("~~fxxxk");
        xassert($ti && $ti->is(TagInfo::TF_CHAIR_HIDDEN));
    }

    function test_assign_delete_create() {
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert(!$p1->has_tag("testtag"));

        // set
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        // clear
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#clear\n");
        $p1->load_tags();
        xassert(!$p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), null);

        // set with value
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#2\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 2.0);

        // set without value when value exists
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 2.0);

        // set -> clear -> set resets value
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag\ntag,1,testtag#unset\ntag,1,testtag\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        // clear -> set
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#clear\ntag,1,testtag\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        // test #some value
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#2\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 2.0);

        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#clear\ntag,1,testtag#some\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 2.0);

        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#clear\n");
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#some\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#3\ntag,1,testtag#some\n");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 3.0);

        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag#clear\n");
    }

    function test_search_value_ranges() {
        xassert_assign($this->u_chair, "paper,tag\n1,rangetest#1\n2,rangetest#1.5\n3,rangetest#2\n4,rangetest#5\n5,rangetest#-1\n");
        xassert_search($this->u_chair, "#rangetest#1..2", "1 2 3");
        xassert_search($this->u_chair, "#rangetest#1...2", "1 2 3");
        xassert_search($this->u_chair, "#rangetest#1.-2", "1 2 3");
        xassert_search($this->u_chair, "#rangetest#1.5-5", "2 3 4");
        xassert_search($this->u_chair, "#rangetest#1.5..", "2 3 4");
        xassert_search($this->u_chair, "#rangetest#.5..1.5", "1 2");
        xassert_search($this->u_chair, "#rangetest=-1..1", "5 1");
        xassert_assign($this->u_chair, "paper,tag\n1,rangetest#clear\n2,rangetest#clear\n3,rangetest#clear\n4,rangetest#clear\n5,rangetest#clear\n");
        xassert_search($this->u_chair, "#rangetest", "");
    }

    function test_assign_override_conflicts() {
        xassert_search($this->u_chair, "conf:me", "");

        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,testtag");
        $p1->load_tags();
        xassert($p1->has_tag("testtag"));
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        $this->conf->qe("insert into PaperConflict set paperId=1, contactId=?, conflictType=?", $this->u_chair->contactId, Conflict::CT_DEFAULT);
        xassert_search($this->u_chair, "conf:me", "1");

        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("action,paper,tag\ntag,1,testtag");
        xassert(!$aset->execute());
        xassert_str_contains($aset->full_feedback_text(), "You have a conflict");

        $p1->load_tags();
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        $aset = new AssignmentSet($this->u_chair);
        $aset->set_override_conflicts(true);
        $aset->parse("action,paper,tag\ntag,1,testtag");
        xassert($aset->execute());
        xassert_eqq($aset->full_feedback_text(), "");

        $p1->load_tags();
        xassert_eqq($p1->tag_value("testtag"), 0.0);

        $this->conf->qe("delete from PaperConflict where paperId=1 and contactId=?", $this->u_chair->contactId);
        $this->conf->qe("delete from PaperTag where paperId=1 and tag='testtag'");
    }

    function test_tag_anno() {
        $v = [];
        foreach ([0, 10, 10, 10, 30, 31, 32, 50] as $i => $n) {
            $v[] = ["t", $i + 1, $n, "H" . ($i + 1)];
        }
        $this->conf->qe("insert into PaperTagAnno (tag,annoId,tagIndex,heading) values ?v", $v);

        $dt = $this->conf->tags()->ensure("t");
        $dt->invalidate_order_anno();
        xassert($dt->has_order_anno());

        $sv = [[-1, null], [0, 1], [1, 1], [10, 4], [10, 4], [12, 4], [30, 5],
               [31, 6], [32, 7], [33, 7], [49, 7], [50, 8], [60, 8]];
        foreach ($sv as $m) {
            xassert_eqq($dt->order_anno_search($m[0])->annoId ?? null, $m[1]);
        }
        $svmax = count($sv) - 1;
        for ($i = 0; $i !== 8000; ++$i) {
            $m = $sv[mt_rand(0, $svmax)];
            xassert_eqq($dt->order_anno_search($m[0])->annoId ?? null, $m[1]);
        }

        $this->conf->qe("delete from PaperTagAnno where tag='t'");
    }

    function test_copy_tag_anno() {
        $v = [];
        foreach ([0, 10, 10, 10, 30, 31, 32, 50] as $i => $n) {
            $v[] = ["t", $i + 1, $n, "H" . ($i + 1)];
        }
        $this->conf->qe("insert into PaperTagAnno (tag,annoId,tagIndex,heading) values ?v", $v);

        $dt = $this->conf->tags()->ensure("t");
        $dtt = $this->conf->tags()->ensure("tt");

        $dt->invalidate_order_anno();
        xassert($dt->has_order_anno());
        $dtt->invalidate_order_anno();
        xassert(!$dtt->has_order_anno());

        xassert_assign($this->u_chair, "action,paper,tag,new_tag,tag_anno\ncopytag,all,t,tt,true\n");

        $dt->invalidate_order_anno();
        xassert($dt->has_order_anno());
        $dtt->invalidate_order_anno();
        xassert($dtt->has_order_anno());

        $sv = [[-1, null], [0, 1], [1, 1], [10, 4], [10, 4], [12, 4], [30, 5],
               [31, 6], [32, 7], [33, 7], [49, 7], [50, 8], [60, 8]];
        foreach ($sv as $m) {
            xassert_eqq($dt->order_anno_search($m[0])->annoId ?? null, $m[1]);
            xassert_eqq($dtt->order_anno_search($m[0])->annoId ?? null, $m[1]);
        }

        xassert_assign($this->u_chair, "action,paper,tag,new_tag,tag_anno\nmovetag,#tt,tt,tu,true\n");

        $dtu = $this->conf->tags()->ensure("tu");
        $dt->invalidate_order_anno();
        xassert($dt->has_order_anno());
        $dtt->invalidate_order_anno();
        xassert(!$dtt->has_order_anno());
        $dtu->invalidate_order_anno();
        xassert($dtu->has_order_anno());

        $sv = [[-1, null], [0, 1], [1, 1], [10, 4], [10, 4], [12, 4], [30, 5],
               [31, 6], [32, 7], [33, 7], [49, 7], [50, 8], [60, 8]];
        foreach ($sv as $m) {
            xassert_eqq($dt->order_anno_search($m[0])->annoId ?? null, $m[1]);
            xassert_eqq($dtu->order_anno_search($m[0])->annoId ?? null, $m[1]);
        }

        $this->conf->qe("delete from PaperTagAnno where tag in ('t','tt','tu')");
    }

    // Order annotations carry chair-authored prose (legends) and scheduling
    // metadata (session title, time, location, session chair). `GET /taganno`
    // must not hand them to a caller who cannot view the tag they annotate.

    /** Install one annotation on $tag and return the API response as JSON text.
     * @param string $tag
     * @return string */
    private function taganno_probe($tag, Contact $user) {
        $this->conf->qe("delete from PaperTagAnno where tag=?", $tag);
        $this->conf->qe("insert into PaperTagAnno (tag,annoId,tagIndex,heading,infoJson) values (?,1,10,?,?)",
            $tag, "SECRET LEGEND", "{\"session_chair\":\"SECRET CHAIR\"}");
        $this->conf->tags()->ensure($tag)->invalidate_order_anno();
        $jr = call_api_result("taganno", $user, TestQreq::get(["tag" => $tag]));
        return json_encode($jr->content);
    }

    function test_taganno_api_hides_tags_from_nonpc() {
        // van authors #1 but is not on the PC, so no tag is visible to him
        $u_author = $this->conf->checked_user_by_email("van@ee.lbl.gov");
        xassert(!$u_author->isPC);
        xassert(!$u_author->can_view_tags(null));
        xassert(!$u_author->can_view_tag_somewhere("discuss"));
        $t = $this->taganno_probe("discuss", $u_author);
        xassert_not_str_contains($t, "SECRET LEGEND");
        xassert_not_str_contains($t, "SECRET CHAIR");
        $this->conf->qe("delete from PaperTagAnno where tag='discuss'");
    }

    function test_taganno_api_hides_hidden_tags_from_pc() {
        $this->conf->save_setting("tag_hidden", 1, "secretorder");
        Contact::update_rights();
        $this->conf->invalidate_caches("tags");
        // varghese is a plain PC member: an admin-only tag is not his to read
        xassert(!$this->u_varghese->can_view_hidden_tags());
        xassert(!$this->u_varghese->can_view_tag_somewhere("secretorder"));
        $t = $this->taganno_probe("secretorder", $this->u_varghese);
        xassert_not_str_contains($t, "SECRET LEGEND");
        xassert_not_str_contains($t, "SECRET CHAIR");
        // ...while an administrator still sees them, so a fix must not overreach
        $t = $this->taganno_probe("secretorder", $this->u_chair);
        xassert_str_contains($t, "SECRET LEGEND");
        $this->conf->qe("delete from PaperTagAnno where tag='secretorder'");
        $this->conf->save_setting("tag_hidden", null);
        Contact::update_rights();
        $this->conf->invalidate_caches("tags");
    }

    function test_taganno_api_set_stays_gated() {
        // the write path is already gated; keep it that way
        $u_author = $this->conf->checked_user_by_email("van@ee.lbl.gov");
        $jr = call_api_result("=taganno", $u_author,
            ["tag" => "discuss", "anno" => json_encode([["annoid" => "new", "legend" => "X"]])]);
        xassert_eqq($jr->status, 403);
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperTagAnno where tag='discuss'"), 0);
    }

    function test_next() {
        $root = $this->conf->root_user();
        $p4 = $this->conf->checked_paper_by_id(4);
        xassert(!$this->u_varghese->can_view_tags($p4));
        xassert_search_all($root, "#order", "");

        // create order
        xassert_assign($root, "action,paper,tag\nseqnexttag,1,order\nseqnexttag,2,order\nseqnexttag,3,order\nseqnexttag,4,order\n");
        $p4->load_tags();
        xassert_eqq($p4->tag_value("order"), 4.0);

        // adding to order extends order
        xassert_assign($root, "action,paper,tag\nseqnexttag,5,order\n");
        $p5 = $this->conf->checked_paper_by_id(5);
        xassert_eqq($p5->tag_value("order"), 5.0);

        // `enable_papers` does not limit scope of order search
        $aset = (new AssignmentSet($root))->enable_papers(6);
        xassert_assign($root, "action,paper,tag\nseqnexttag,6,order\n");
        $p6 = $this->conf->checked_paper_by_id(6);
        xassert_eqq($p6->tag_value("order"), 6.0);

        // adding to order with `#seqnext` extends order
        xassert_assign($root, "action,paper,tag\ntag,7,order#seqnext\n");
        $p7 = $this->conf->checked_paper_by_id(7);
        xassert_eqq($p7->tag_value("order"), 7.0);

        // `enable_papers` does not limit scope of order search
        $aset = (new AssignmentSet($root))->enable_papers(6);
        xassert_assign($root, "action,paper,tag\ntag,8,order#seqnext\n");
        $p8 = $this->conf->checked_paper_by_id(8);
        xassert_eqq($p8->tag_value("order"), 8.0);

        // can’t use `nexttag` to peek at your own tag
        xassert_assign($root, "action,paper,tag\ntag,5-,order#clear\n");
        $p8->load_tags();
        xassert_eqq($p8->tag_value("order"), null);
        xassert_assign($this->u_varghese, "action,paper,tag\nseqnexttag,5,order\n");
        $p5->load_tags();
        xassert_eqq($p5->tag_value("order"), 4.0);

        // clearing order resets order
        xassert_assign($root, "action,paper,tag\ntag,7,order#seqnext\n");
        $p7 = $this->conf->checked_paper_by_id(7);
        xassert_eqq($p7->tag_value("order"), 5.0);
    }

    function test_next_alternating_with_direct_tags() {
        // In one assignment file, `seqnexttag` continues after the highest
        // value the order has at that point, including direct `tag` rows
        // above it. (`nexttag` is the same, but leaves random gaps.)
        $root = $this->conf->root_user();
        xassert_search_all($root, "#altorder", "");
        $values = function () use ($root) {
            $v = [];
            foreach ($root->paper_set(["paperId" => [1, 2, 3, 4, 5, 6]]) as $prow) {
                $v[$prow->paperId] = $prow->tag_value("altorder");
            }
            return $v;
        };

        xassert_assign($root, "action,paper,tag
seqnexttag,1,altorder
tag,2,altorder#10
seqnexttag,3,altorder
tag,4,altorder#5
seqnexttag,5,altorder
tag,3,altorder#2
seqnexttag,6,altorder\n");
        xassert_eqq($values(), [1 => 1.0, 2 => 10.0, 3 => 2.0, 4 => 5.0, 5 => 12.0, 6 => 13.0]);

        // a paper's own value is ignored, so the paper at the end stays there
        xassert_assign($root, "action,paper,tag\nseqnexttag,6,altorder\n");
        xassert_eqq($values()[6], 13.0);

        // clearing in the same file lowers the next value
        xassert_assign($root, "action,paper,tag\ntag,6,altorder#clear\nseqnexttag,1,altorder\n");
        $v = $values();
        xassert_eqq($v[6], null);
        xassert_eqq($v[1], 13.0);

        // `nexttag` lands after the maximum, within its largest gap
        xassert_assign($root, "action,paper,tag\ntag,2,altorder#20\nnexttag,4,altorder\n");
        $v4 = $values()[4];
        xassert($v4 >= 21.0 && $v4 <= 24.0);

        xassert_assign($root, "action,paper,tag\ncleartag,all,altorder\n");
        xassert_search_all($root, "#altorder", "");
    }

    function test_next_skips_hidden_papers() {
        // A PC member's #next/#seqnext and checktag must ignore tag values
        // on submissions they cannot view (drafts, withdrawn papers).
        xassert_search_all($this->u_chair, "#nxorder", "");
        $p3 = $this->conf->checked_paper_by_id(3);
        $p3_submitted = $p3->timeSubmitted;
        xassert_gt($p3_submitted, 0);

        // paper 3 becomes a draft, which PC members cannot view
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => 3, "status" => (object) ["submitted" => false]]));
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->timeSubmitted, 0);
        xassert(!$this->u_floyd->can_view_paper($p3));

        // chair places the draft in an order
        xassert_assign($this->u_chair, "action,paper,tag\ntag,3,nxorder#500\n");
        $p3->load_tags();
        xassert_eqq($p3->tag_value("nxorder"), 500.0);

        // `#seqnext` by a PC member must not depend on the hidden value
        $p2 = $this->conf->checked_paper_by_id(2);
        $jr = call_api("=tags", $this->u_floyd, ["addtags" => "nxorder#seqnext"], $p2);
        xassert_eqq($jr->ok, true);
        $p2->load_tags();
        xassert_eqq($p2->tag_value("nxorder"), 1.0);
        xassert_assign($this->u_chair, "action,paper,tag\ntag,2,nxorder#clear\n");

        // nor may `checktag` test it
        xassert_assign($this->u_chair, "action,paper,tag\nchecktag,3,nxorder#500\n");
        xassert_assign_fail($this->u_chair, "action,paper,tag\nchecktag,3,nxorder#499\n");
        xassert_assign_fail($this->u_floyd, "action,paper,tag\nchecktag,3,nxorder#500\n");
        xassert_assign_fail($this->u_floyd, "action,paper,tag\nchecktag,3,nxorder#499\n");

        // same for withdrawn submissions
        xassert($ps->save_paper_json((object) ["id" => 3, "status" => (object) ["submitted" => true]]));
        xassert_assign($this->u_chair, "paper,action,notify\n3,withdraw,no\n");
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_lt($p3->timeSubmitted, 0);
        xassert(!$this->u_floyd->can_view_paper($p3));
        xassert_eqq($p3->tag_value("nxorder"), 500.0);
        xassert_assign($this->u_floyd, "action,paper,tag\nseqnexttag,2,nxorder\n");
        $p2->load_tags();
        xassert_eqq($p2->tag_value("nxorder"), 1.0);
        xassert_assign($this->u_chair, "action,paper,tag\ntag,2,nxorder#clear\n");
        xassert_assign_fail($this->u_floyd, "action,paper,tag\nchecktag,3,nxorder#500\n");

        // but the chair, who can view the paper, extends its order
        xassert_assign($this->u_chair, "action,paper,tag\ntag,2,nxorder#seqnext\n");
        $p2->load_tags();
        xassert_eqq($p2->tag_value("nxorder"), 501.0);

        xassert_assign($this->u_chair, "paper,action,notify\n3,revive,no\n");
        xassert_assign($this->u_chair, "action,paper,tag\ntag,all,nxorder#clear\n");
        xassert_search_all($this->u_chair, "#nxorder", "");
        $this->conf->qe("update Paper set timeSubmitted=? where paperId=3", $p3_submitted);
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->timeSubmitted, $p3_submitted);
        xassert_eqq($p3->timeWithdrawn, 0);
        xassert($this->u_floyd->can_view_paper($p3));
    }

    function test_copy_tag_pattern() {
        $result = $this->conf->qe("select paperId, tagIndex from PaperTag where tag='fart'");
        xassert_search_all($this->u_chair, "#fart", "1 8 2 3 6 5 4 7");
        xassert_search_all($this->u_chair, "#xfart", "");
        xassert_assign($this->u_chair, "action,paper,tag,new_tag\ncopytag,all,*art,x*art\n");
        xassert_search_all($this->u_chair, "#fart", "1 8 2 3 6 5 4 7");
        xassert_search_all($this->u_chair, "#xfart", "1 8 2 3 6 5 4 7");

        xassert_assign($this->u_chair, "action,paper,tag,new_tag\ncopytag,all,11~*,x*\n");

        xassert_assign($this->u_varghese, "action,paper,tag\ntag,5,xnone#0\ntag,10,xfun#1\ntag,10,fun#3\ntag,11,xfun#4\ntag,11,fun#1\ntag,12,xfun#100\n");

        // This assignment would create an invalid tag (`none`) so should fail
        xassert_assign_fail($this->u_varghese, "action,paper,tag,new_tag,tag_value\ncopytag,5 10 11 12,x*,*,max\n");

        // This one succeeds
        xassert_assign($this->u_varghese, "action,paper,tag,new_tag,tag_value\ncopytag,10 11 12,x*,*,max\n");
        $pset = $this->conf->paper_set(["paperId" => [5, 10, 11, 12]]);
        xassert_eqq($pset->cget(5)->tag_value("xnone"), 0.0);
        xassert_eqq($pset->cget(5)->tag_value("none"), null);
        xassert_eqq($pset->cget(10)->tag_value("xfun"), 1.0);
        xassert_eqq($pset->cget(10)->tag_value("fun"), 3.0);
        xassert_eqq($pset->cget(11)->tag_value("xfun"), 4.0);
        xassert_eqq($pset->cget(11)->tag_value("fun"), 4.0);
        xassert_eqq($pset->cget(12)->tag_value("xfun"), 100.0);
        xassert_eqq($pset->cget(12)->tag_value("fun"), 100.0);
    }

    function test_move_private_tags() {
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,1 2 3,~pttest\n");
        xassert_assign($this->u_floyd, "action,paper,tag\ntag,3 4 5,~pttest#1\n");
        $vcid = $this->u_varghese->contactId;
        $fcid = $this->u_floyd->contactId;

        xassert_assign($this->u_chair, "action,paper,tag,new_tag,tag_value\ncopytag,#{$vcid}~*,{$vcid}~*,{$fcid}~*,max\n");
        $pset = $this->conf->paper_set(["paperId" => [1, 2, 3, 4, 5]]);
        xassert_eqq($pset->cget(1)->tag_value("{$vcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(2)->tag_value("{$vcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(3)->tag_value("{$vcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(4)->tag_value("{$vcid}~pttest"), null);
        xassert_eqq($pset->cget(5)->tag_value("{$vcid}~pttest"), null);
        xassert_eqq($pset->cget(1)->tag_value("{$fcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(2)->tag_value("{$fcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(3)->tag_value("{$fcid}~pttest"), 1.0);
        xassert_eqq($pset->cget(4)->tag_value("{$fcid}~pttest"), 1.0);
        xassert_eqq($pset->cget(5)->tag_value("{$fcid}~pttest"), 1.0);

        xassert_assign($this->u_chair, "action,paper,tag,new_tag,tag_value\nmovetag,2 3,{$vcid}~*,{$fcid}~*,min\n");
        $pset = $this->conf->paper_set(["paperId" => [1, 2, 3, 4, 5]]);
        xassert_eqq($pset->cget(1)->tag_value("{$vcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(2)->tag_value("{$vcid}~pttest"), null);
        xassert_eqq($pset->cget(3)->tag_value("{$vcid}~pttest"), null);
        xassert_eqq($pset->cget(4)->tag_value("{$vcid}~pttest"), null);
        xassert_eqq($pset->cget(5)->tag_value("{$vcid}~pttest"), null);
        xassert_eqq($pset->cget(1)->tag_value("{$fcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(2)->tag_value("{$fcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(3)->tag_value("{$fcid}~pttest"), 0.0);
        xassert_eqq($pset->cget(4)->tag_value("{$fcid}~pttest"), 1.0);
        xassert_eqq($pset->cget(5)->tag_value("{$fcid}~pttest"), 1.0);

        // invalid patterns are caught
        xassert_assign_fail($this->u_chair, "action,paper,tag,new_tag,tag_value\ncopytag,all,{$vcid}*,{$fcid}*,max\n");
    }

    function test_private_tag_length() {
        // TAG_MAXLEN applies to the stored tag, including the user prefix
        $vcid = $this->u_varghese->contactId;
        $tag = str_repeat("a", TAG_MAXLEN - strlen("{$vcid}~"));
        xassert_assign($this->u_varghese, "paper,tag\n1,~{$tag}\n");
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("{$vcid}~{$tag}"), 0.0);
        xassert_assign_fail($this->u_varghese, "paper,tag\n1,~{$tag}a\n");
        xassert_assign_fail($this->u_varghese, "paper,tag\n1,{$vcid}~{$tag}a\n");
        xassert_assign_fail($this->u_chair, "paper,tag\n1,{$vcid}~{$tag}a\n");
        xassert_assign_fail($this->u_chair, "paper,tag\n1,varghese~{$tag}a\n");
        xassert_assign($this->u_varghese, "paper,tag\n1,~{$tag}#clear\n");
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("{$vcid}~{$tag}"), null);
    }

    function test_assign_sorted_search() {
        $root = $this->conf->root_user();
        xassert_assign($this->u_chair, "action,paper,tag,tag_value\ntag,1-10 sort:title,tiorder,seqnext\ntag,1,XFART,4\n");
        xassert_search_all($this->u_chair, "order:tiorder", "3 10 7 8 4 1 9 2 5 6");
    }

    function test_checktag() {
        xassert_assign($this->u_chair, "action,paper,tag\nchecktag,3,tiorder#1");
        xassert_assign_fail($this->u_chair, "action,paper,tag\nchecktag,3,tiorder#0");
        xassert_assign($this->u_chair, "action,paper,tag\nchecktag,3 4 5,tiorder#some");
        xassert_assign($this->u_chair, "action,paper,tag\nchecktag,5,#xnone");
        xassert_assign_fail($this->u_chair, "action,paper,tag\nchecktag,5 6,#xnone");
        xassert_assign_fail($this->u_chair, "action,paper,tag\nchecktag,3,-tiorder");

        xassert_assign($this->u_chair, "action,paper,tag\ncheckedittags,1,fart#4 tiorder#6 XFART#4 ORdEr#1\n");
        xassert_assign_fail($this->u_chair, "action,paper,tag\ncheckedittags,1,fart#4 tiorder#6 XFART#4\n");
        xassert_assign($this->u_chair, "action,paper,tag\ndeletetag,1,order\ncheckedittags,1,fart#4 tiorder#6 XFART#4\n");
        xassert_assign($this->u_chair, "action,paper,tag\ncheckedittags,1,fart#4 tiorder#6 XFART#4\ntag,1,~~chair#0\n");

        // checktag respects tag visibility
        xassert_assign($this->u_chair, "action,paper,tag\nchecktag,1,~~chair#0");
        xassert_assign_fail($this->u_varghese, "action,paper,tag\nchecktag,1,~~chair#0");

        // can have multiple values; works if any match
        xassert_assign($this->u_chair, "action,paper,tag\ncheckedittags,1,fart#none #fart#4 tiorder#5 fart#1 tiorder#6 XFART#4 ~~chair#0\n");
    }

    function test_pc_can_view_conflicted() {
        $pset = $this->conf->paper_set(["paperId" => [1, 4]]);
        xassert($pset[1]->has_viewable_tag("fart", $this->u_chair));
        xassert($pset[1]->has_viewable_tag("fart", $this->u_varghese));
        xassert($pset[4]->has_viewable_tag("fart", $this->u_chair));
        xassert(!$pset[4]->has_viewable_tag("fart", $this->u_varghese));

        $this->conf->save_refresh_setting("tag_seeall", 1);

        $pset = $this->conf->paper_set(["paperId" => [1, 4]]);
        xassert($pset[1]->has_viewable_tag("fart", $this->u_chair));
        xassert($pset[1]->has_viewable_tag("fart", $this->u_varghese));
        xassert($pset[4]->has_viewable_tag("fart", $this->u_chair));
        xassert($pset[4]->has_viewable_tag("fart", $this->u_varghese));

        $this->conf->save_refresh_setting("tag_seeall", null);
    }

    function test_chair_tags() {
        xassert(!$this->u_varghese->can_manage($this->conf->checked_paper_by_id(1)));

        $this->conf->save_setting("tag_hidden", 1, "ch");
        $this->conf->save_setting("tag_sitewide", 1, "~~ch2 dx");
        $this->conf->save_setting("tag_chair", 1, "dx");
        $this->conf->save_refresh_setting("tracks", 1, '{"redt":{"admin":"+red","hiddentag":"+red"}}');
        Contact::update_rights();
        xassert_assign($this->u_chair, "action,paper,tag,user\ntag,1,redt\ntag,1-4,~~ch\ntag,1-4,ch\ntag,1-4,~~ch2\ntag,1-4,dx\nadministrator,2,,huitema@bellcore.com\nconflict,2,,chair@_.com\n");
        Contact::update_rights();
        $u_guerin = $this->conf->checked_user_by_email("rguerin@ibm.com");
        xassert($this->u_chair->privChair);
        xassert(!$this->u_varghese->privChair);
        $u_huitema = $this->conf->checked_user_by_email("huitema@bellcore.com");
        xassert($u_huitema->privChair);

        $pset = $this->conf->paper_set(["paperId" => [1, 2, 3, 4]]);
        xassert($this->u_varghese->can_manage($pset[1]));
        xassert(!$this->u_varghese->can_manage($pset[2]));
        xassert($this->u_chair->can_manage($pset[1]));
        xassert(!$this->u_chair->can_manage($pset[2]));
        xassert(!$this->u_chair->allow_manage($pset[2]));
        xassert($pset[2]->has_conflict($this->u_chair));

        xassert_search($this->u_chair, "#~~ch", "1 3 4");
        xassert_search($this->u_chair, "#~~ch2", "1 2 3 4");
        xassert_search($this->u_chair, "#dx", "1 2 3 4");
        xassert(!$this->u_chair->is_override_conflict());

        // chair can see ~~ch on nonconflicted/nonadministered papers
        // chair can see ~~ch2 (which is admin-public) on all papers
        xassert($this->u_chair->can_view_tag_somewhere("~~ch"));
        xassert($this->u_chair->can_edit_tag_somewhere("~~ch"));
        xassert($this->u_chair->can_view_tag($pset[1], "~~ch"));
        xassert($this->u_chair->can_edit_tag($pset[1], "~~ch", null, 1));
        xassert_str_contains($pset[1]->viewable_tags($this->u_chair), " ~~ch#");
        xassert(!$this->u_chair->can_view_tag($pset[2], "~~ch"));
        xassert(!$this->u_chair->can_edit_tag($pset[2], "~~ch", null, 1));
        xassert_not_str_contains($pset[2]->viewable_tags($this->u_chair), " ~~ch#");
        xassert($this->u_chair->can_view_tag($pset[2], "~~ch2"));
        xassert($this->u_chair->can_edit_tag($pset[2], "~~ch2", null, 1));
        xassert_str_contains($pset[2]->viewable_tags($this->u_chair), " ~~ch2#");
        xassert($this->u_chair->can_view_tag($pset[2], "dx"));
        xassert($this->u_chair->can_edit_tag($pset[2], "dx", null, 1));

        // huitema is chair but not conflicted
        xassert($u_huitema->can_view_tag_somewhere("~~ch"));
        xassert($u_huitema->can_edit_tag_somewhere("~~ch"));
        xassert($u_huitema->can_view_tag($pset[1], "~~ch"));
        xassert($u_huitema->can_edit_tag($pset[1], "~~ch", null, 1));
        xassert_str_contains($pset[1]->viewable_tags($u_huitema), " ~~ch#");
        xassert($u_huitema->can_view_tag($pset[2], "~~ch"));
        xassert($u_huitema->can_edit_tag($pset[2], "~~ch", null, 1));
        xassert_str_contains($pset[2]->viewable_tags($u_huitema), " ~~ch#");
        xassert($u_huitema->can_view_tag($pset[1], "~~ch2"));
        xassert($u_huitema->can_edit_tag($pset[1], "~~ch2", null, 1));
        xassert_str_contains($pset[1]->viewable_tags($u_huitema), " ~~ch2#");

        // varghese is administrator, but can't see chair-hidden or chair-public
        xassert_search_ignore_warnings($this->u_varghese, "#~~ch", "");
        xassert(!$this->u_varghese->can_view_tag_somewhere("~~ch"));
        xassert(!$this->u_varghese->can_edit_tag_somewhere("~~ch"));
        xassert(!$this->u_varghese->can_view_tag($pset[1], "~~ch"));
        xassert(!$this->u_varghese->can_edit_tag($pset[1], "~~ch", null, 1));
        xassert_not_str_contains($pset[1]->viewable_tags($this->u_varghese), " ~~ch#");
        xassert(!$this->u_varghese->can_view_tag_somewhere("~~ch2"));
        xassert(!$this->u_varghese->can_edit_tag_somewhere("~~ch2"));
        xassert(!$this->u_varghese->can_view_tag($pset[1], "~~ch2"));
        xassert(!$this->u_varghese->can_edit_tag($pset[1], "~~ch2", null, 1));
        xassert_not_str_contains($pset[1]->viewable_tags($this->u_varghese), " ~~ch2#");

        // guerin is normal user, of course can't see chair
        xassert_search_ignore_warnings($u_guerin, "#~~ch", "");
        xassert(!$u_guerin->can_view_tag_somewhere("~~ch"));
        xassert(!$u_guerin->can_edit_tag_somewhere("~~ch"));
        xassert(!$u_guerin->can_view_tag($pset[1], "~~ch"));
        xassert(!$u_guerin->can_edit_tag($pset[1], "~~ch", null, 1));
        xassert_not_str_contains($pset[1]->viewable_tags($u_guerin), "~~ch#");

        xassert_search($this->u_chair, "#ch", "1 3 4");
        xassert($this->u_chair->can_view_tag_somewhere("ch"));
        xassert($this->u_chair->can_edit_tag_somewhere("ch"));
        xassert($this->u_chair->can_view_tag($pset[1], "ch"));
        xassert($this->u_chair->can_edit_tag($pset[1], "ch", null, 1));
        xassert_str_contains($pset[1]->viewable_tags($this->u_chair), " ch#");
        xassert_search($this->u_varghese, "#ch", "1");
        xassert($this->u_varghese->can_view_tag_somewhere("ch"));
        xassert($this->u_varghese->can_edit_tag_somewhere("ch"));
        xassert($this->u_varghese->can_view_tag($pset[1], "ch"));
        xassert($this->u_varghese->can_edit_tag($pset[1], "ch", null, 1));
        xassert_str_contains($pset[1]->viewable_tags($this->u_varghese), " ch#");
        xassert_search_ignore_warnings($u_guerin, "#ch", "");
        xassert(!$u_guerin->can_view_tag_somewhere("ch"));
        xassert(!$u_guerin->can_edit_tag_somewhere("ch"));
        xassert(!$u_guerin->can_view_tag($pset[1], "ch"));
        xassert(!$u_guerin->can_edit_tag($pset[1], "ch", null, 1));
        xassert_not_str_contains($pset[1]->viewable_tags($u_guerin), " ch#");

        xassert_search($this->u_chair, "#redt", "1");
        xassert($this->u_chair->can_view_tag_somewhere("redt"));
        xassert($this->u_chair->can_edit_tag_somewhere("redt"));
        xassert($this->u_chair->can_view_tag($pset[1], "redt"));
        xassert($this->u_chair->can_edit_tag($pset[1], "redt", 0, null));
        xassert_str_contains($pset[1]->viewable_tags($this->u_chair), " redt#");
        xassert_search($this->u_varghese, "#redt", "1");
        xassert($this->u_varghese->can_view_tag_somewhere("redt"));
        xassert(!$this->u_varghese->can_edit_tag_somewhere("redt"));
        xassert($this->u_varghese->can_view_tag($pset[1], "redt"));
        xassert(!$this->u_varghese->can_edit_tag($pset[1], "redt", 0, null));
        xassert_str_contains($pset[1]->viewable_tags($this->u_varghese), " redt#");
        xassert_search($u_guerin, "#redt", "1");
        xassert($u_guerin->can_view_tag_somewhere("redt"));
        xassert(!$u_guerin->can_edit_tag_somewhere("redt"));
        xassert($u_guerin->can_view_tag($pset[1], "redt"));
        xassert(!$u_guerin->can_edit_tag($pset[1], "redt", 0, null));
        xassert_str_contains($pset[1]->viewable_tags($u_guerin), " redt#");

        $this->conf->save_refresh_setting("tracks", 1, '{"redt":{"admin":"+red"}}');
        Contact::update_rights();
        xassert($this->u_varghese->can_manage($pset[1]));

        xassert_search($this->u_chair, "#ch", "1 3 4");
        xassert($this->u_chair->can_view_tag_somewhere("ch"));
        xassert($this->u_chair->can_view_tag($pset[1], "ch"));
        xassert($this->u_chair->can_edit_tag($pset[1], "ch", null, 1));
        xassert($this->u_chair->can_edit_tag_somewhere("ch"));
        xassert_str_contains($pset[1]->viewable_tags($this->u_chair), "ch");
        xassert_search($this->u_varghese, "#ch", "1");
        xassert($this->u_varghese->can_view_tag_somewhere("ch"));
        xassert($this->u_varghese->can_view_tag($pset[1], "ch"));
        xassert($this->u_varghese->can_view_hidden_tags($pset[1]));
        xassert($this->u_varghese->can_edit_tag($pset[1], "ch", null, 1));
        xassert($this->u_varghese->can_edit_tag_somewhere("ch"));
        xassert_str_contains($pset[1]->viewable_tags($this->u_varghese), "ch");
        xassert_search_ignore_warnings($u_guerin, "#ch", "");
        xassert(!$u_guerin->can_view_tag_somewhere("ch"));
        xassert(!$u_guerin->can_view_tag($pset[1], "ch"));
        xassert(!$u_guerin->can_edit_tag($pset[1], "ch", null, 1));
        xassert(!$u_guerin->can_edit_tag_somewhere("ch"));
        xassert_not_str_contains($pset[1]->viewable_tags($u_guerin), "ch");

        // what about administrators and explicitly sitewide chair tags?

        xassert_assign($this->conf->root_user(), "action,paper,tag,user\ncleartag,1-4,ch ~~ch ~~ch2 redt dx\nclearadministrator,1-4\nclearconflict,1-4,,chair@_.com\n");
        $this->conf->save_setting("tag_hidden", null);
        $this->conf->save_setting("tag_sitewide", null);
        $this->conf->save_refresh_setting("tracks", null);
        Contact::update_rights();
        xassert(!$this->u_varghese->can_manage($pset[1]));
    }

    function test_chair_conflict_tags() {
        xassert_assign($this->u_chair, "action,paper,tag,user\nconflict,1-4,,huitema@bellcore.com\nadministrator,4,,lixia@cs.ucla.edu\nclearadministrator,2\n");
        $u_huitema = $this->conf->checked_user_by_email("huitema@bellcore.com");

        $pset = $this->conf->paper_set(["paperId" => [1, 2, 3, 4]]);
        xassert(!$u_huitema->can_view_tags($pset[1]));
        xassert(!$u_huitema->can_view_tags($pset[2]));
        xassert(!$u_huitema->can_view_tags($pset[3]));
        xassert(!$u_huitema->can_view_tags($pset[4]));
        xassert(!$u_huitema->can_edit_tag($pset[1], "~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[2], "~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[3], "~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[4], "~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[1], "~~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[2], "~~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[3], "~~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[4], "~~ch", null, 0));
        xassert(!$u_huitema->can_manage($pset[1]));
        xassert(!$u_huitema->can_manage($pset[2]));
        xassert(!$u_huitema->can_manage($pset[3]));
        xassert(!$u_huitema->can_manage($pset[4]));
        $u_huitema->add_overrides(Contact::OVERRIDE_CONFLICT);
        xassert($u_huitema->can_view_tags($pset[1]));
        xassert($u_huitema->can_view_tags($pset[2]));
        xassert($u_huitema->can_view_tags($pset[3]));
        xassert(!$u_huitema->can_view_tags($pset[4]));
        xassert($u_huitema->can_edit_tag($pset[1], "~ch", null, 0));
        xassert($u_huitema->can_edit_tag($pset[2], "~ch", null, 0));
        xassert($u_huitema->can_edit_tag($pset[3], "~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[4], "~ch", null, 0));
        xassert($u_huitema->can_edit_tag($pset[1], "~~ch", null, 0));
        xassert($u_huitema->can_edit_tag($pset[2], "~~ch", null, 0));
        xassert($u_huitema->can_edit_tag($pset[3], "~~ch", null, 0));
        xassert(!$u_huitema->can_edit_tag($pset[4], "~~ch", null, 0));
        xassert($u_huitema->can_manage($pset[1]));
        xassert($u_huitema->can_manage($pset[2]));
        xassert($u_huitema->can_manage($pset[3]));
        xassert(!$u_huitema->can_manage($pset[4]));
        xassert_assign_fail($u_huitema, "action,paper,tag\ntag,1,~~chx\n", false);
        xassert_assign($u_huitema, "action,paper,tag\ntag,1,~~ch\n", true);

        xassert_assign($this->u_chair, "action,paper,tag,user\nclearconflict,1-4,,huitema@bellcore.com\nclearadministrator,4\ncleartag,1-4,~~ch ~~chx\n");
    }

    function test_add_hidden_tag_no_oracle() {
        // A PC member who cannot view a hidden tag must get the same
        // response when “adding” it whether or not the paper already
        // carries the tag, and whatever its value.
        $this->conf->save_refresh_setting("tag_hidden", 1, "shortlist");
        xassert_assign($this->u_chair, "paper,tag\n1,shortlist#2\n2,shortlist#clear\n");
        $p1 = $this->conf->checked_paper_by_id(1);
        $p2 = $this->conf->checked_paper_by_id(2);
        xassert(!$this->u_varghese->can_view_tag($p1, "shortlist"));
        xassert(!$this->u_varghese->can_view_tag($p2, "shortlist"));
        xassert($this->u_varghese->can_edit_some_tag($p1));
        xassert($this->u_varghese->can_edit_some_tag($p2));

        $probes = [[1, "shortlist"], [2, "shortlist"],
                   [1, "shortlist#1"], [1, "shortlist#2"], [1, "shortlist#3"],
                   [2, "shortlist#2"], [1, "shortlist#some"], [2, "shortlist#some"]];
        $feedback = [];
        foreach ($probes as $pt) {
            $prow = $this->conf->checked_paper_by_id($pt[0]);
            $jr = call_api("=tags", $this->u_varghese, ["addtags" => $pt[1]], $prow);
            xassert_eqq($jr->ok, false);
            $aset = (new AssignmentSet($this->u_varghese))->parse("paper,action,tag\n{$pt[0]},tag,{$pt[1]}\n");
            xassert(!$aset->execute());
            $feedback[] = str_replace("#{$pt[0]}", "#N", $aset->full_feedback_text());
            $jr = $this->run_tag_list_action($this->u_varghese, "tag/add", (string) $pt[0], $pt[1]);
            xassert_eqq($jr->content["ok"], false);
            xassert_eqq($jr->status, 403);
            $feedback[] = str_replace("#{$pt[0]}", "#N", json_encode($jr->content["message_list"] ?? null));
        }
        foreach ([1, 2] as $pid) {
            $aset = (new AssignmentSet($this->u_varghese))->parse("paper,action,tag\n{$pid},nexttag,shortlist\n");
            xassert(!$aset->execute());
            $feedback[] = str_replace("#{$pid}", "#N", $aset->full_feedback_text());
        }
        xassert_eqq(count(array_unique($feedback)), 2);
        xassert_str_contains($feedback[0], "can only be changed by administrators");

        // nothing changed; administrators can still set the tag
        $p1->load_tags();
        $p2->load_tags();
        xassert_eqq($p1->tag_value("shortlist"), 2.0);
        xassert_eqq($p2->tag_value("shortlist"), null);
        xassert_assign($this->u_chair, "paper,tag\n2,shortlist#3\n");
        $p2->load_tags();
        xassert_eqq($p2->tag_value("shortlist"), 3.0);

        xassert_assign($this->u_chair, "action,paper,tag\ncleartag,1-2,shortlist\n");
        $this->conf->save_refresh_setting("tag_hidden", null);
    }

    function test_copy_hidden_tag_no_oracle() {
        // Likewise when copying or moving a visible tag onto a hidden tag,
        // whatever the value combination; and wildcard copies must not
        // report hidden source tags.
        $this->conf->save_refresh_setting("tag_hidden", 1, "shortlist");
        xassert_assign($this->u_chair, "paper,tag\n1,shortlist#2\n2,shortlist#clear\n1-2,srctest#5\n");
        $p1 = $this->conf->checked_paper_by_id(1);
        $p2 = $this->conf->checked_paper_by_id(2);
        xassert(!$this->u_varghese->can_view_tag($p1, "shortlist"));
        xassert(!$this->u_varghese->can_view_tag($p2, "shortlist"));
        xassert($this->u_varghese->can_view_tag($p1, "srctest"));
        xassert($this->u_varghese->can_view_tag($p2, "srctest"));

        $feedback = [];
        foreach ([1, 2] as $pid) {
            foreach (["copytag", "movetag"] as $action) {
                foreach (["old", "new", "min", "max", "sum"] as $tv) {
                    $csv = "paper,action,tag,new_tag,tag_value\n{$pid},{$action},srctest,shortlist,{$tv}\n";
                    $aset = (new AssignmentSet($this->u_varghese))->parse($csv);
                    xassert(!$aset->execute());
                    $feedback[] = str_replace("#{$pid}", "#N", $aset->full_feedback_text());
                    $jr = call_api("=assign", $this->u_varghese, TestQreq::post(["assignments" => $csv]));
                    xassert_eqq($jr->ok, false);
                    $feedback[] = str_replace("#{$pid}", "#N", json_encode($jr->message_list ?? null));
                }
            }
            // wildcard source matching only the hidden tag
            $aset = (new AssignmentSet($this->u_varghese))->parse("paper,action,tag,new_tag\n{$pid},copytag,shortl*,shortm*\n");
            xassert($aset->execute());
            xassert_eqq($aset->full_feedback_text(), "");
        }
        xassert_eqq(count(array_unique($feedback)), 2);
        xassert_str_contains($feedback[0], "can only be changed by administrators");

        // nothing changed; administrators can still copy onto the tag
        $p1->load_tags();
        $p2->load_tags();
        xassert_eqq($p1->tag_value("shortlist"), 2.0);
        xassert_eqq($p2->tag_value("shortlist"), null);
        xassert_eqq($p1->tag_value("shortmist"), null);
        xassert_eqq($p1->tag_value("srctest"), 5.0);
        xassert_eqq($p2->tag_value("srctest"), 5.0);
        xassert_assign($this->u_chair, "paper,action,tag,new_tag\n2,movetag,srctest,shortlist\n");
        $p2->load_tags();
        xassert_eqq($p2->tag_value("shortlist"), 5.0);
        xassert_eqq($p2->tag_value("srctest"), null);

        xassert_assign($this->u_chair, "action,paper,tag\ncleartag,1-2,shortlist srctest\n");
        $this->conf->save_refresh_setting("tag_hidden", null);
    }

    function test_vote_allotment_exceeded() {
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "tag_vote_allotment": "vtest#1"
        }');
        xassert($sv->execute());
        $vcid = $this->u_varghese->contactId;

        // first vote uses up the allotment
        $p1 = $this->conf->checked_paper_by_id(1);
        $jr = call_api("=tags", $this->u_varghese, ["add_tags" => "~vtest#1"], $p1);
        xassert_eqq($jr->ok, true);
        $p1->load_tags();
        xassert_eqq($p1->tag_value("{$vcid}~vtest"), 1.0);

        // second vote exceeds the allotment, so it must be refused, not saved
        $p2 = $this->conf->checked_paper_by_id(2);
        $jr = call_api("=tags", $this->u_varghese, ["add_tags" => "~vtest#1"], $p2);
        xassert_eqq($jr->ok, false);
        $p2->load_tags();
        xassert_eqq($p2->tag_value("{$vcid}~vtest"), null);
        xassert_eqq($p2->tag_value("vtest"), null);
        xassert_eqq($this->conf->fetch_ivalue("select sum(tagIndex) from PaperTag where tag='{$vcid}~vtest'"), 1);

        xassert_assign($this->u_chair, "action,paper,tag\ncleartag,1-2,{$vcid}~vtest\n");
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "tag_vote_allotment": ""
        }');
        xassert($sv->execute());
        xassert_assign($this->u_chair, "action,paper,tag\ncleartag,1-2,vtest\n");
        xassert_search_all($this->u_chair, "#vtest", "");
    }

    /** @param string $allotment */
    private function set_vote_allotment($allotment) {
        $sv = (new SettingValues($this->u_chair))->add_json_string(json_encode([
            "tag_vote_allotment" => $allotment
        ]));
        xassert($sv->execute());
    }

    /** @param string $tags */
    private function clear_vote_tags($tags) {
        $this->set_vote_allotment("");
        xassert_assign($this->u_chair, "action,paper,tag\ncleartag,all,{$tags}\n");
        foreach (explode(" ", $tags) as $tag) {
            xassert_search_all($this->u_chair, "#{$tag}", "");
        }
    }

    function test_vote_allotment_moves() {
        $this->set_vote_allotment("vmove#2");
        $vcid = $this->u_varghese->contactId;

        xassert_assign($this->u_varghese, "action,paper,tag\ntag,1,~vmove#2\n");

        // moving a vote in a single assignment stays within the allotment
        xassert_assign($this->u_varghese, "action,paper,tag\ncleartag,1,~vmove\ntag,2,~vmove#2\n");
        $pset = $this->conf->paper_set(["paperId" => [1, 2]]);
        xassert_eqq($pset->cget(1)->tag_value("{$vcid}~vmove"), null);
        xassert_eqq($pset->cget(2)->tag_value("{$vcid}~vmove"), 2.0);

        // splitting a vote across papers likewise
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,1,~vmove#1\ntag,2,~vmove#1\n");
        $pset = $this->conf->paper_set(["paperId" => [1, 2]]);
        xassert_eqq($pset->cget(1)->tag_value("{$vcid}~vmove"), 1.0);
        xassert_eqq($pset->cget(2)->tag_value("{$vcid}~vmove"), 1.0);

        // an administrator may push someone over their allotment...
        xassert_assign($this->u_chair, "action,paper,tag\ntag,3,{$vcid}~vmove#3\n");
        xassert_eqq($this->conf->fetch_ivalue("select sum(tagIndex) from PaperTag where tag='{$vcid}~vmove'"), 5);

        // ...after which the voter can still reduce their votes...
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,3,~vmove#2\ncleartag,1,~vmove\n");
        xassert_eqq($this->conf->fetch_ivalue("select sum(tagIndex) from PaperTag where tag='{$vcid}~vmove'"), 3);

        // ...but not increase them
        xassert_assign_fail($this->u_varghese, "action,paper,tag\ntag,1,~vmove#1\n");
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->tag_value("{$vcid}~vmove"), null);

        $this->clear_vote_tags("vmove");
    }

    function test_vote_allotment_multiple_tags() {
        $this->set_vote_allotment("vona#1 vonb#1");
        $vcid = $this->u_varghese->contactId;

        // the first tag is within its allotment, the second is not;
        // the whole assignment must fail
        xassert_assign_fail($this->u_varghese, "action,paper,tag\ntag,1,~vona#1\ntag,1,~vonb#1\ntag,2,~vonb#1\n");
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperTag where tag in ('{$vcid}~vona','{$vcid}~vonb')"), 0);

        // each tag has its own allotment
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,1,~vona#1\ntag,2,~vonb#1\n");
        $pset = $this->conf->paper_set(["paperId" => [1, 2]]);
        xassert_eqq($pset->cget(1)->tag_value("{$vcid}~vona"), 1.0);
        xassert_eqq($pset->cget(2)->tag_value("{$vcid}~vonb"), 1.0);

        $this->clear_vote_tags("vona vonb");
    }

    function test_vote_allotment_unsubmitted() {
        $this->set_vote_allotment("vwith#2");
        $vcid = $this->u_varghese->contactId;

        xassert_assign($this->u_varghese, "action,paper,tag\ntag,3,~vwith#2\n");

        // unsubmitting a paper leaves votes in place
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => 3, "status" => (object) ["submitted" => false]]));
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->timeSubmitted, 0);
        xassert_eqq($p3->tag_value("{$vcid}~vwith"), 2.0);

        // but they no longer count against the allotment, as reported...
        $p2 = $this->conf->checked_paper_by_id(2);
        $jr = call_api("tags", $this->u_varghese, [], $p2);
        xassert_str_contains(json_encode($jr->message_list), "2 votes remaining");

        // ...so the votes can be spent elsewhere
        $jr = call_api("=tags", $this->u_varghese, ["add_tags" => "~vwith#2"], $p2);
        xassert_eqq($jr->ok, true);
        $p2->load_tags();
        xassert_eqq($p2->tag_value("{$vcid}~vwith"), 2.0);

        // the allotment still applies to submitted papers
        $jr = call_api("=tags", $this->u_varghese, ["add_tags" => "~vwith#1"], $this->conf->checked_paper_by_id(5));
        xassert_eqq($jr->ok, false);

        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => 3, "status" => (object) ["submitted" => true]]));
        $this->clear_vote_tags("vwith");
    }

    function test_withdraw_removes_votes() {
        $this->set_vote_allotment("vwd#2");
        $this->conf->save_refresh_setting("tag_approval", 1, "awd#0");
        $vcid = $this->u_varghese->contactId;
        $fcid = $this->u_floyd->contactId;

        xassert_assign($this->u_varghese, "action,paper,tag\ntag,3,~vwd#2\ntag,3,~awd\n");
        xassert_assign($this->u_floyd, "action,paper,tag\ntag,3,~vwd#1\n");
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->tag_value("vwd"), 3.0);
        xassert_eqq($p3->tag_value("awd"), 1.0);

        // withdrawing through `PaperStatus` removes every voting tag
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->save_paper_json((object) ["id" => 3, "status" => (object) ["withdrawn" => true]]));
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_lt($p3->timeSubmitted, 0);
        xassert_eqq($p3->tag_value("{$vcid}~vwd"), null);
        xassert_eqq($p3->tag_value("{$fcid}~vwd"), null);
        xassert_eqq($p3->tag_value("{$vcid}~awd"), null);
        xassert_eqq($p3->tag_value("vwd"), null);
        xassert_eqq($p3->tag_value("awd"), null);

        // so the votes are available again, and reviving does not bring them back
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,5,~vwd#2\n");
        xassert_assign($this->u_chair, "paper,action,notify\n3,revive,no\n");
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->tag_value("{$vcid}~vwd"), null);

        // the assignment path behaves the same way
        xassert_assign($this->u_varghese, "action,paper,tag\ncleartag,5,~vwd\ntag,3,~vwd#2\n");
        xassert_assign($this->u_chair, "paper,action,notify\n3,withdraw,no\n");
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_eqq($p3->tag_value("{$vcid}~vwd"), null);
        xassert_eqq($p3->tag_value("vwd"), null);

        xassert_assign($this->u_chair, "paper,action,notify\n3,revive,no\n");
        $this->conf->save_refresh_setting("tag_approval", null);
        $this->clear_vote_tags("vwd awd");
    }

    function test_withdraw_hides_votes_from_author() {
        // Withdrawing a paper removes its PC vote tags as a side effect.
        // An author withdrawing via api/assign, especially with dry_run,
        // must not be shown those tags.
        $this->set_vote_allotment("vwd#2");
        $this->conf->save_refresh_setting("tag_approval", 1, "awd#0");
        $sub_withdraw = $this->conf->setting("sub_withdraw");
        $this->conf->save_refresh_setting("sub_withdraw", 2);
        $vcid = $this->u_varghese->contactId;

        // sclin is paper 3's contact in the fixture; an earlier tester may
        // have removed them
        $u_sclin = $this->conf->checked_user_by_email("sclin@leland.stanford.edu");
        $was_contact = $this->conf->checked_paper_by_id(3)->has_author($u_sclin);
        if (!$was_contact) {
            xassert_assign($this->u_chair, "paper,action,user\n3,contact,sclin@leland.stanford.edu\n");
        }
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,3,~vwd#2\ntag,3,~awd\n");
        xassert_assign($this->u_floyd, "action,paper,tag\ntag,3,~vwd#1\n");

        $p3 = $u_sclin->checked_paper_by_id(3);
        xassert(!$u_sclin->isPC && $u_sclin->can_withdraw_paper($p3));
        xassert(!$u_sclin->can_view_tag($p3, "{$vcid}~vwd"));

        // the author's dry run reports only the withdrawal...
        $req = ["assignments" => "paper,action\n3,withdraw\n", "format" => "json"];
        $jr = call_api("=assign", $u_sclin, TestQreq::post($req + ["dry_run" => 1]));
        xassert_eqq($jr->ok, true);
        xassert_eqq(json_encode($jr->assignments), '[{"pid":3,"action":"withdraw"}]');
        xassert_eqq($jr->assignment_count, 1);
        xassert_not_str_contains(json_encode($jr), "~vwd");
        xassert_not_str_contains(json_encode($jr), "~awd");

        // ...and so does the chair's: system changes are never reported
        $jr = call_api("=assign", $this->u_chair, TestQreq::post($req + ["dry_run" => 1]));
        xassert_eqq($jr->ok, true);
        xassert_eqq(json_encode($jr->assignments), '[{"pid":3,"action":"withdraw"}]');

        // the votes are still removed when the author really withdraws
        $jr = call_api("=assign", $u_sclin, TestQreq::post($req));
        xassert_eqq($jr->ok, true);
        xassert_eqq(json_encode($jr->assignments), '[{"pid":3,"action":"withdraw"}]');
        MailChecker::clear();
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert_gt($p3->timeWithdrawn, 0);
        xassert_eqq($p3->tag_value("{$vcid}~vwd"), null);
        xassert_eqq($p3->tag_value("vwd"), null);
        xassert_eqq($p3->tag_value("awd"), null);

        // restore
        xassert_assign($this->u_chair, "paper,action,notify\n3,revive,no\n");
        if (!$was_contact) {
            xassert_assign($this->u_chair, "paper,action,user\n3,clearcontact,sclin@leland.stanford.edu\n");
        }
        $this->conf->save_refresh_setting("sub_withdraw", $sub_withdraw);
        $this->conf->save_refresh_setting("tag_approval", null);
        $this->clear_vote_tags("vwd awd");
    }

    function test_vote_allotment_other_user() {
        $this->set_vote_allotment("vother#3");
        $fcid = $this->u_floyd->contactId;
        $this->conf->save_refresh_setting("tag_vote_private_peruser", 1);

        // floyd has spent his allotment; varghese can neither see nor edit it
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,{$fcid}~vother#3\n");
        $p2 = $this->conf->checked_paper_by_id(2);
        xassert(!$this->u_varghese->can_view_tag($p2, "{$fcid}~vother"));

        // varghese's request to vote on floyd's behalf is ignored, as before,
        // and reports nothing about floyd's votes
        $aset = new AssignmentSet($this->u_varghese);
        $aset->parse("action,paper,tag\ntag,2,floyd~vother#1\n");
        xassert($aset->execute());
        xassert_not_str_contains($aset->full_feedback_text(), "vother");
        $p2->load_tags();
        xassert_eqq($p2->tag_value("{$fcid}~vother"), null);

        // varghese's own votes are still checked
        xassert_assign($this->u_varghese, "action,paper,tag\ntag,1,~vother#3\n");
        xassert_assign_fail($this->u_varghese, "action,paper,tag\ntag,2,~vother#1\n");

        $this->conf->save_refresh_setting("tag_vote_private_peruser", null);
        $this->clear_vote_tags("vother");
    }

    function test_pc_can_view_conflicted_private_tags() {
        $this->set_vote_allotment("vsee#5");
        $vcid = $this->u_varghese->contactId;
        $fcid = $this->u_floyd->contactId;
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1 4,{$vcid}~vsee#2\ntag,4,{$fcid}~vsee#1\ntag,4,{$vcid}~vmine\n");
        $p4 = $this->conf->checked_paper_by_id(4);
        xassert($p4->has_conflict($this->u_varghese));
        xassert(!$p4->has_conflict($this->u_floyd));

        // conflicted PC normally see none of their private tags
        xassert(!$this->u_varghese->can_view_tag($p4, "{$vcid}~vsee"));
        xassert(!$this->u_varghese->can_view_tag($p4, "{$fcid}~vsee"));
        xassert_search($this->u_varghese, "#~vsee", "1");

        // with `tag_seeall`, they see their own private tags and others'
        // public per-user votes, as unconflicted PC do
        $this->conf->save_refresh_setting("tag_seeall", 1);
        $p4 = $this->conf->checked_paper_by_id(4);
        xassert($this->u_varghese->can_view_tag($p4, "{$vcid}~vsee"));
        xassert($this->u_varghese->can_view_tag($p4, "{$vcid}~vmine"));
        xassert($this->u_varghese->can_view_tag($p4, "{$fcid}~vsee"));
        xassert($this->u_varghese->can_view_peruser_tag($p4, "vsee"));
        $vt = $p4->viewable_tags($this->u_varghese);
        xassert_str_contains($vt, " {$vcid}~vmine#0 {$vcid}~vsee#2 ");
        xassert_str_contains($vt, " vsee#3");
        xassert_not_str_contains($vt, "{$fcid}~");
        xassert_search($this->u_varghese, "#~vsee", "1 4");
        xassert_search($this->u_varghese, "#~vmine", "4");
        xassert_search($this->u_varghese, "#floyd~vsee", "4");
        // but cannot change them
        xassert(!$this->u_varghese->can_edit_tag($p4, "{$vcid}~vsee", 2, 3));

        // private per-user votes stay private
        $this->conf->save_refresh_setting("tag_vote_private_peruser", 1);
        $p4 = $this->conf->checked_paper_by_id(4);
        xassert($this->u_varghese->can_view_tag($p4, "{$vcid}~vsee"));
        xassert(!$this->u_varghese->can_view_tag($p4, "{$fcid}~vsee"));

        $this->conf->save_refresh_setting("tag_vote_private_peruser", null);
        $this->conf->save_refresh_setting("tag_seeall", null);
        xassert_assign($this->u_chair, "action,paper,tag\ncleartag,4,{$vcid}~vmine\n");
        $this->clear_vote_tags("vsee");
    }

    function test_find_having() {
        $dt = $this->conf->tags();
        xassert_neqq($dt->find_having("red", TagInfo::TF_STYLE), null);
        xassert_neqq($dt->find_having(":+1:", TagInfo::TF_EMOJI), null);
    }

    /** @suppress PhanDeprecatedClassConstant */
    function test_flag_values() {
        xassert_eqq(Track::FM_REQUIRED, (1 << Track::HIDDENTAG) | (1 << Track::ADMIN));
        xassert_eqq(TagInfo::TFM_VOTES, TagInfo::TF_APPROVAL | TagInfo::TF_ALLOTMENT);
        xassert_eqq(TagInfo::TFM_DECORATION, TagInfo::TF_EMOJI | TagInfo::TF_STYLE | TagInfo::TF_BADGE);
        xassert_eqq(TagInfo::TFM_PERM, TagInfo::TF_HIDDEN | TagInfo::TF_CHAIR_HIDDEN | TagInfo::TF_PC | TagInfo::TF_PC_PUBLIC | TagInfo::TF_ADMIN_PUBLIC | TagInfo::TF_CHAIR_PUBLIC | TagInfo::TF_PUBLIC_PERUSER);
        xassert_eqq(TagInfo::TFM_PERM_NONPRIVATE, TagInfo::TFM_PERM & ~TagInfo::TF_OTHER_PRIVATE & ~TagInfo::TF_PRIVATE);
        xassert_eqq(TagInfo::TFM_NOT_CHAIR_HIDDEN, TagInfo::TFM_PERM & ~TagInfo::TF_CHAIR_HIDDEN & ~TagInfo::TF_CHAIR_PUBLIC);
        xassert_eqq(TagInfo::TFM_NOT_HIDDEN, TagInfo::TFM_PERM & ~TagInfo::TF_CHAIR_HIDDEN & ~TagInfo::TF_HIDDEN & ~TagInfo::TF_ADMIN_PUBLIC & ~TagInfo::TF_CHAIR_PUBLIC);
        xassert_eqq(TagInfo::TFM_PERM_CHAIR, TagInfo::TF_CHAIR_HIDDEN | TagInfo::TF_HIDDEN | TagInfo::TF_ADMIN_PUBLIC | TagInfo::TF_PC_PUBLIC | TagInfo::TF_PC | TagInfo::TF_OTHER_PRIVATE | TagInfo::TF_CHAIR_PUBLIC);
        xassert_eqq(TagInfo::TFM_PERM_ADMIN, TagInfo::TF_HIDDEN | TagInfo::TF_ADMIN_PUBLIC | TagInfo::TF_PC_PUBLIC | TagInfo::TF_PC | TagInfo::TF_OTHER_PRIVATE);
        xassert_eqq(TagInfo::TFM_PERM_NEG, TagInfo::TF_CHAIR_HIDDEN | TagInfo::TF_HIDDEN);
        xassert_eqq(TagInfo::TFM_PERM_POS, TagInfo::TF_ADMIN_PUBLIC | TagInfo::TF_PC_PUBLIC | TagInfo::TF_CHAIR_PUBLIC | TagInfo::TF_PC);
        xassert_eqq(TagInfo::TFM_ADMIN_PUBLIC, TagInfo::TF_ADMIN_PUBLIC | TagInfo::TF_CHAIR_PUBLIC);
        xassert_eqq(TagInfo::TFM_PRIVATE, TagInfo::TF_PRIVATE | TagInfo::TF_OTHER_PRIVATE);
        xassert_eqq(TagInfo::TFM_PC_NONEDITABLE, TagInfo::TF_CHAIR_HIDDEN | TagInfo::TF_HIDDEN | TagInfo::TF_CHAIR_READONLY | TagInfo::TF_READONLY | TagInfo::TF_AUTOMATIC | TagInfo::TF_AUTOSEARCH);
        xassert_eqq(TagInfo::TFM_READONLY, TagInfo::TF_READONLY | TagInfo::TF_CHAIR_READONLY);
        xassert_eqq(TagInfo::TFM_PERM_EDIT, TagInfo::TFM_PERM & ~TagInfo::TF_PC_PUBLIC);
        xassert_eqq(TagInfo::TFM_EDIT_RESTRICT, TagInfo::TF_OTHER_PRIVATE | TagInfo::TFM_READONLY | TagInfo::TF_ALLOTMENT | TagInfo::TF_AUTOMATIC);
        xassert_eqq(TagInfo::TF_SITEWIDE, TagInfo::TF_ADMIN_PUBLIC);
        xassert_eqq(TagInfo::TF_CONFLICT_FREE, TagInfo::TF_PC_PUBLIC);
    }

    function test_vote_tag_with_slash() {
        // tags may contain `/`, which must not terminate regex delimiters
        $this->conf->save_refresh_setting("tag_vote", 1, "a/b#2");
        $this->conf->update_automatic_tags();
        xassert_assign($this->u_varghese, "paper,tag\n1,+~a/b#1\n");
        $prow = $this->u_chair->checked_paper_by_id(1);
        xassert_eqq($prow->tag_value("{$this->u_varghese->contactId}~a/b"), 1.0);
        // compiled formulas quote the tag correctly, so the vote aggregates
        xassert_eqq($prow->tag_value("a/b"), 1.0);
        $f = Formula::make($this->u_chair, "#{$this->u_varghese->contactId}~a/b");
        xassert($f->ok());
        $f->prepare();
        xassert_eqq($f->eval($prow, null), 1.0);

        $qreq = TestQreq::get(["p" => 1, "tag" => "a/b"])->set_user($this->u_chair);
        $jr = Tags_API::votereport_api($this->u_chair, $qreq, $prow);
        xassert_eqq($jr["ok"], true);
        xassert_str_contains($jr["vote_report"], "Varghese");

        $search = new PaperSearch($this->u_chair, "1");
        $pl = new PaperList("empty", $search);
        $pl->parse_view("show:tagreport:a/b", ViewCommand::ORIGIN_MAX);
        xassert_str_contains($pl->table_html(), "Varghese");

        $aset = new AssignmentSet($this->u_varghese);
        $aset->parse("paper,action,tag\n1,cleartag,~a/b\n");
        xassert($aset->execute());
        $this->conf->save_refresh_setting("tag_vote", null);
        $prow = $this->u_chair->checked_paper_by_id(1);
        xassert_eqq($prow->tag_value("{$this->u_varghese->contactId}~a/b"), null);
        xassert_eqq($prow->tag_value("a/b"), null);
    }

    // showing a tag column the viewer can’t see produces a warning, not a
    // silently missing column
    function test_hidden_tag_column_warns() {
        $this->conf->save_refresh_setting("tag_hidden", 1, "award-paper");
        $u_pc = $this->conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert($u_pc->isPC && !$u_pc->privChair);
        $search = function ($u, $col) {
            return call_api("search", $u, ["q" => "1-3", "t" => "s", "format" => "json", "report" => "pl", "f" => "show:{$col}"]);
        };
        $j = $search($u_pc, "#award-paper");
        xassert_eqq($j->ok, true);
        xassert_eqq($j->fields ?? [], []);
        xassert_str_contains(json_encode($j->message_list ?? []), "permission to access tag");
        xassert_eqq(($j->message_list[0]->status ?? null), MessageSet::WARNING);
        $j = $search($this->u_chair, "#award-paper");
        xassert_eqq(count($j->fields ?? []), 1);
        xassert(!isset($j->message_list));
        $this->conf->save_refresh_setting("tag_hidden", null);
    }

    // `#UID~tag` columns may name PC members, never other accounts
    function test_numeric_twiddle_prefix_requires_pc() {
        $this->set_vote_allotment("vnum#3");
        $u_nonpc = $this->conf->checked_user_by_email("micke@cdt.luth.se");
        xassert(!$u_nonpc->isPC);
        xassert($this->u_floyd->isPC && $this->u_varghese->isPC && !$this->u_varghese->privChair);
        $search = function ($name) {
            $j = call_api("search", $this->u_varghese, ["q" => "", "t" => "s", "format" => "json", "report" => "pl", "f" => "show:{$name}"]);
            return json_encode($j->fields ?? []);
        };
        $t = $search("#{$this->u_floyd->contactId}~vnum");
        xassert_str_contains($t, "Floyd");
        $t = $search("#{$u_nonpc->contactId}~vnum");
        xassert_eqq($t, "[]");
        $this->clear_vote_tags("vnum");
    }
    // a hidden tag on a conflicted paper must not choose a THEN group's sort
    function test_hidden_tag_does_not_choose_sort() {
        $u_mjh = $this->conf->checked_user_by_email("mjh@isi.edu");
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert($p1->has_conflict($u_mjh) && !$u_mjh->can_view_tags($p1));
        $sorters = function ($u) {
            $pl = new PaperList("pl", new PaperSearch($u, "1 THEN (1 AND #discuss)"));
            return array_map(function ($s) { return $s->name; }, $pl->sorters());
        };
        xassert_eqq($sorters($u_mjh), ["id"]);
        xassert_assign($this->u_chair, "paper,action,tag\n1,tag,discuss#2\n");
        xassert_eqq($sorters($u_mjh), ["id"]);
        xassert_eqq($sorters($this->u_chair), ["#discuss"]);
        xassert_assign($this->u_chair, "paper,action,tag\n1,cleartag,discuss\n");
    }

    function test_remove_leading_wildcard_twiddle_tag() {
        $conf = $this->conf;
        $cid = $this->u_chair->contactId;
        $conf->qe("delete from PaperTag where paperId=1 and (tag=? or tag=?)", "{$cid}~wildfoo", "{$cid}~wildbar");

        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,~wildfoo\ntag,1,~wildbar\n");
        $p1 = $conf->checked_paper_by_id(1);
        $p1->load_tags();
        xassert($p1->has_tag("{$cid}~wildfoo"));
        xassert($p1->has_tag("{$cid}~wildbar"));

        // regression: a leading-wildcard remove on a user-owned tag (`~*foo`)
        // must match; a wildcard-regex refactor briefly injected an out-of-place
        // `\A` after the `user~` prefix, so the remove matched nothing
        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,~*foo#clear\n");
        $p1->load_tags();
        xassert(!$p1->has_tag("{$cid}~wildfoo"));
        xassert($p1->has_tag("{$cid}~wildbar"));

        xassert_assign($this->u_chair, "action,paper,tag\ntag,1,~wildbar#clear\n");
    }

    function test_calculate_rank() {
        // PC members rank papers with a private tag; a chair combines them
        $pids = [];
        foreach ($this->u_chair->paper_set(["where" => "timeSubmitted>0"]) as $prow) {
            if (!$prow->has_conflict($this->u_varghese)
                && !$prow->has_conflict($this->u_floyd)
                && count($pids) < 3) {
                $pids[] = $prow->paperId;
            }
        }
        xassert_eqq(count($pids), 3);
        [$a, $b, $c] = $pids;
        xassert_assign($this->u_varghese, "paper,action,tag\n{$a},tag,~crank#1\n{$b},tag,~crank#2\n{$c},tag,~crank#3\n");
        xassert_assign($this->u_floyd, "paper,action,tag\n{$a},tag,~crank#1\n{$c},tag,~crank#2\n{$b},tag,~crank#3\n");

        $jr = $this->run_tag_list_action($this->u_chair, "tag/calculate_rank", join(" ", $pids), "crank");
        xassert_eqq($jr->content["ok"], true);

        // both rank $a first, so it ranks first
        $v = [];
        foreach ($pids as $pid) {
            $v[$pid] = $this->conf->checked_paper_by_id($pid)->tag_value("crank");
            xassert($v[$pid] !== null);
        }
        xassert($v[$a] < $v[$b] && $v[$a] < $v[$c]);

        xassert_assign($this->u_chair, "paper,action,tag\nall,cleartag,crank\n");
        xassert_assign($this->u_varghese, "paper,action,tag\nall,cleartag,~crank\n");
        xassert_assign($this->u_floyd, "paper,action,tag\nall,cleartag,~crank\n");
    }

    function test_question_and_exclamation_tags() {
        // tags may end with `?` and `!`, but `!=` is an operator
        xassert_assign($this->u_chair, "paper,tag\n1,huh?\n1,wow!#2\n2,wow!#5\n2,what?!\n");
        $prow = $this->u_chair->checked_paper_by_id(1);
        xassert_eqq($prow->tag_value("huh?"), 0.0);
        xassert_eqq($prow->tag_value("wow!"), 2.0);
        xassert_assign_fail($this->u_chair, "paper,tag\n1,wow!=3\n");
        xassert_assign_fail($this->u_chair, "paper,tag\n1,wow!2\n");
        xassert_assign_fail($this->u_chair, "paper,tag\n1,a!b\n");
        xassert_assign_fail($this->u_chair, "paper,tag\n1,x?y\n");
        $tagger = new Tagger($this->u_chair);
        xassert_eqq($tagger->check_syntax("what?!"), "what?!");
        xassert_eqq($tagger->check_syntax("a!b"), false);
        xassert_eqq($tagger->check_syntax("x?y"), false);

        xassert_search($this->u_chair, "#huh?", "1");
        xassert_search($this->u_chair, "#wow!", "1 2");
        xassert_search($this->u_chair, "#wow!>3", "2");
        xassert_search($this->u_chair, "#wow!#2", "1");
        xassert_search($this->u_chair, "#what?!", "2");
        xassert_search($this->u_chair, "#wow!!=2", "2");
        xassert_search($this->u_chair, "#wow!=2", "");

        $f = Formula::make($this->u_chair, "#wow!");
        xassert($f->ok());
        $f->prepare();
        xassert_eqq($f->eval($prow, null), 2.0);
        $f = Formula::make($this->u_chair, "#wow!!=2");
        xassert($f->ok());
        $f->prepare();
        xassert_eqq($f->eval($prow, null), false);

        // a search with no matches suggests the tag
        $srch = new PaperSearch($this->u_chair, ["q" => "huh?", "t" => "s"]);
        xassert_eqq($srch->paper_ids(), []);
        xassert_eqq($srch->alternate_query(), "#huh?");

        xassert_assign($this->u_chair, "paper,action,tag\nall,cleartag,huh?\nall,cleartag,wow!\nall,cleartag,what?!\n");
    }

    /** @param string $action
     * @param string $p
     * @param string $tag
     * @return JsonResult */
    private function run_tag_list_action(Contact $user, $action, $p, $tag) {
        $qreq = TestQreq::post_page("api/searchaction", ["p" => $p, "tag" => $tag])
            ->set_user($user);
        $ssel = SearchSelection::make_papers($qreq, $user);
        $la = ListAction::lookup($action, $user, $qreq, $ssel, ListAction::F_API);
        xassert($la instanceof ListAction);
        $jr = $la->run($user, $qreq, $ssel);
        xassert($jr instanceof JsonResult);
        return $jr;
    }

    function test_define_list_action_quoted_tags() {
        // a quoted tag list is a single invalid tag, so nothing changes
        xassert_assign($this->u_chair, "paper,tag\n3,keepme\n");
        foreach (["tag/define", "tag/define_order"] as $action) {
            foreach (["\"qa qb\"" => false, "\"qa\nall\"" => false, "qa qb" => true] as $tag => $ok) {
                $jr = $this->run_tag_list_action($this->u_chair, $action, "1 2", $tag);
                xassert_eqq($jr->content["ok"], $ok);
                xassert_eqq($this->conf->checked_paper_by_id(2)->has_tag("qa"), $ok);
                xassert($this->conf->checked_paper_by_id(3)->has_tag("keepme"));
            }
            xassert_assign($this->u_chair, "paper,action,tag\nall,cleartag,qa qb\n");
        }
        xassert_assign($this->u_chair, "paper,action,tag\n3,cleartag,keepme\n");
    }

    function test_tag_list_action_formula_values() {
        // tag values may be formulas containing spaces and commas
        xassert_assign($this->u_chair, "paper,tag\n3,qa#7\n");
        $jr = $this->run_tag_list_action($this->u_chair, "tag/define", "1 2", "qa#(1 + 2), qb#(3 * 4)");
        xassert_eqq($jr->content["ok"], true);
        $prow = $this->conf->checked_paper_by_id(2);
        xassert_eqq($prow->tag_value("qa"), 3.0);
        xassert_eqq($prow->tag_value("qb"), 12.0);
        xassert(!$this->conf->checked_paper_by_id(3)->has_tag("qa"));

        $jr = $this->run_tag_list_action($this->u_chair, "tag/add", "1 2", "qc#greatest(1,5)");
        xassert_eqq($jr->content["ok"], true);
        xassert_eqq($this->conf->checked_paper_by_id(1)->tag_value("qc"), 5.0);
        xassert_eqq($this->conf->checked_paper_by_id(2)->tag_value("qa"), 3.0);

        xassert_assign($this->u_chair, "paper,action,tag\nall,cleartag,qa qb qc\n");
    }

    function test_assigntags_response() {
        $jr = call_api("=assigntags", $this->u_chair, ["tagassignment" => "1 atr#2 2 atr#1"]);
        xassert_eqq($jr->ok, true);
        xassert_eqq(count($jr->papers), 2);
        $tvs = [];
        foreach ($jr->papers as $pj) {
            $tvs[$pj->pid] = $pj->tags;
        }
        xassert_in_eqq("atr#2", $tvs[1]);
        xassert_in_eqq("atr#1", $tvs[2]);
        xassert_assign($this->u_chair, "paper,action,tag\nall,cleartag,atr\n");
    }
}
