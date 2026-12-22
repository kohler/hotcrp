<?php
// t_logentry.php -- HotCRP tests
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class LogEntry_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact */
    public $u_chair;
    /** @var Contact */
    public $u_floyd;
    /** @var Contact */
    public $u_estrin;
    /** @var int */
    private $counted = 0;
    /** @var ?HashContext */
    private $idhash;

    const N = 1000;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        // delete all log entries, insert placeholders
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_floyd = $conf->checked_user_by_email("floyd@ee.lbl.gov");
        $this->u_estrin = $conf->checked_user_by_email("estrin@usc.edu");
        $conf->qe("delete from ActionLog");
        $conf->qe("alter table ActionLog AUTO_INCREMENT = 1");
        $conf->pause_log();
        for ($i = 1; $i <= self::N; $i += 4) {
            $this->add_log($this->u_chair, $this->u_chair, $i);
            $this->add_log($this->u_floyd, $this->u_floyd, $i + 1);
            $this->add_log($this->u_estrin, $this->u_estrin, $i + 2);
            $this->add_log($this->u_chair, $this->u_floyd, $i + 3);
        }
        $conf->resume_log();
    }

    private function add_log($user, $dst_user, $i) {
        $pid = $i % 6;
        $this->conf->log_for($user, $dst_user, "Entry {$i}", $pid <= 1 ? null : $pid);
    }

    private function check_log(LogEntry $le) {
        xassert_str_starts_with($le->action, "Entry ");
        xassert(ctype_digit(substr($le->action, 6)));
        $logid = (int) substr($le->action, 6);
        xassert_eqq($le->logId, $logid);
        $pid = $logid % 6;
        xassert_eqq($le->paperId, $pid <= 1 ? null : $pid);
        if ($logid % 4 === 1 || $logid % 4 === 0) {
            xassert_eqq($le->contactId, $this->u_chair->contactId);
        } else if ($logid % 4 === 2) {
            xassert_eqq($le->contactId, $this->u_floyd->contactId);
        } else {
            xassert_eqq($le->contactId, $this->u_estrin->contactId);
        }
        if ($logid % 4 === 0) {
            xassert_eqq($le->destContactId, $this->u_floyd->contactId);
        } else {
            xassert_eqq($le->destContactId, 0);
        }
    }

    private function check_log_page(LogEntryGenerator $leg, $pn) {
        $entries = $leg->page_rows($pn);
        $first = 0;
        if (!$leg->has_filter()) {
            $first = max(self::N - ($pn - 1) * $leg->page_size(), 0);
            $last = max($first - $leg->page_size() + 1, 1);
            xassert_eqq(count($entries), $first - $last + 1);
        }
        foreach ($entries as $i => $le) {
            if (!$leg->has_filter()) {
                xassert_eqq($le->logId, $first - $i);
            }
            $this->check_log($le);
            ++$this->counted;
            if ($this->idhash) {
                hash_update($this->idhash, (string) $le->logId);
            }
        }
    }

    function test_basic_by_50() {
        $this->counted = 0;
        $leg = new LogEntryGenerator($this->u_chair, 50);
        $this->check_log_page($leg, 1);
        $this->check_log_page($leg, 2);
        $this->check_log_page($leg, 3);
        $this->check_log_page($leg, 4);
        $this->check_log_page($leg, 5);
        $this->check_log_page($leg, 6);
        $this->check_log_page($leg, 7);
        xassert_eqq($this->counted, min(7 * 50, self::N));
    }

    function test_basic_by_49() {
        $this->counted = 0;
        $leg = new LogEntryGenerator($this->u_chair, 49);
        $this->check_log_page($leg, 1);
        $this->check_log_page($leg, 2);
        $this->check_log_page($leg, 3);
        $this->check_log_page($leg, 4);
        $this->check_log_page($leg, 5);
        $this->check_log_page($leg, 6);
        $this->check_log_page($leg, 7);
        xassert_eqq($this->counted, min(7 * 49, self::N));
    }

    function test_basic_by_200() {
        $this->counted = 0;
        $this->idhash = hash_init("sha256");
        $leg = new LogEntryGenerator($this->u_chair, 200);
        $this->check_log_page($leg, 1);
        $this->check_log_page($leg, 2);
        $this->check_log_page($leg, 3);
        $this->check_log_page($leg, 4);
        $this->check_log_page($leg, 5);
        $this->check_log_page($leg, 6);
        $this->check_log_page($leg, 7);
        xassert_eqq($this->counted, self::N);
        $hash1 = hash_final($this->idhash);

        $this->counted = 0;
        $this->idhash = hash_init("sha256");
        $leg = (new LogEntryGenerator($this->u_chair, 200))
            ->set_consolidate_mail(false);
        $this->check_log_page($leg, 1);
        $this->check_log_page($leg, 2);
        $this->check_log_page($leg, 3);
        $this->check_log_page($leg, 4);
        $this->check_log_page($leg, 5);
        $this->check_log_page($leg, 6);
        $this->check_log_page($leg, 7);
        xassert_eqq($this->counted, self::N);
        xassert_eqq($hash1, hash_final($this->idhash));

        $this->counted = 0;
        $this->idhash = null;
        $leg = (new LogEntryGenerator($this->u_chair, 50))
            ->set_consolidate_mail(false);
        $this->check_log_page($leg, 10);
        $this->check_log_page($leg, 4);
        xassert_eqq($this->counted, 100);
    }

    function test_basic_by_125_filtered() {
        $this->counted = 0;
        $leg = (new LogEntryGenerator($this->u_chair, 125))
            ->set_filter(new LogEntryFilter($this->u_chair, [4 => true], true, null));
        $this->check_log_page($leg, 1);
        $this->check_log_page($leg, 2);
        $this->check_log_page($leg, 3);
        $this->check_log_page($leg, 4);
        $this->check_log_page($leg, 5);
        $this->check_log_page($leg, 6);
        $this->check_log_page($leg, 7);
        xassert_gt($this->counted, (int) (self::N / 4));
        xassert_lt($this->counted, self::N);
        $counted = $this->counted;

        $this->counted = 0;
        $leg = (new LogEntryGenerator($this->u_chair, 3000))
            ->set_filter(new LogEntryFilter($this->u_chair, [4 => true], true, null));
        $this->check_log_page($leg, 1);
        xassert_eqq($this->counted, $counted);

        $this->counted = 0;
        $leg = (new LogEntryGenerator($this->u_chair, 3000))
            ->set_consolidate_mail(false)
            ->set_filter(new LogEntryFilter($this->u_chair, [4 => true], true, null));
        $this->check_log_page($leg, 1);
        xassert_eqq($this->counted, $counted);
    }

    function test_basic_by_125_first_page() {
        $this->counted = 0;
        $leg = (new LogEntryGenerator($this->u_chair, 125))
            ->set_filter(function ($x) { return $x->logId < self::N - 500; });
        $this->check_log_page($leg, 1);
        xassert_eqq($this->counted, 125);
    }

    // A consolidated "Sent mail" row must not expose recipients or papers from
    // a bulk send that fall outside the viewer's administration: each merged
    // row is filtered, not just the first.
    function test_consolidated_mail_respects_filter() {
        $conf = $this->conf;
        $viewer = $conf->checked_user_by_email("mgbaker@cs.stanford.edu"); // not the sender
        xassert_eqq($viewer->hidden_papers, null);

        $conf->qe("delete from ActionLog");
        $conf->qe("alter table ActionLog AUTO_INCREMENT = 1");
        $conf->pause_log();
        // one bulk send spanning paper 5 (not managed) then paper 4 (managed);
        // the managed row has the higher logId, so it anchors the consolidation
        // and the unmanaged row would merge into it if unfiltered
        $conf->log_for($this->u_chair, $this->u_estrin, "Sent mail #999", 5);
        $conf->log_for($this->u_chair, $this->u_floyd, "Sent mail #999", 4);
        $conf->resume_log();

        // the viewer administers only paper 4
        $leg = (new LogEntryGenerator($viewer, 200))
            ->set_filter(new LogEntryFilter($viewer, [4 => true], true, null));
        $rows = $leg->page_rows(1);
        xassert_eqq(count($rows), 1);
        $pids = $rows[0]->paper_ids();
        $recips = array_map(function ($u) { return $u ? $u->email : "?"; },
            $leg->users_for($rows[0], "destContactId"));
        // paper 4 and its recipient are visible; paper 5 and estrin are not
        xassert(in_array(4, $pids, true));
        xassert(!in_array(5, $pids, true));
        xassert(in_array($this->u_floyd->email, $recips, true));
        xassert(!in_array($this->u_estrin->email, $recips, true));

        $conf->qe("delete from ActionLog");
        $conf->qe("alter table ActionLog AUTO_INCREMENT = 1");
    }

    // A bulk "Sent mail" send is many DB rows (one per recipient) that the
    // generator consolidates into a single display entry. When such a group
    // sits on a page boundary, the pagination signpost's logId must track the
    // group's LOWEST logId; otherwise resuming across the boundary re-shows the
    // whole send on the next page. The signpost holds a reference to the
    // consolidate_row object, so the `consolidate_row->logId` update is what
    // keeps this correct — this test guards that invariant.
    function test_consolidated_mail_pagination_no_duplicate() {
        $conf = $this->conf;
        $chair = $this->u_chair->contactId;
        $dests = [];
        foreach (["floyd@ee.lbl.gov", "estrin@usc.edu", "varghese@ccrc.wustl.edu",
                  "marina@poema.ru", "mgbaker@cs.stanford.edu"] as $e) {
            $dests[] = $conf->checked_user_by_email($e)->contactId;
        }

        $conf->qe("delete from ActionLog");
        $conf->qe("alter table ActionLog AUTO_INCREMENT = 1");
        $now = 1000000000;
        $qv = [];
        // tail entries: lowest logIds -> display positions 1000..2099
        for ($i = 0; $i < 1100; ++$i) {
            $qv[] = [null, $chair, null, null, null, $now, "Entry tail {$i}"];
        }
        // a 5-recipient "Sent mail #999" send -> one display entry at position 999,
        // straddling the ordinal-1000 signpost boundary
        foreach ($dests as $k => $d) {
            $qv[] = [null, $chair, $d, null, $k + 2, $now, "Sent mail #999"];
        }
        // head entries: highest logIds -> display positions 0..998
        for ($i = 0; $i < 999; ++$i) {
            $qv[] = [null, $chair, null, null, null, $now, "Entry head {$i}"];
        }
        $conf->qe("insert into ActionLog (ipaddr,contactId,destContactId,trueContactId,paperId,timestamp,action) values ?v", $qv);

        $leg = new LogEntryGenerator($this->u_chair, 50);
        $leg->page_rows(42);      // far page: builds the signpost at ordinal 999
        // resuming just past the boundary must NOT re-show the send
        $mail21 = [];
        foreach ($leg->page_rows(21) as $r) {
            if (str_starts_with($r->cleaned_action(), "Sent mail")) {
                $mail21[] = $r->ordinal;
            }
        }
        xassert_eqq($mail21, []);
        // it appears exactly once, at its real position, with all 5 recipients
        $mail20 = [];
        foreach ($leg->page_rows(20) as $r) {
            if (str_starts_with($r->cleaned_action(), "Sent mail")) {
                $mail20[] = [$r->ordinal, count($leg->users_for($r, "destContactId"))];
            }
        }
        xassert_eqq($mail20, [[999, 5]]);

        $conf->qe("delete from ActionLog");
        $conf->qe("alter table ActionLog AUTO_INCREMENT = 1");
    }

    // Consecutive tag messages are combined before formatting, so the
    // paper list stays last and log filters can narrow the entry
    function test_combined_tag_log_keeps_paper_list_last() {
        $conf = $this->conf;
        $maxlog = $conf->fetch_ivalue("select max(logId) from ActionLog");
        xassert_assign($this->u_chair, "paper,action,tag\n1 3,tag,zza zzb\n");
        $rows = $conf->fetch_rows("select paperId, action from ActionLog where logId>? order by logId", $maxlog);
        xassert_eqq(count($rows), 1);
        xassert_eqq($rows[0][0], null);
        xassert_eqq($rows[0][1], "Tag +#zza +#zzb (papers 1, 3)");

        // an administrator of paper 3 alone sees the entry narrowed to #3
        $leg = new LogEntryGenerator($this->u_floyd, 50);
        $leg->set_filter(new LogEntryFilter($this->u_floyd, [3 => true], true, null));
        $seen = [];
        foreach ($leg->page_rows(1) as $row) {
            if (str_starts_with($row->action, "Tag +#zza")) {
                $seen[] = [$row->paperId, $row->action];
            }
        }
        xassert_eqq($seen, [[3, "Tag +#zza +#zzb"]]);

        // clean up
        xassert_assign($this->u_chair, "paper,action,tag\n1 3,cleartag,zza zzb\n");
        $conf->qe("delete from ActionLog where logId>?", $maxlog);
    }

    function test_action_matchers_invalid_utf8() {
        $conf = $this->conf;
        $maxlog = $conf->fetch_ivalue("select max(logId) from ActionLog");
        $conf->log_for($this->u_chair, $this->u_chair, "Entry utf8");
        $nerrors = Dbl::$nerrors;
        $leg = (new LogEntryGenerator($this->u_chair, 50))->set_action_matchers(["\xFF"]);
        xassert_eqq($leg->page_rows(1), []);
        $leg->set_action_matchers(["\xFF", "utf8"]);
        xassert_eqq(count($leg->page_rows(1)), 1);
        xassert_eqq(Dbl::$nerrors, $nerrors);
        $conf->qe("delete from ActionLog where logId>?", $maxlog);
    }

    /** @param string $q
     * @return string */
    private function log_page_html($q) {
        $qreq = TestQreq::user_get($this->u_chair, ["q" => $q])->set_page("log");
        $old_main = Qrequest::$main_request;
        Qrequest::set_main_request($qreq);
        $old_test_mode = Navigation::$test_mode;
        Navigation::$test_mode = 2; // route page feedback into the output buffer
        ob_start();
        try {
            Log_Page::go($this->u_chair, $qreq);
        } catch (PageCompletion $unused) {
        } finally {
            $html = ob_get_clean();
            Navigation::$test_mode = $old_test_mode;
            Qrequest::$main_request = $old_main;
        }
        return $html;
    }

    function test_page_action_words() {
        $conf = $this->conf;
        $maxlog = $conf->fetch_ivalue("select max(logId) from ActionLog") ?? 0;
        $conf->log_for($this->u_chair, $this->u_chair, "Wordone here");
        $conf->log_for($this->u_chair, $this->u_chair, "Wordtwo over there");
        $conf->log_for($this->u_chair, $this->u_chair, "Wordthree there over");
        // words are separated by any whitespace, including form feeds;
        // quoted phrases match literally
        foreach ([
            "wordone wordtwo" => [true, true, false],
            "wordone\fwordtwo" => [true, true, false],
            "\fwordone\x0B\f\"over there\"\f" => [true, true, false],
            "wordone\"there over" => [true, false, true],
            "\"\" \f \"" => [false, false, false]
        ] as $q => $expected) {
            $html = $this->log_page_html($q);
            xassert_eqq([
                strpos($html, "Wordone here") !== false,
                strpos($html, "Wordtwo over there") !== false,
                strpos($html, "Wordthree there over") !== false
            ], $expected, $q);
        }
        $conf->qe("delete from ActionLog where logId>?", $maxlog);
    }

    function test_action_matchers_wildcards() {
        $actions = Dbl::fetch_first_columns($this->conf->dblink, "select action from ActionLog");
        foreach (["Entry 99*", "E*y 99*", "*99", "*1*2*3*", "Entry*0", "entry 5", "y**9"] as $pat) {
            $re = '{' . str_replace('\*', '.*', preg_quote($pat)) . '}i';
            $leg = (new LogEntryGenerator($this->u_chair, 3000))
                ->set_consolidate_mail(false)
                ->set_action_matchers([$pat]);
            xassert_eqq(count($leg->page_rows(1)), count(preg_grep($re, $actions)), $pat);
        }

        $t0 = microtime(true);
        $leg = (new LogEntryGenerator($this->u_chair, 50))
            ->set_action_matchers([str_repeat("*", 10) . "ty", "E*n*t*r*y*1*1*1*1*1*1*x"]);
        xassert_eqq($leg->page_rows(1), []);
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_csv_role_unlisted_pc() {
        $conf = $this->conf;
        $email = "unlisted-log@_.com";
        $conf->qe("delete from ContactInfo where email=?", $email);
        $us = new UserStatus($conf->root_user());
        $maxlog = $conf->fetch_ivalue("select max(logId) from ActionLog");
        $roles = [];
        foreach ([["unlistedpc"], ["unlistedpc", "sysadmin"], ["pc"]] as $rj) {
            $u = $us->save_user((object) ["email" => $email, "roles" => $rj]);
            xassert(!!$u, $us->full_feedback_text());
            $conf->invalidate_caches("users", "pc");
            $conf->log_for($u, null, "Unlisted role entry");
            $leg = new LogEntryGenerator($this->u_chair, 50);
            $row = $leg->page_rows(1)[0];
            xassert_eqq($row->action, "Unlisted role entry");
            $roles[] = $leg->narrow_csv_data_list($row)[0][3];
        }
        xassert_eqq($roles, ["pc", "pc sysadmin", "pc"]);

        $conf->qe("delete from ActionLog where logId>?", $maxlog);
        $conf->qe("delete from ContactInfo where email=?", $email);
        $conf->invalidate_caches("users", "pc");
    }

    function finalize() {
        $this->conf->qe("delete from ActionLog");
        $this->conf->qe("alter table ActionLog AUTO_INCREMENT = 1");
    }
}
