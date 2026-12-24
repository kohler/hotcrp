<?php
// t_assignmentset.php -- HotCRP tests
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class AssignmentSet_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_mgbaker; // pc
    /** @var Contact
     * @readonly */
    public $u_puneet; // author of #1

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_mgbaker = $conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        $this->u_puneet = $conf->checked_user_by_email("puneet@catarina.usc.edu");
    }

    /** @return bool */
    private function too_complex(AssignmentSet $aset) {
        foreach ($aset->message_list() as $mi) {
            if (str_contains($mi->message, "too long or complex"))
                return true;
        }
        return false;
    }

    function test_error_action_message_is_plain_text() {
        // a CSV-supplied `warning`/`error` message is always user text, never
        // HTML, so any format prefix is shown literally
        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("action,paper,message\nwarning,,<5><b>hello</b>\nerror,,<05><b>hello</b>\nerror,,<0>a < b\nerror,,plain\n");
        $ml = $aset->message_list();
        xassert_eqq(count($ml), 4);
        xassert_eqq($ml[0]->message, "<0><5><b>hello</b>");
        xassert_eqq($ml[1]->message, "<0><05><b>hello</b>");
        xassert_eqq($ml[2]->message, "<0><0>a < b");
        xassert_eqq($ml[3]->message, "<0>plain");
    }

    function test_invisible_paper_answers_like_missing_paper() {
        // assignment errors don't reveal whether an invisible paper exists
        $u = $this->u_puneet;
        $p2 = $this->conf->checked_paper_by_id(2);
        xassert(!$u->can_view_paper($p2));
        xassert(!$this->conf->paper_by_id(9999));
        $answer = function ($pid, $row) use ($u) {
            $aset = new AssignmentSet($u);
            $aset->parse("paper,action,user,tag,decision\n{$pid},{$row}\n");
            $msgs = [];
            foreach ($aset->message_list() as $mi) {
                $msgs[] = str_replace("#{$pid}", "#N", $mi->message);
            }
            return [$aset->has_error(), $msgs];
        };
        foreach (["tag,,fart", "decision,,,,accept", "follow,{$u->email}",
                  "lead,{$this->u_mgbaker->email}", "pref,{$u->email}",
                  "conflict,{$this->u_mgbaker->email}", "review,{$this->u_mgbaker->email}"] as $row) {
            xassert_eqq($answer(2, $row), $answer(9999, $row), $row);
        }
    }

    function test_any_user_skips_others_for_nonmanagers() {
        // `follow,any` acts on whom the user may change, and doesn't reveal
        // whether others follow
        $u = $this->u_mgbaker;
        $p3 = $this->conf->checked_paper_by_id(3);
        xassert($u->can_view_paper($p3) && !$u->can_manage($p3));
        $others = [$this->u_chair->contactId, $this->u_puneet->contactId];
        $this->conf->qe("delete from PaperWatch where paperId=3 and contactId?a", $others);
        // (a search paper field, like `#3`, reports differently from an ID)
        $answer = function ($paper) use ($u) {
            $aset = new AssignmentSet($u);
            $aset->parse("paper,action,user,following\n{$paper},follow,any,clear\n");
            return [$aset->has_error(), $aset->full_feedback_text()];
        };
        $alone = [$answer("3"), $answer("#3")];
        xassert(!$alone[0][0]);
        xassert(!$alone[1][0]);
        $this->conf->qe("insert into PaperWatch (paperId,contactId,watch) values (3,?,3),(3,?,3)", ...$others);
        xassert_eqq([$answer("3"), $answer("#3")], $alone);
        $aset = new AssignmentSet($u);
        xassert($aset->parse("paper,action,user,following\n3,follow,any,clear\n") && $aset->execute());
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperWatch where paperId=3 and contactId?a and watch!=0", $others), 2);
        $this->conf->qe("delete from PaperWatch where paperId=3 and contactId?a", $others);
    }

    function test_budget_applies_to_nonmanagers() {
        xassert_eqq((new AssignmentSet($this->u_chair))->max_cost(), null);
        xassert_eqq((new AssignmentSet($this->conf->root_user()))->max_cost(), null);
        xassert(!$this->u_mgbaker->is_manager());
        xassert_eqq((new AssignmentSet($this->u_mgbaker))->max_cost(), AssignmentSet::MAX_COST_PC);
        xassert_eqq((new AssignmentSet($this->u_puneet))->max_cost(), AssignmentSet::MAX_COST_PC);
    }

    function test_preference_rows_are_cheap() {
        // a PC member's preferences for every paper stay far under budget
        $pids = $this->u_mgbaker->paper_set(["where" => "timeSubmitted>0"])->paper_ids();
        xassert_gt(count($pids), 10);
        $rows = ["paper,action,email,preference"];
        foreach ($pids as $pid) {
            $rows[] = "{$pid},pref,mgbaker@cs.stanford.edu," . ($pid % 4 - 1);
        }
        $aset = (new AssignmentSet($this->u_mgbaker))->set_override_conflicts(true);
        $aset->parse(join("\n", $rows));
        xassert(!$this->too_complex($aset));
        xassert_le($aset->cost(), 6 * count($pids));
    }

    function test_distinct_search_cells_exhaust_budget() {
        // every distinct non-numeric paper cell runs a search
        $n = intdiv(AssignmentSet::MAX_COST_PC, AssignmentState::COST_SEARCH_MIN) + 10;
        $rows = ["paper,action,tag"];
        for ($i = 0; $i < $n; ++$i) {
            $rows[] = "\"1 OR ti:budgetprobe{$i}\",tag,budgetprobe";
        }
        $aset = new AssignmentSet($this->u_mgbaker);
        $aset->parse(join("\n", $rows));
        xassert($this->too_complex($aset));
        // searches are charged by time, so the overshoot is one search
        xassert_lt($aset->cost(), 2 * AssignmentSet::MAX_COST_PC);
        xassert(!$aset->execute());
        xassert_search($this->u_chair, "#budgetprobe", "");

        // the assign API reports the same failure
        $j = call_api("=assign", $this->u_mgbaker, TestQreq::post(["assignments" => join("\n", $rows)]));
        xassert(!$j->ok);
        xassert($this->too_complex($aset));
        xassert_search($this->u_chair, "#budgetprobe", "");
    }

    function test_wildcard_tag_removal_budget() {
        // each wildcard piece scans the paper's tag items
        $rows = ["paper,action,tag"];
        $pieces = [];
        for ($i = 0; $i < 200; ++$i) {
            $pieces[] = "budgetpiece{$i}";
        }
        $rows[] = "2,tag,\"" . join(" ", $pieces) . "\"";
        $wild = join(" ", array_fill(0, 20, "budgetq*"));
        for ($i = 0; $i < 50; ++$i) {
            $rows[] = "2,cleartag,\"{$wild}\"";
        }
        $csv = join("\n", $rows);

        $aset = new AssignmentSet($this->u_mgbaker);
        $aset->parse($csv);
        xassert($this->too_complex($aset));
        xassert(!$aset->execute());
        xassert_search($this->u_chair, "#budgetpiece0", "");

        // the same request succeeds without a budget
        $aset = (new AssignmentSet($this->u_mgbaker))->set_max_cost(null);
        $aset->parse($csv);
        xassert(!$this->too_complex($aset));
        xassert_gt($aset->cost(), AssignmentSet::MAX_COST_PC);
    }

    function test_any_user_expansion_budget() {
        // each `any` row expands to every contact added earlier
        xassert($this->conf->checked_paper_by_id(1)->has_author($this->u_puneet));
        $rows = ["paper,action,email"];
        for ($i = 0; $i < 300; ++$i) {
            $rows[] = "1,contact,budget{$i}@budget.example";
        }
        for ($i = 0; $i < 200; ++$i) {
            $rows[] = "1,clearcontact,any";
        }
        $aset = new AssignmentSet($this->u_puneet);
        $aset->parse(join("\n", $rows));
        xassert($this->too_complex($aset));
        xassert(!$aset->execute());
        xassert(!$this->conf->fresh_user_by_email("budget0@budget.example"));
    }

    function test_pc_name_resolution_budget() {
        // a user named by partial name is searched for among the PC
        $rows = ["paper,action,user,preference"];
        for ($i = 0; $i < 100; ++$i) {
            $rows[] = "1,pref,Mary,1";
        }
        $aset = (new AssignmentSet($this->u_mgbaker))->set_max_cost(500);
        $aset->parse(join("\n", $rows));
        xassert($this->too_complex($aset));
        xassert(!$aset->execute());
    }

    function test_disallowed_user_error_names_matched_user() {
        // the error names the user who matched, not the CSV's text, and
        // does not call a non-PC user a PC member
        $email = "nofollow@_.com";
        $this->conf->qe("delete from ContactInfo where email=?", $email);
        $us = new UserStatus($this->conf->root_user());
        $u = $us->save_user((object) ["email" => $email, "name" => "Nora Follow"]);
        xassert(!!$u, $us->full_feedback_text());
        xassert(!$u->can_view_paper($this->conf->checked_paper_by_id(1)));

        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("paper,action,email,name\n1,follow,{$email},Someone Else\n");
        $t = $aset->full_feedback_text();
        xassert_str_contains($t, "Nora Follow <{$email}> cannot be assigned to #1");
        xassert_not_str_contains($t, "Someone Else");
        xassert_not_str_contains($t, "PC member");

        $this->conf->qe("delete from ContactInfo where email=?", $email);
        $this->conf->invalidate_caches("users");
    }

    function test_api_assign_json() {
        // a JSON body is parsed and applied
        $j = call_api("=assign", $this->u_chair, TestQreq::post_json([
            ["paper" => 1, "action" => "tag", "tag" => "jsonassign"],
            ["paper" => 2, "action" => "tag", "tag" => "jsonassign#2"]
        ]));
        xassert_eqq($j->ok, true);
        xassert_eqq($j->assignment_count ?? null, 2);
        xassert_search($this->u_chair, "#jsonassign", "1 2");

        // so is JSON in the `assignments` parameter
        $j = call_api("=assign", $this->u_chair, TestQreq::post([
            "assignments" => json_encode([["paper" => "1 2", "action" => "cleartag", "tag" => "jsonassign"]])
        ]));
        xassert_eqq($j->ok, true);
        xassert_search($this->u_chair, "#jsonassign", "");
    }

    function test_api_assign_column_limit() {
        // `/api/assign` refuses uploads with too many columns
        $extra = [];
        for ($i = 0; $i < 2046; ++$i) {
            $extra[] = "column{$i}";
        }

        // CSV header
        $csv = "paper,action,tag," . join(",", $extra) . "\n1,tag,columnlimit\n";
        $j = call_api("=assign", $this->u_mgbaker, TestQreq::post(["assignments" => $csv]));
        xassert_eqq($j->ok, false);
        xassert_str_contains(json_encode($j->message_list ?? []), "Too many fields");

        // JSON keys, in one object or spread across objects
        $row = ["paper" => 1, "action" => "tag", "tag" => "columnlimit"];
        foreach ($extra as $k) {
            $row[$k] = "x";
        }
        $rows = [["paper" => 1, "action" => "tag", "tag" => "columnlimit"]];
        foreach ($extra as $k) {
            $rows[] = ["paper" => 1, "action" => "tag", "tag" => "columnlimit", $k => "x"];
        }
        foreach ([[$row], $rows] as $jlist) {
            $j = call_api("=assign", $this->u_mgbaker, TestQreq::post_json($jlist));
            xassert_eqq($j->ok, false);
            xassert_str_contains(json_encode($j->message_list ?? []), "Too many fields");
        }
        xassert_search($this->u_chair, "#columnlimit", "");

        // one fewer column is fine
        array_pop($extra);
        $csv = "paper,action,tag," . join(",", $extra) . "\n1,tag,columnlimit\n";
        $j = call_api("=assign", $this->u_mgbaker, TestQreq::post(["assignments" => $csv]));
        xassert_eqq($j->ok, true);
        xassert_search($this->u_chair, "#columnlimit", "1");
        xassert_assign($this->u_chair, "paper,action,tag\n1,cleartag,columnlimit\n");
    }

    function test_user_error_hides_unviewable_conflict() {
        // the generic "cannot be assigned" error names a conflict only to
        // users who can see the paper's conflicts
        $conf = $this->conf;
        $pid = 30;
        $u = $this->u_mgbaker;
        $sub = $conf->fetch_ivalue("select timeSubmitted from Paper where paperId=?", $pid);
        $old_seeall = $conf->setting("pc_seeall");
        xassert_assign($this->u_chair, "paper,action,tag\n{$pid},tag,hiddenconflict\n");
        $conf->qe("update Paper set timeSubmitted=0 where paperId=?", $pid);
        $conf->save_refresh_setting("pc_seeall", null);
        $conf->qe("insert into PaperConflict set paperId=?, contactId=?, conflictType=? on duplicate key update conflictType=?",
            $pid, $u->contactId, Conflict::CT_DEFAULT, Conflict::CT_DEFAULT);
        try {
            $prow = $conf->checked_paper_by_id($pid);
            xassert(!$u->can_view_paper($prow));
            xassert(!$u->can_view_conflicts($prow));
            // `nexttag` loads every paper carrying the tag
            $aset = new AssignmentSet($u);
            $aset->parse("paper,action,tag,following\n1,nexttag,hiddenconflict,\n{$pid},follow,,yes\n");
            xassert(!$aset->execute());
            xassert_not_str_contains($aset->full_feedback_text(), "conflict");
        } finally {
            $conf->qe("delete from PaperConflict where paperId=? and contactId=?", $pid, $u->contactId);
            $conf->qe("update Paper set timeSubmitted=? where paperId=?", $sub, $pid);
            $conf->save_refresh_setting("pc_seeall", $old_seeall);
            xassert_assign($this->u_chair, "paper,action,tag\n{$pid},cleartag,hiddenconflict\n");
        }
    }

    function test_bulkassign_applies_previewed_text() {
        // a large upload is previewed through the UTF-8 conversion filter,
        // so it must be applied through that filter too
        $old_docstore = $this->conf->opt("docstore");
        $this->conf->set_opt("docstore", tempdir() . "%h%x");
        $this->conf->refresh_settings();
        $p1 = $this->conf->checked_paper_by_id(1);
        $old_lead = $p1->leadContactId;
        try {
            $name = "bulkassign-0123456789abcdef.csv";
            file_put_contents($this->conf->docstore_tempdir() . $name,
                "\xEF\xBB\xBFaction,paper,tag,assignment,user\ntag,1,bomtest,lead,{$this->u_mgbaker->email}\n");
            $qreq = TestQreq::user_post($this->u_chair, ["saveassignment" => 1, "data_source" => $name, "p" => "1"]);
            xassert((new BulkAssign_Page($this->u_chair, $qreq))->complete_assignment(null));
            $this->conf->claim_saved_messages();
            $p1 = $this->conf->checked_paper_by_id(1);
            xassert($p1->has_tag("bomtest"));
            xassert_eqq($p1->leadContactId, $old_lead);
        } finally {
            $this->conf->qe("update Paper set leadContactId=? where paperId=1", $old_lead);
            xassert_assign($this->u_chair, "paper,action,tag\n1,cleartag,bomtest\n");
            $this->conf->set_opt("docstore", $old_docstore);
            $this->conf->refresh_settings();
        }
    }

    function test_paper_filter_obeys_token_scope() {
        // a long `clearreview` is filtered to the user's reviews only if the
        // token can see reviews; otherwise its errors would name them
        $u = $this->u_chair;
        $pids = join(" ", range(1, 25));
        $answer = function ($action, $email) use ($u, $pids) {
            $aset = new AssignmentSet($u);
            $aset->parse("paper,action,user\n\"{$pids}\",{$action},{$email}\n");
            return [$aset->has_error(), $aset->full_feedback_text()];
        };
        $reviewer = $this->u_mgbaker;
        $nonreviewer = $this->u_puneet;
        xassert_assign($u, "paper,action,user\n2,primary,{$reviewer->email}\n");
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperReview where contactId=?", $nonreviewer->contactId), 0);
        $rev_open = $this->conf->setting("rev_open");
        try {
            // (a submitted review, so that `unsubmitreview` is filtered too)
            $this->conf->save_refresh_setting("rev_open", 1);
            $rrow = save_review(2, $reviewer, ["ovemer" => 2, "revexp" => 1, "ready" => true]);
            xassert($rrow && $rrow->reviewSubmitted > 0);

            foreach (["submission:read", "submission:admin", "tag:admin", "review:admin#1"] as $scope) {
                $u->set_scope($scope);
                foreach (["clearreview", "unsubmitreview"] as $action) {
                    xassert_eqq($answer($action, $reviewer->email), $answer($action, $nonreviewer->email), "{$scope} {$action}");
                }
            }

            // tokens that can see reviews keep the filter
            $u->set_scope("review:read");
            xassert_eqq($answer("clearreview", $nonreviewer->email), [false, ""]);
            [$error, $text] = $answer("clearreview", $reviewer->email);
            xassert($error);
            preg_match_all('/submission #(\d+)/', $text, $m);
            $refused = array_map("intval", $m[1]);
            sort($refused);
            xassert_eqq($refused, array_map("intval", Dbl::fetch_first_columns($this->conf->dblink, "select distinct paperId from PaperReview where contactId=? and paperId<=25 order by paperId", $reviewer->contactId)));
            xassert_in_eqq(2, $refused);
            $u->set_scope("review:admin");
            xassert_eqq($answer("unsubmitreview", $reviewer->email), [false, ""]);
            xassert_eqq($answer("unsubmitreview", $nonreviewer->email), [false, ""]);
        } finally {
            $u->set_scope();
            $this->conf->qe("delete from PaperReview where paperId=2 and contactId=?", $reviewer->contactId);
            $this->conf->qe("delete from PaperReviewHistory where paperId=2 and contactId=?", $reviewer->contactId);
            $this->conf->save_refresh_setting("rev_open", $rev_open);
        }
    }
}
