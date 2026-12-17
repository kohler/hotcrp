<?php
// t_permission.php -- HotCRP tests
// Copyright (c) 2006-2024 Eddie Kohler; see LICENSE.

#[RequireDb("fresh")]
class Permission_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact */
    public $u_chair; // chair
    /** @var Contact */
    public $u_estrin; // pc
    /** @var Contact */
    public $u_kohler; // none
    /** @var Contact */
    public $u_marina; // pc
    /** @var Contact */
    public $u_van; // none
    /** @var Contact */
    public $u_mgbaker; // pc
    /** @var Contact */
    public $u_shenker; // pc, chair
    /** @var Contact */
    public $u_mogul;
    /** @var Contact */
    public $u_nobody;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_estrin = $conf->checked_user_by_email("estrin@usc.edu");
        $this->u_kohler = $conf->checked_user_by_email("kohler@seas.harvard.edu");
        $this->u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $this->u_van = $conf->checked_user_by_email("van@ee.lbl.gov");
        $this->u_mgbaker = $conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        $this->u_shenker = $conf->checked_user_by_email("shenker@parc.xerox.com");
        $this->u_mogul = $conf->checked_user_by_email("mogul@wrl.dec.com");
        $this->u_nobody = Contact::make($conf);
    }

    function test_search_basics() {
        xassert_search($this->u_chair, "timers", "1 21");
        xassert_search($this->u_chair, "ti:timers", "1");
        xassert_search($this->u_chair, "routing", "2 3 4 11 19 21 27");
        xassert_search($this->u_chair, "routing scalable", "4 19");
        xassert_search($this->u_chair, "ti:routing ti:scalable", "4");
        xassert_search($this->u_chair, "ti:(routing scalable)", "4");
        xassert_search($this->u_chair, "ab:routing ab:scalable", "19");
        xassert_search($this->u_chair, "ab:routing scalable", "4 19");
        xassert_search($this->u_chair, "ab:(routing scalable)", "19");
        xassert_search($this->u_chair, "many", "8 16 25 29");
        xassert_search($this->u_chair, "many applications", "8 25");
        xassert_search($this->u_chair, "\"many applications\"", "8");
        xassert_search($this->u_chair, "“many applications”", "8");
        xassert_search($this->u_chair, "“many applications“", "8");
        xassert_search_ignore_warnings($this->u_chair, "status:mis[take", "");
    }

    // check permissions on paper
    /** @param PaperInfo $paper1 */
    function check_paper1($paper1) {
        xassert_neqq($paper1, null);

        xassert($this->u_chair->can_view_paper($paper1));
        xassert($this->u_estrin->can_view_paper($paper1));
        xassert($this->u_marina->can_view_paper($paper1));
        xassert($this->u_van->can_view_paper($paper1));
        xassert(!$this->u_kohler->can_view_paper($paper1));
        xassert(!$this->u_nobody->can_view_paper($paper1));

        xassert($this->u_chair->allow_admin($paper1));
        xassert(!$this->u_estrin->allow_admin($paper1));
        xassert(!$this->u_marina->allow_admin($paper1));
        xassert(!$this->u_van->allow_admin($paper1));
        xassert(!$this->u_kohler->allow_admin($paper1));
        xassert(!$this->u_nobody->allow_admin($paper1));

        xassert($this->u_chair->is_admin($paper1));
        xassert(!$this->u_estrin->is_admin($paper1));
        xassert(!$this->u_marina->is_admin($paper1));
        xassert(!$this->u_van->is_admin($paper1));
        xassert(!$this->u_kohler->is_admin($paper1));
        xassert(!$this->u_nobody->is_admin($paper1));

        xassert($this->u_chair->can_view_tags($paper1));
        xassert(!$this->u_estrin->can_view_tags($paper1));
        xassert($this->u_marina->can_view_tags($paper1));
        xassert(!$this->u_van->can_view_tags($paper1));
        xassert(!$this->u_kohler->can_view_tags($paper1));
        xassert(!$this->u_nobody->can_view_tags($paper1));

        xassert($this->u_chair->can_view_tag($paper1, "foo"));
        xassert($this->u_chair->can_view_tag($paper1, "~foo"));
        xassert($this->u_chair->can_view_tag($paper1, $this->u_chair->contactId . "~foo"));
        xassert($this->u_chair->can_view_tag($paper1, "~~foo"));
        xassert($this->u_chair->can_view_tag($paper1, $this->u_estrin->contactId . "~foo"));
        xassert(!$this->u_estrin->can_view_tag($paper1, "foo"));
        xassert(!$this->u_estrin->can_view_tag($paper1, "~foo"));
        xassert(!$this->u_estrin->can_view_tag($paper1, $this->u_chair->contactId . "~foo"));
        xassert(!$this->u_estrin->can_view_tag($paper1, "~~foo"));
        xassert(!$this->u_estrin->can_view_tag($paper1, $this->u_estrin->contactId . "~foo"));
        xassert($this->u_marina->can_view_tag($paper1, "foo"));
        xassert($this->u_marina->can_view_tag($paper1, "~foo"));
        xassert(!$this->u_marina->can_view_tag($paper1, $this->u_chair->contactId . "~foo"));
        xassert(!$this->u_marina->can_view_tag($paper1, "~~foo"));
        xassert(!$this->u_marina->can_view_tag($paper1, $this->u_estrin->contactId . "~foo"));
        xassert($this->u_marina->can_view_tag($paper1, $this->u_marina->contactId . "~foo"));

        xassert($this->u_chair->can_edit_paper($paper1));
        xassert($this->u_estrin->can_edit_paper($paper1));
        xassert(!$this->u_marina->can_edit_paper($paper1));
        xassert($this->u_van->can_edit_paper($paper1));
        xassert(!$this->u_kohler->can_edit_paper($paper1));
        xassert(!$this->u_nobody->can_edit_paper($paper1));
    }

    /** @return string */
    function get_pcassignment_csv() {
        list($header, $texts) = ListAction::pcassignments_csv_data($this->u_chair, range(1, 30));
        $csvg = new CsvGenerator;
        return $csvg->select($header)->append($texts)->unparse();
    }

    /** @param Contact $contact
     * @param string $text
     * @param bool $override
     * @return bool */
    static function run_assignment($contact, $text, $override = false) {
        $aset = new AssignmentSet($contact);
        $aset->set_override_conflicts($override);
        $aset->parse($text);
        return $aset->execute();
    }

    function test_main() {
        ConfInvariants::test_all($this->conf);

        $this->conf->save_setting("sub_open", 1);
        $this->conf->save_setting("sub_sub", Conf::$now + 10);
        $this->conf->save_setting("rev_open", 1);
        $this->conf->refresh_settings();

        // load users
        $user_chair = $this->u_chair;
        $user_estrin = $this->u_estrin;
        $user_kohler = $this->u_kohler;
        $user_marina = $this->u_marina;
        $user_van = $this->u_van;
        $user_mgbaker = $this->u_mgbaker;
        $user_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red
        $user_varghese = $this->conf->checked_user_by_email("varghese@ccrc.wustl.edu"); // pc
        $user_wilma = $this->conf->checked_user_by_email("ojuelegba@gmail.com"); // pc
        // $user_mjh = $this->conf->checked_user_by_email("mjh@isi.edu"); // pc
        $user_pdruschel = $this->conf->checked_user_by_email("pdruschel@cs.rice.edu"); // pc
        $user_randy = $this->conf->checked_user_by_email("randy@cs.berkeley.edu"); // author
        $user_lixia = $this->conf->checked_user_by_email("lixia@cs.ucla.edu"); // pc

        // users are different
        xassert($user_chair->contactId != $user_estrin->contactId);

        $paper1 = $user_chair->checked_paper_by_id(1);
        $this->check_paper1($paper1);
        $this->check_paper1($user_estrin->checked_paper_by_id(1));
        xassert($paper1->author_user()->can_view_paper($paper1));
        xassert($paper1->author_user()->can_edit_paper($paper1));

        // grant user capability to read paper 1, check it doesn't allow PC view
        $user_capability = Contact::make($this->conf);
        xassert(!$user_capability->can_view_paper($paper1));
        $tok = AuthorView_Capability::make($paper1, AuthorView_Capability::AV_CREATE);
        $user_capability->apply_capability_text($tok->salt);
        xassert(!$user_capability->contactId);
        xassert($user_capability->can_view_paper($paper1));
        xassert(!$user_capability->allow_admin($paper1));
        xassert(!$user_capability->is_admin($paper1));
        xassert(!$user_capability->can_view_tags($paper1));
        xassert(!$user_capability->can_edit_paper($paper1));

        // rejected papers cannot be updated
        xassert($user_estrin->can_edit_paper($paper1));
        xassert_assign($user_chair, "paper,action,decision\n1,decision,no\n");
        $paper1 = $user_chair->checked_paper_by_id(1);
        xassert(!$user_estrin->can_edit_paper($paper1));

        // clear decision
        xassert_eq($paper1->outcome, -1);
        xassert_assign($user_chair, "paper,action,decision\n1,cleardecision,yes\n");
        $paper1 = $user_chair->checked_paper_by_id(1);
        xassert_eq($paper1->outcome, -1);
        xassert_assign($user_chair, "paper,action,decision\n1,cleardecision,no\n");
        $paper1 = $user_chair->checked_paper_by_id(1);
        xassert_eq($paper1->outcome, 0);

        // check `paperacc` invariant
        xassert_eq($this->conf->setting("paperacc") ?? 0, 0);
        xassert_assign($user_chair, "paper,action,decision\n1,decision,yes\n");
        xassert_eq($this->conf->setting("paperacc") ?? 0, 1);
        MailChecker::check0();
        xassert_assign($user_chair, "paper,action\n1,withdraw\n");
        MailChecker::check_db("withdraw-1-admin");
        xassert_eq($this->conf->setting("paperacc") ?? 0, 0);
        xassert_assign($user_chair, "paper,action\n1,revive\n");
        xassert_eq($this->conf->setting("paperacc") ?? 0, 1);
        xassert_assign($user_chair, "paper,action,decision\n1,cleardecision,yes\n");
        xassert_eq($this->conf->setting("paperacc") ?? 0, 0);

        // change submission date
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 5);
        $paper1 = $user_chair->checked_paper_by_id(1);
        xassert($user_chair->can_edit_paper($paper1));
        xassert(!$paper1->author_user()->can_edit_paper($paper1));
        xassert(!$user_estrin->can_edit_paper($paper1));
        xassert(!$user_marina->can_edit_paper($paper1));
        xassert(!$user_van->can_edit_paper($paper1));
        xassert(!$user_kohler->can_edit_paper($paper1));
        xassert(!$this->u_nobody->can_edit_paper($paper1));

        // role assignment works
        $paper18 = $user_mgbaker->checked_paper_by_id(18);
        xassert($this->u_shenker->is_admin($paper18));
        xassert(!$user_mgbaker->is_admin($paper1));
        xassert(!$user_mgbaker->is_admin($paper18));

        // author derivation works
        xassert($user_mgbaker->act_author_view($paper18));

        // limits are obeyed: all searches return subsets of `viewable`
        xassert_search($user_chair, ["q" => "", "t" => "s"], "1-30");
        xassert_search($this->u_shenker, ["q" => "", "t" => "s"], "1-30");
        xassert_search($user_randy, ["q" => "", "t" => "s"], "6");
        xassert_search($user_chair, ["q" => "", "t" => "a"], "");
        xassert_search($this->u_shenker, ["q" => "", "t" => "a"], "20 29 30");
        xassert_search($user_randy, ["q" => "", "t" => "a"], "6");

        // correct conflict information returned
        $j = search_json($this->u_shenker, ["q" => "1 2 3 4 5 15-18", "reviewer" => $user_mgbaker], "id conflict");
        xassert_eqq(join(";", array_keys($j)), "1;2;3;4;5;15;16;17;18");
        xassert_eqq($j[3]["conflict"], "Y");
        xassert_eqq($j[18]["conflict"], "Y");
        foreach ([1, 2, 4, 5, 15, 16, 17] as $i) {
            xassert_eqq($j[$i]["conflict"], "N");
        }

        $j = search_json($this->u_shenker, ["q" => "1 2 3 4 5 15-18", "reviewer" => $user_jon], "id conflict");
        xassert_eqq(join(";", array_keys($j)), "1;2;3;4;5;15;16;17;18");
        xassert_eqq($j[17]["conflict"], "Y");
        foreach ([1, 2, 3, 4, 5, 15, 16, 18] as $i) {
            xassert_eqq($j[$i]["conflict"], "N");
        }

        // review search
        xassert_search($user_chair, "re:estrin", "4 8 18");
        xassert_search($this->u_shenker, "re:estrin", "4 8 18");

        // normals don't see conflicted reviews
        xassert_search($user_mgbaker, "re:estrin", "4 8");

        // make reviewer identity anonymous until review completion
        $this->conf->save_refresh_setting("viewrevid", 0);
        $this->conf->refresh_settings();
        xassert_search($user_mgbaker, "re:varghese", "");

        $revreq = ["s01" => 5, "s02" => 4, "ready" => true];
        save_review(1, $user_mgbaker, $revreq);
        xassert_search($user_mgbaker, "re:varghese", "1");

        // or lead assignment
        xassert_search($user_marina, "re:varghese", "");
        xassert_assign($user_chair, "paper,lead\n1,marina\n", true);
        xassert_search($user_marina, "re:varghese", "1");
        xassert_search($user_marina, "re:\"washington\"", "1");
        xassert_search($user_marina, "re:\"washington louis\"", "1");

        // check comment identity
        xassert_eqq($this->conf->_au_seerev, null);
        xassert_eqq($this->conf->setting("rev_blind"), Conf::BLIND_ALWAYS);
        $j = call_api("=comment", $user_mgbaker, ["c" => "new", "text" => "test", "visibility" => "a", "blind" => 0], $paper1);
        xassert($j->ok);
        $cid1 = $j->comment->cid;
        $comment1 = $paper1->fetch_comments("commentId={$cid1}")[0];
        $paper1->load_comments();
        xassert(!$user_van->can_view_comment($paper1, $comment1));
        xassert(!$user_van->can_view_comment_identity($paper1, $comment1));
        xassert_eqq($user_van->new_comment_flags($paper1), 0);
        $this->conf->save_refresh_setting("cmt_author", 1);
        xassert(!$user_van->can_view_comment($paper1, $comment1));
        xassert_eqq($user_van->new_comment_flags($paper1), 0);
        // can exchange comments with reviewers only when there are author-viewable comments
        $this->conf->save_refresh_setting("au_seerev", Conf::AUSEEREV_YES);
        xassert($user_van->can_view_comment($paper1, $comment1));
        xassert_neqq($user_van->new_comment_flags($paper1), 0);
        $this->conf->save_refresh_setting("cmt_author", null);
        xassert_eqq($user_van->new_comment_flags($paper1), 0);
        xassert($user_van->can_view_comment($paper1, $comment1));
        xassert(!$user_van->can_view_comment_identity($paper1, $comment1));
        $this->conf->save_refresh_setting("rev_blind", Conf::BLIND_OPTIONAL);
        xassert($user_van->can_view_comment($paper1, $comment1));
        xassert(!$user_van->can_view_comment_identity($paper1, $comment1));
        $j = call_api("=comment", $user_mgbaker, ["c" => (string) $cid1, "text" => "test", "visibility" => "a", "blind" => 0], $paper1);
        xassert($j->ok);
        $comment1 = $paper1->fetch_comments("commentId={$cid1}")[0];
        xassert($user_van->can_view_comment_identity($paper1, $comment1));
        $this->conf->save_refresh_setting("rev_blind", null);
        xassert(!$user_van->can_view_comment_identity($paper1, $comment1));
        $this->conf->save_refresh_setting("au_seerev", null);
        xassert_eqq($this->conf->_au_seerev, null);

        // check comment/review visibility when reviews are incomplete
        $this->conf->save_refresh_setting("viewrev", Conf::VIEWREV_UNLESSINCOMPLETE);
        Contact::update_rights();
        $review1 = fresh_review($paper1, $user_mgbaker);
        xassert(!$user_wilma->has_review());
        xassert(!$user_wilma->has_outstanding_review());
        xassert($user_wilma->can_view_review($paper1, $review1));
        xassert($user_mgbaker->has_review());
        xassert($user_mgbaker->has_outstanding_review());
        xassert($user_mgbaker->can_view_review($paper1, $review1));
        xassert($user_lixia->has_review());
        xassert($user_lixia->has_outstanding_review());
        xassert(!$user_lixia->can_view_review($paper1, $review1));
        xassert($user_varghese->has_review());
        xassert($user_varghese->has_outstanding_review());
        xassert(!$user_varghese->can_view_review($paper1, $review1));
        xassert($user_marina->has_review());
        xassert($user_marina->has_outstanding_review());
        xassert($user_marina->can_view_review($paper1, $review1));
        $review2 = save_review(1, $user_lixia, $revreq);
        MailChecker::check_db("test01-save-review1B");
        xassert($user_wilma->can_view_review($paper1, $review1));
        xassert($user_wilma->can_view_review($paper1, $review2));
        xassert($user_mgbaker->can_view_review($paper1, $review1));
        xassert($user_mgbaker->can_view_review($paper1, $review2));
        xassert($user_lixia->can_view_review($paper1, $review1));
        xassert($user_lixia->can_view_review($paper1, $review2));
        xassert(!$user_varghese->can_view_review($paper1, $review1));
        xassert(!$user_varghese->can_view_review($paper1, $review2));
        xassert($user_marina->can_view_review($paper1, $review1));
        xassert($user_marina->can_view_review($paper1, $review2));

        $this->conf->save_refresh_setting("viewrev", Conf::VIEWREV_UNLESSANYINCOMPLETE);
        Contact::update_rights();
        xassert($user_wilma->can_view_review($paper1, $review1));
        xassert($user_wilma->can_view_review($paper1, $review2));
        xassert($user_mgbaker->can_view_review($paper1, $review1));
        xassert($user_mgbaker->can_view_review($paper1, $review2));
        xassert($user_lixia->can_view_review($paper1, $review1));
        xassert($user_lixia->can_view_review($paper1, $review2));
        xassert(!$user_marina->can_view_review($paper1, $review1));
        xassert(!$user_marina->can_view_review($paper1, $review2));

        self::run_assignment($user_chair, "paper,action,email\n3,primary,ojuelegba@gmail.com\n");
        xassert($user_wilma->has_outstanding_review());
        xassert(!$user_wilma->can_view_review($paper1, $review1));
        xassert(!$user_wilma->can_view_review($paper1, $review2));
        save_review(3, $user_wilma, $revreq);
        $paper3 = $this->conf->checked_paper_by_id(3);
        $rrow3 = $paper3->checked_review_by_user($user_wilma);
        xassert_eqq($rrow3->reviewStatus, ReviewInfo::RS_COMPLETED);
        xassert(!$user_wilma->has_outstanding_review());
        xassert($user_wilma->can_view_review($paper1, $review1));
        xassert($user_wilma->can_view_review($paper1, $review2));
    }

    /** @param list<Contact> $users */
    static private function check_rights_version($users) {
        Contact::update_rights();
        foreach ($users as $u) {
            $u->check_rights_version();
        }
    }

    function test_dangerous_track_mask() {
        $user_chair = $this->u_chair;
        $user_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red
        $user_marina = $this->conf->checked_user_by_email("marina@poema.ru"); // pc
        $user_pfrancis = $this->conf->checked_user_by_email("pfrancis@ntt.jp"); // pc, blue
        xassert_eqq($user_chair->contactTags, null);
        xassert_eqq($user_jon->contactTags, " red#0");
        xassert_eqq($user_marina->contactTags, null);
        xassert_eqq($user_pfrancis->contactTags, " blue#0");
        $users = [$user_chair, $user_jon, $user_marina, $user_pfrancis];

        xassert_eqq($this->conf->setting("tracks"), null);
        self::check_rights_version($users);
        xassert_eqq($user_chair->dangerous_track_mask(), 0);
        xassert_eqq($user_jon->dangerous_track_mask(), 0);
        xassert_eqq($user_marina->dangerous_track_mask(), 0);
        xassert_eqq($user_pfrancis->dangerous_track_mask(), 0);

        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"view\":\"-red\"}}");
        self::check_rights_version($users);
        xassert_eqq($user_chair->dangerous_track_mask(), 0);
        xassert_eqq($user_jon->dangerous_track_mask() & Track::FM_VIEW, Track::FM_VIEW);
        xassert_eqq($user_marina->dangerous_track_mask(), 0);
        xassert_eqq($user_pfrancis->dangerous_track_mask(), 0);

        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"view\":\"-red\"},\"_\":{\"view\":\"+blue\"}}");
        self::check_rights_version($users);
        xassert_eqq($user_chair->dangerous_track_mask(), 0);
        xassert_eqq($user_jon->dangerous_track_mask() & Track::FM_VIEW, Track::FM_VIEW);
        xassert_eqq($user_marina->dangerous_track_mask() & Track::FM_VIEW, Track::FM_VIEW);
        xassert_eqq($user_pfrancis->dangerous_track_mask(), 0);

        $this->conf->save_refresh_setting("tracks", null);
        self::check_rights_version($users);
    }

    function test_ghost_review_confers_no_track_view() {
        $user_chair = $this->u_chair;
        $user_pfrancis = $this->conf->checked_user_by_email("pfrancis@ntt.jp"); // pc, blue

        // find a paper pfrancis is unrelated to
        $pid = null;
        foreach ($this->conf->paper_set(["finalized" => true], $user_chair) as $prow) {
            $p = $this->conf->checked_paper_by_id($prow->paperId, $user_pfrancis);
            $ci = $p->contact_info($user_pfrancis);
            if ($ci->reviewType === 0
                && $ci->conflictType <= CONFLICT_MAXUNCONFLICTED
                && !$p->has_author($user_pfrancis)) {
                $pid = $prow->paperId;
                break;
            }
        }
        xassert_neqq($pid, null);

        // restrict viewing to PC members tagged red; pfrancis is blue
        $this->conf->save_refresh_setting("tracks", 1, json_encode_db(["_" => ["view" => "+red"]]));
        // chair records a tentative (ghost) review assignment for pfrancis
        self::run_assignment($user_chair, "paper,action,email,ghost\n{$pid},primary,pfrancis@ntt.jp,yes\n", true);
        $user_pfrancis = $this->conf->checked_user_by_email("pfrancis@ntt.jp");

        // the ghost confers no rights on pfrancis: the paper stays invisible on
        // every path, including review-keyword search (which loads review
        // signatures rather than the masked myReviewPermissions)
        $ppf = $this->conf->checked_paper_by_id($pid, $user_pfrancis);
        xassert(!$user_pfrancis->can_view_paper($ppf));
        xassert(!in_array($pid, (new PaperSearch($user_pfrancis, ""))->paper_ids(), true));
        xassert(!in_array($pid, (new PaperSearch($user_pfrancis, "re:any"))->paper_ids(), true));
        xassert(!in_array($pid, (new PaperSearch($user_pfrancis, "re:none OR re:any"))->paper_ids(), true));

        // but a manager can still find the ghost assignment through search
        xassert(in_array($pid, (new PaperSearch($user_chair, "re:pfrancis@ntt.jp"))->paper_ids(), true));

        self::run_assignment($user_chair, "paper,action,email\n{$pid},clearreview,pfrancis@ntt.jp\n", true);
        $this->conf->save_refresh_setting("tracks", null);
    }

    function test_tags() {
        $user_chair = $this->u_chair;
        $user_mgbaker = $this->u_mgbaker;
        $user_estrin = $this->u_estrin;
        $user_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red
        $user_varghese = $this->conf->checked_user_by_email("varghese@ccrc.wustl.edu"); // pc

        // set up some tags and tracks
        self::run_assignment($user_chair, "paper,tag\n3 9 13 17,green\n", true);
        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"assrev\":\"-red\"}}");
        $paper13 = $user_jon->checked_paper_by_id(13);
        xassert(!$paper13->has_author($user_jon));
        xassert(!$paper13->has_reviewer($user_jon));
        xassert(!$this->conf->check_tracks($paper13, $user_jon, Track::ASSREV));
        xassert($user_jon->can_view_paper($paper13));
        xassert(!$user_jon->pc_track_assignable($paper13));
        xassert(!$user_jon->pc_assignable($paper13));

        // tag searches
        xassert_search($user_chair, "#green", "3 9 13 17");
        Dbl::qe("insert into PaperTag (paperId,tag,tagIndex) values (1,?,10), (1,?,5), (2,?,3)",
                $user_jon->contactId . "~vote", $this->u_marina->contactId . "~vote", $this->u_marina->contactId . "~vote");
        xassert_search($user_jon, "#~vote", "1");
        xassert_search($user_jon, "#~vote≥10", "1");
        xassert_search($user_jon, "#~vote>10", "");
        xassert_search($user_jon, "#~vote=10", "1");
        xassert_search($user_jon, "#~vote<10", "");
        xassert_search($user_jon, "#~v*", "1");
        xassert_search($this->u_marina, "#~vote", "2 1");
        xassert_search($this->u_marina, "#~vote≥5", "1");
        xassert_search($this->u_marina, "#~vote>5", "");
        xassert_search($this->u_marina, "#~vote=5", "1");
        xassert_search($this->u_marina, "#~vote<5", "2");
        xassert_search($user_chair, "#marina~vote", "2 1");
        xassert_search($user_chair, "#red~vote", "1");

        // assign some tags using AssignmentSet interface
        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(true);
        $assignset->parse("paper,action,tag,index
1-9,tag,g*#clear
2,tag,green,1\n");
        xassert_search($user_chair, "#green", "3 9 13 17");
        $assignset->execute();
        xassert_search($user_chair, "#green", "13 17 2");
        xassert_search($user_chair, "#green>0", "2");
        xassert_search($user_chair, "#green=1", "2");
        xassert_search($user_chair, "#green=0", "13 17");

        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(true);
        $assignset->parse("paper,action,tag,index
1,tag,~vote,clear
2,tag,marina~vote,clear\n");
        xassert_eqq($assignset->full_feedback_text(), "");
        $assignset->execute();
        xassert_search($user_chair, "#any~vote", "1");

        // check \v in AssignmentSet
        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(true);
        $assignset->parse("paper,action,tag\n1,tag,fun#clear)nofun#clear\n");
        xassert_eqq($assignset->full_feedback_text(), "Invalid tag ‘)nofun#clear’\n");
        $assignset->execute();

        // check AssignmentSet conflict checking
        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,email\n1,pri,estrin@usc.edu\n");
        xassert_eqq($assignset->full_feedback_text(), "Deborah Estrin <estrin@usc.edu> cannot review #1 because they are conflicted\n");
        $assignset->execute();
        assert_query("select email from PaperReview r join ContactInfo c on (c.contactId=r.contactId) where paperId=1 order by email", "lixia@cs.ucla.edu\nmgbaker@cs.stanford.edu\nvarghese@ccrc.wustl.edu");

        // check AssignmentSet error messages and landmarks
        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,email\n1,pri,estrin@usc.edu\n", "fart.txt");
        xassert_eqq($assignset->full_feedback_text(), "fart.txt:2: Deborah Estrin <estrin@usc.edu> cannot review #1 because they are conflicted\n");
        xassert(!$assignset->execute());

        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,email,landmark\n1,pri,estrin@usc.edu,butt.txt:740\n", "fart.txt");
        xassert_eqq($assignset->full_feedback_text(), "butt.txt:740: Deborah Estrin <estrin@usc.edu> cannot review #1 because they are conflicted\n");
        xassert(!$assignset->execute());

        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,email,landmark,message\n1,pri,estrin@usc.edu,butt.txt:740\n1,error,none,butt.txt/10,GODDAMNIT", "fart.txt");
        xassert_eqq($assignset->full_feedback_text(), "butt.txt/10: GODDAMNIT\nbutt.txt:740: Deborah Estrin <estrin@usc.edu> cannot review #1 because they are conflicted\n");
        xassert(!$assignset->execute());

        xassert_search($user_chair, "#testo", "");
        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,tag,message,landmark\n1,tag,testo,,butt.txt:740\n1,error,,GODDAMNIT,butt.txt/10", "fart.txt");
        xassert_eqq($assignset->full_feedback_text(), "butt.txt/10: GODDAMNIT\n");
        xassert(!$assignset->execute());

        xassert_search($user_chair, "#testo", "");
        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,tag,message,landmark\n1,tag,testo,,butt.txt:740\n1,warning,,GODDAMNIT,butt.txt/10", "fart.txt");
        xassert_eqq($assignset->full_feedback_text(), "butt.txt/10: GODDAMNIT\n");
        xassert($assignset->execute());

        xassert_search($user_chair, "#testo", "1");
        xassert_assign($user_chair, "paper,tag\n1,testo#clear");

        $assignset = (new AssignmentSet($user_chair))->set_override_conflicts(false);
        $assignset->parse("paper,action,email,landmark,message\n,error,none,butt.txt/10,GODDAMNIT", "fart.txt");
        xassert_eqq($assignset->full_feedback_text(), "butt.txt/10: GODDAMNIT\n");
        xassert(!$assignset->execute());

        // more AssignmentSet conflict checking
        xassert_search($user_chair, "#fart", "");
        $assignset = (new AssignmentSet($this->u_estrin))->set_override_conflicts(false);
        $assignset->parse("paper,tag
        1,fart
        2,fart\n");
        xassert_eqq($assignset->full_feedback_text(), "You have a conflict with #1\n");

        xassert_assign($this->u_estrin, "paper,tag\n2,fart\n");
        xassert_search($user_chair, "#fart", "2");

        xassert_assign($user_chair, "paper,tag\n1,#fart\n");
        xassert_search($user_chair, "#fart", "1 2");
        xassert_search($this->u_estrin, "#fart", "2");

        // check twiddle tags
        xassert_assign($user_chair, "paper,tag\n1,~fart\n1,~~fart\n1,varghese~fart\n1,mjh~fart\n");
        $paper1 = $user_chair->checked_paper_by_id(1);
        xassert_eqq(paper_tag_normalize($paper1),
                    "fart chair~fart mjh~fart varghese~fart jon~vote#10 marina~vote#5 ~~fart");
        xassert_search($user_chair, "#~~*art", "1");

        xassert_assign($user_chair, "paper,tag\n1,all#none\n");
        $paper1->load_tags();
        xassert_eqq(paper_tag_normalize($paper1),
                    "mjh~fart varghese~fart jon~vote#10 marina~vote#5");

        xassert_assign($user_chair, "paper,tag\n1,fart\n");
        $paper1->load_tags();
        xassert_eqq(paper_tag_normalize($paper1),
                    "fart mjh~fart varghese~fart jon~vote#10 marina~vote#5");

        xassert_assign($user_varghese, "paper,tag\n1,all#clear\n1,~green\n");
        $paper1->load_tags();
        xassert_eqq(paper_tag_normalize($paper1),
                    "mjh~fart varghese~green jon~vote#10 marina~vote#5");

        xassert_assign($user_chair, "paper,tag\nall,fart#clear\n1,fart#4\n2,fart#5\n3,fart#6\n", true);
        xassert_search($user_chair, "order:fart", "1 2 3");
        xassert_eqq(search_text_col($user_chair, "order:fart", "tagval:fart"), "1 4\n2 5\n3 6\n");

        xassert_assign($user_chair, "action,paper,tag\nnexttag,6,fart\nnexttag,5,fart\nnexttag,4,fart\n", true);
        xassert_search($user_chair, "order:fart", "1 2 3 6 5 4");

        xassert_assign($user_chair, "action,paper,tag\nseqnexttag,7,fart#3\nseqnexttag,8,fart\n", true);
        xassert_search($user_chair, "order:fart", "1 2 3 6 5 4 7 8");

        xassert_assign($user_chair, "action,paper,tag\ncleartag,8,fArt\n", true);
        xassert_search($user_chair, "order:fart", "1 2 3 6 5 4 7");

        xassert_assign($user_chair, "action,paper,tag\ntag,8,fArt#2\n", true);
        xassert_search($user_chair, "order:fart", "8 1 2 3 6 5 4 7");

        $paper8 = $user_chair->checked_paper_by_id(8);
        xassert_eqq($paper8->tag_value("fart"), 2.0);
        xassert_str_contains($paper8->all_tags_text(), " fArt#");

        xassert_assign($user_chair, "action,paper,tag\ntag,8,fArt#(pid+104)\n", true);
        $paper8 = $user_chair->checked_paper_by_id(8);
        xassert_eqq($paper8->tag_value("fart"), 112.0);

        xassert_assign($user_chair, "action,paper,tag\ntag,8 9 10,fArt#(pid + 105) fart2#(1==1)\n", true);
        xassert_eqq(paper_tag_normalize($user_chair->checked_paper_by_id(8)), "fArt#113 fart2");
        xassert_eqq(paper_tag_normalize($user_chair->checked_paper_by_id(9)), "fArt#114 fart2");
        xassert_eqq(paper_tag_normalize($user_chair->checked_paper_by_id(10)), "fArt#115 fart2");

        xassert_assign($user_chair, "action,paper,tag\ntag,8 9 10,fArt#(pid<9 ? 4.5: false) fart2#clear\n", true);
        xassert_eqq(paper_tag_normalize($user_chair->checked_paper_by_id(8)), "fArt#4.5");
        xassert_eqq(paper_tag_normalize($user_chair->checked_paper_by_id(9)), "");
        xassert_eqq(paper_tag_normalize($user_chair->checked_paper_by_id(10)), "");

        // defined tags: chair
        xassert_assign($user_varghese, "paper,tag\n1,chairtest\n");
        xassert_search($user_varghese, "#chairtest", "1");
        xassert_assign($user_varghese, "paper,tag\n1,chairtest#clear\n");
        xassert_search($user_varghese, "#chairtest", "");

        xassert_eqq($this->conf->setting_data("tag_chair"), "accept pcpaper reject");
        $this->conf->save_refresh_setting("tag_chair", 1, "accept chairtest pcpaper reject");
        xassert_assign($user_chair, "paper,tag\n1,chairtest\n", true);
        xassert_search($user_chair, "#chairtest", "1");
        xassert_search($user_varghese, "#chairtest", "1");
        xassert_assign_fail($user_varghese, "paper,tag\n1,chairtest#clear\n");
        xassert_search($user_varghese, "#chairtest", "1");

        // pattern tags: chair
        xassert_assign($user_varghese, "paper,tag\n1,chairtest1\n");
        xassert_search($user_varghese, "#chairtest1", "1");
        xassert_assign($user_varghese, "paper,tag\n1,chairtest1#clear\n");
        xassert_search($user_varghese, "#chairtest1", "");

        $this->conf->save_refresh_setting("tag_chair", 1, "accept chairtest chairtest* pcpaper reject");
        $ct = $this->conf->tags()->find("chairtest0");
        xassert(!!$ct);
        xassert_assign($user_chair, "paper,tag\n1,chairtest1\n", true);
        xassert_search($user_chair, "#chairtest1", "1");
        xassert_search($user_varghese, "#chairtest1", "1");
        xassert_assign_fail($user_varghese, "paper,tag\n1,chairtest1#clear\n");
        xassert_search($user_varghese, "#chairtest1", "1");

        // pattern tag merging
        $this->conf->save_refresh_setting("tag_hidden", 1, "chair*");
        $ct = $this->conf->tags()->find("chairtest0");
        xassert($ct && $ct->is(TagInfo::TF_READONLY) && $ct->is(TagInfo::TF_HIDDEN));

        // colon tag setting
        xassert(!$this->conf->setting("has_colontag"));
        xassert_assign($user_chair, "paper,tag\n1,:poop:\n", true);
        xassert(!!$this->conf->setting("has_colontag"));
        xassert_assign($user_chair, "paper,tag\n1,:poop:#clear\n", true);

        // NOT searches
        xassert_search($user_chair, "#fart", "1 8 2 3 6 5 4 7");
        xassert_search($user_chair, "tag:#fart", "1 2 3 4 5 6 7 8");
        xassert_search($user_chair, "tag:fart", "1 2 3 4 5 6 7 8");
        xassert_search($user_chair, "NOT #fart", "9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_search($user_chair, "-#fart", "9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");

        // Check all tags
        xassert_search($user_chair, "#none", "9 10 11 12 14 15 16 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_assign($user_chair, "paper,tag\n9,~private\n10,~~chair\n");
        xassert_search($user_chair, "#none", "11 12 14 15 16 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_search($user_mgbaker, "#none", "3 9 10 11 12 14 15 16 18 19 20 21 22 23 24 25 26 27 28 29 30");

        // restore chair tag settings
        $this->conf->save_refresh_setting("tag_chair", 1, "accept pcpaper reject");
        $this->conf->save_refresh_setting("tag_hidden", null);
    }

    function test_review_rounds() {
        $user_chair = $this->u_chair;

        // round searches
        xassert_search($user_chair, "re:huitema", "8 10 13");
        xassert_search($user_chair, "re:huitema round:R1", "13");
        xassert_search($user_chair, "round:R1", "12 13 17");
        xassert_search($user_chair, "round:R1 re:any", "12 13 17");
        xassert_search($user_chair, "round:R1:>=0", "1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");

        xassert_assign($user_chair, "action,paper,user,round\nclearreview,all,huitema,R1\n", true);
        xassert_search($user_chair, "re:huitema", "8 10");

        xassert_assign($user_chair, "action,paper,user,round\nprimary,13,huitema,R1\n", true);
        xassert_search($user_chair, "round:R1 re:huitema", "13");

        xassert_assign($user_chair, "action,paper,user,round\nprimary,13,huitema,R2\n", true);
        xassert_search($user_chair, "round:R1:huitema", "");
        xassert_search($user_chair, "round:R2:huitema", "13");

        xassert_assign($user_chair, "action,paper,user,round\nprimary,13,huitema,:R1\n", true);
        xassert_search($user_chair, "round:R1:huitema", "");
        xassert_search($user_chair, "round:R2:huitema", "13");
        xassert_search($user_chair, "round:unnamed:huitema", "8 10");

        xassert_assign($user_chair, "action,paper,user,round\nprimary,13,huitema,unnamed\n", true);
        xassert_search($user_chair, "round:R1:huitema", "");
        xassert_search($user_chair, "round:R2:huitema", "");
        xassert_search($user_chair, "round:unnamed:huitema", "8 10 13");

        xassert_assign($user_chair, "action,paper,user,round\nprimary,13,huitema,:R1\n", true);
        xassert_search($user_chair, "round:R1:huitema", "");
        xassert_search($user_chair, "round:R2:huitema", "");
        xassert_search($user_chair, "round:unnamed:huitema", "8 10 13");

        xassert_assign($user_chair, "action,paper,user,round\nprimary,13,huitema,R1\n", true);
        xassert_search($user_chair, "round:R1:huitema", "13");
        xassert_search($user_chair, "round:R2:huitema", "");
        xassert_search($user_chair, "round:unnamed:huitema", "8 10");

        // search combinations
        xassert_search($user_chair, "re:huitema", "8 10 13");
        xassert_search($user_chair, "8 10 13 re:huitema", "8 10 13");
    }

    function test_comment_search() {
        $this->conf->save_refresh_setting("viewrevid", 1);
        Contact::update_rights();

        $paper1 = $this->u_chair->checked_paper_by_id(1);
        $paper2 = $this->u_chair->checked_paper_by_id(2);
        $paper18 = $this->u_chair->checked_paper_by_id(18);
        xassert($this->u_mgbaker->new_comment_flags($paper2) !== 0);
        xassert($this->u_mgbaker->new_comment_flags($paper18) === 0);
        xassert($this->u_marina->new_comment_flags($paper1) !== 0);
        xassert($this->u_marina->new_comment_flags($paper18) !== 0);
        xassert_search($this->u_chair, "cmt:any", "1");
        xassert_search($this->u_chair, "has:comment", "1");
        xassert_search($this->u_chair, "has:response", "");
        xassert_search($this->u_chair, "has:author-comment", "1");
        $j = call_api("=comment", $this->u_marina, ["c" => "new", "text" => "test", "visibility" => "a", "blind" => 0], $paper18);
        xassert($j->ok);
        xassert_search($this->u_chair, "cmt:any", "1 18");
        xassert_search($this->u_chair, "cmt:any>1", "");
        $j = call_api("=comment", $this->u_marina, ["c" => "new", "text" => "test", "visibility" => "a", "blind" => 0, "tags" => "redcmt"], $paper18);
        xassert($j->ok);
        xassert_search($this->u_chair, "cmt:any>1", "18");
        xassert_search($this->u_chair, "cmt:jon", "");
        xassert_search($this->u_chair, "cmt:marina", "18");
        xassert_search($this->u_chair, "cmt:marina>1", "18");
        xassert_search($this->u_chair, "cmt:#redcmt", "18");
    }

    function test_comment_search_hidden_identity() {
        $this->conf->save_refresh_setting("viewrev", Conf::VIEWREV_ALWAYS);
        $this->conf->save_refresh_setting("viewrevid", Conf::VIEWREV_NEVER);
        Contact::update_rights();

        // estrin can view marina’s comment on paper 18, but not its identity
        $paper18 = $this->u_estrin->checked_paper_by_id(18);
        $crow = null;
        foreach ($paper18->viewable_comment_skeletons($this->u_estrin, false) as $c) {
            if ($c->contactId === $this->u_marina->contactId) {
                $crow = $c;
            }
        }
        xassert(!!$crow);
        xassert(!$this->u_estrin->can_view_comment_identity($paper18, $crow));

        xassert_search($this->u_estrin, "18 cmt:any", "18");
        xassert_search($this->u_estrin, "cmt:marina", "");
        xassert_search($this->u_chair, "cmt:marina", "18");

        $this->conf->save_refresh_setting("viewrevid", 1);
        Contact::update_rights();
        xassert_search($this->u_estrin, "cmt:marina", "18");

        $this->conf->save_refresh_setting("viewrev", null);
        Contact::update_rights();
    }

    function test_comment_notification() {
        $paper2 = $this->u_chair->checked_paper_by_id(2);
        xassert($paper2->has_reviewer($this->u_chair));
        MailChecker::clear();
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "test", "visibility" => "p", "topic" => "paper", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment2");
        xassert_search($this->u_chair, "has:comment", "1 2 18");
        xassert_search($this->u_chair, "has:response", "");
        xassert_search($this->u_chair, "has:author-comment", "1 18");

        // if cannot see comment identity, then do not combine mails
        $this->conf->save_refresh_setting("viewrevid", null);
        $this->conf->save_refresh_setting("cmt_revid", 1);
        Contact::update_rights();

        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "my identity should be hidden", "visibility" => "p", "topic" => "paper", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment2-noid");

        $this->conf->save_refresh_setting("viewrevid", 1);
        $this->conf->save_refresh_setting("cmt_revid", null);
        Contact::update_rights();

        // turn off chair notification and insert comment
        $this->conf->qe("insert into PaperWatch (paperId, contactId, watch) values (2,?,?) ?U on duplicate key update watch=?U(watch)", $this->u_chair->contactId, Contact::WATCH_REVIEW_EXPLICIT);
        $paper2->load_watch();
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "second test", "visibility" => "p", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("Permission_Tester::test_comment_notification-3");

        // explicit mention overrides no-notification
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "third test, @Jane Chair", "visibility" => "p", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("Permission_Tester::test_comment_notification-4");

        // restore watch
        $this->conf->qe("delete from PaperWatch where paperId=2 and contactId=?", $this->u_chair->contactId);
    }

    function test_viewrev() {
        $paper2 = $this->u_chair->checked_paper_by_id(2);
        $user_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red
        $user_pdruschel = $this->conf->checked_user_by_email("pdruschel@cs.rice.edu"); // pc

        $this->conf->save_refresh_setting("viewrev", Conf::VIEWREV_AFTERREVIEW);
        Contact::update_rights();

        $review2a = fresh_review($paper2, $user_jon);
        xassert(!$review2a->reviewSubmitted && !$review2a->reviewAuthorSeen);
        xassert($review2a->reviewOrdinal === 0);
        xassert($user_jon->can_view_review($paper2, $review2a));
        xassert(!$user_pdruschel->can_view_review($paper2, $review2a));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $review2a));

        $revreq = ["s01" => 5, "s02" => 4, "ready" => true];
        $review2a = save_review(2, $user_jon, $revreq);
        MailChecker::check0();
        xassert($review2a->reviewSubmitted && !$review2a->reviewAuthorSeen);
        xassert($review2a->reviewOrdinal === 1);
        xassert($user_jon->can_view_review($paper2, $review2a));
        xassert(!$user_pdruschel->can_view_review($paper2, $review2a));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $review2a));

        $review2b = save_review(2, $user_pdruschel, $revreq);
        MailChecker::check_db("test01-review2B");
        xassert($user_jon->can_view_review($paper2, $review2a));
        xassert($user_pdruschel->can_view_review($paper2, $review2a));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $review2a));

        self::run_assignment($this->u_chair, "paper,action,email\n2,secondary,mgbaker@cs.stanford.edu\n");
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === 1);
        xassert(!$this->u_mgbaker->can_view_review($paper2, $review2a));

        $user_external = Contact::make_keyed($this->conf, ["email" => "external@_.com", "name" => "External Reviewer"])->store();
        $this->u_mgbaker->assign_review(2, $user_external, REVIEW_EXTERNAL);
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === -1);
        xassert(!$this->u_mgbaker->can_view_review($paper2, $review2a));
        $review2c = fresh_review($paper2, $user_external);
        xassert(!$this->u_mgbaker->can_view_review($paper2, $review2c));
        $review2c = save_review(2, $user_external, $revreq);
        MailChecker::check_db("test01-review2C");
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === 0);
        xassert($this->u_mgbaker->can_view_review($paper2, $review2a));
        xassert($this->u_mgbaker->can_view_review($paper2, $review2c));

        xassert_search($this->u_chair, "2 AND re:4", "2");

        // Previous notifications did not include chair because chair's own
        // review was incomplete. Changing chair watch should change
        // notification
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Do not notify chair", "visibility" => "r", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment7");

        $this->conf->qe("insert into PaperWatch (paperId, contactId, watch) values (?,?,?) ?U on duplicate key update watch=?U(watch)", $paper2->paperId, $this->u_chair->contactId, Contact::WATCH_REVIEW_EXPLICIT | Contact::WATCH_REVIEW);
        $paper2->load_watch();
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Do notify chair", "visibility" => "r", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment8");

        $this->conf->qe("delete from PaperWatch where paperId=? and contactId=?", $paper2->paperId, $this->u_chair->contactId);
        $paper2->load_watch();
        $this->u_chair->set_prop("defaultWatch", Contact::WATCH_REVIEW | Contact::WATCH_REVIEW_MANAGED);
        $this->u_chair->save_prop();
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Do notify chair #2", "visibility" => "r", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment9");

        $this->u_chair->set_prop("defaultWatch", Contact::WATCH_REVIEW);
        $this->u_chair->save_prop();
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Do not notify chair #2", "visibility" => "r", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment10");

        $revreq = ["s01" => 5, "s02" => 4, "ready" => true];
        save_review(2, $this->u_chair, $revreq);
        MailChecker::check_db("test01-review2D");

        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Do notify chair #3", "visibility" => "r", "blind" => 0], $paper2);
        xassert($j->ok);
        MailChecker::check_db("test01-comment11");
    }

    function test_viewrev_none() {
        $paper2 = $this->u_chair->checked_paper_by_id(2);
        $u_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red
        $u_pdru = $this->conf->checked_user_by_email("pdruschel@cs.rice.edu"); // pc
        $u_ext = $this->conf->checked_user_by_email("external@_.com");

        $r2chair = $paper2->review_by_user($this->u_chair);
        $r2jon = $paper2->review_by_user($u_jon);
        $r2pdru = $paper2->review_by_user($u_pdru);
        $r2ext = $paper2->review_by_user($u_ext);

        xassert($this->u_chair->can_view_review($paper2, $r2chair));
        xassert($u_jon->can_view_review($paper2, $r2chair));
        xassert($u_pdru->can_view_review($paper2, $r2chair));
        xassert($this->u_mgbaker->can_view_review($paper2, $r2chair));
        xassert($u_ext->can_view_review($paper2, $r2chair));

        $this->conf->save_refresh_setting("viewrev", -1);
        Contact::update_rights();

        xassert($this->u_chair->can_view_review($paper2, $r2chair));
        xassert(!$u_jon->can_view_review($paper2, $r2chair));
        xassert(!$u_pdru->can_view_review($paper2, $r2chair));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $r2chair));

        xassert($this->u_chair->can_view_review($paper2, $r2jon));
        xassert($u_jon->can_view_review($paper2, $r2jon));
        xassert(!$u_pdru->can_view_review($paper2, $r2jon));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $r2jon));

        xassert($this->u_chair->can_view_review($paper2, $r2pdru));
        xassert(!$u_jon->can_view_review($paper2, $r2pdru));
        xassert($u_pdru->can_view_review($paper2, $r2pdru));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $r2pdru));

        xassert($this->u_chair->can_view_review($paper2, $r2ext));
        xassert(!$u_jon->can_view_review($paper2, $r2ext));
        xassert(!$u_pdru->can_view_review($paper2, $r2ext));
        xassert(!$this->u_mgbaker->can_view_review($paper2, $r2ext));

        $this->conf->save_refresh_setting("viewrev", null);
        Contact::update_rights();
    }

    function test_assign_review_retype() {
        xassert_search($this->u_chair, "re:mgbaker", "1 2 13 17");
        xassert_search($this->u_chair, "re:sec:mgbaker", "2");
        xassert_search($this->u_chair, "sec:any", "2");
        xassert_search($this->u_chair, "has:sec", "2");
        xassert_search($this->u_chair, "sec:mgbaker", "2");
        xassert_search($this->u_chair, "re:pri:mgbaker", "1 13 17");
        $paper2 = $this->conf->checked_paper_by_id(2);
        xassert($paper2->timeSubmitted > 0);
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert_eqq($review2d->reviewType, REVIEW_SECONDARY);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === 0);

        // mgbaker secondary -> primary
        $assignset = new AssignmentSet($this->u_chair);
        $assignset->parse("action,paper,email,reviewtype\nreview,all,mgbaker@cs.stanford.edu,secondary:primary\n");
        xassert_eqq($assignset->full_feedback_text(), "");
        xassert($assignset->execute());

        xassert_search($this->u_chair, "re:sec:mgbaker", "");
        xassert_search($this->u_chair, "re:pri:mgbaker", "1 2 13 17");
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert_eqq($review2d->reviewType, REVIEW_PRIMARY);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === 1);

        // mgbaker primary -> secondary
        xassert_assign($this->u_chair, "action,paper,email,reviewtype\nreview,2,mgbaker@cs.stanford.edu,primary:secondary\n");

        xassert_search($this->u_chair, "re:sec:mgbaker", "2");
        xassert_search($this->u_chair, "re:pri:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "sec:any", "2");
        xassert_search($this->u_chair, "has:sec", "2");
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert_eqq($review2d->reviewType, REVIEW_SECONDARY);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === 0);

        // no change to assignment
        $old_pcassignments = $this->get_pcassignment_csv();
        xassert_assign($this->u_chair, $old_pcassignments);
        xassert_eqq($this->get_pcassignment_csv(), $old_pcassignments);
        $review2d = fresh_review($paper2, $this->u_mgbaker);
        xassert_eqq($review2d->reviewType, REVIEW_SECONDARY);
        xassert(!$review2d->reviewSubmitted);
        xassert($review2d->reviewNeedsSubmit === 0);

        // another secondary -> primary
        xassert_search($this->u_chair, "sec:any", "2");
        xassert_search($this->u_chair, "has:sec", "2");
        xassert_search($this->u_chair, "2 AND pri:mgbaker", "");
        xassert_assign($this->u_chair, "action,paper,email,reviewtype\nreview,any,any,secondary:primary");
        xassert_search($this->u_chair, "sec:any", "");
        xassert_search($this->u_chair, "has:sec", "");
        xassert_search($this->u_chair, "2 AND pri:mgbaker", "2");
        xassert_search($this->u_chair, "pri:mgbaker", "1 2 13 17");

        // `any` does not change type
        xassert_assign($this->u_chair, "action,paper,email,reviewtype\nreview,any,mgbaker,any");
        xassert_search($this->u_chair, "pri:mgbaker", "1 2 13 17");

        // any -> pcreview
        xassert_assign($this->u_chair, "action,paper,email,reviewtype\nreview,any,mgbaker,any:pcreview");
        xassert_search($this->u_chair, "pri:mgbaker", "");
        xassert_search($this->u_chair, "re:opt:mgbaker", "1 2 13 17");

        // any -> external does nothing
        xassert_assign($this->u_chair, "action,paper,email,reviewtype\nreview,any,mgbaker,any:external");
        xassert_search($this->u_chair, "re:opt:mgbaker", "1 2 13 17");

        // back to primary
        xassert_assign($this->u_chair, "action,paper,email,reviewtype\nreview,all,mgbaker,any:pri\nreview,2,mgbaker,any:sec");
        xassert_search($this->u_chair, "pri:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "sec:mgbaker", "2");
        xassert_search($this->u_chair, "re:opt:mgbaker", "");
        ConfInvariants::test_all($this->conf);
    }

    function test_assign_review_round() {
        xassert_search($this->u_chair, "re:R1", "12 13 17");
        xassert_search($this->u_chair, "re:R2", "13 17");
        xassert_search($this->u_chair, "re:R3", "12");
        xassert_search($this->u_chair, "round:none", "1 2 3 4 5 6 7 8 9 10 11 14 15 16 18");

        xassert_assign($this->u_chair, "action,paper,email,round\nreview,all,all,R1:none\n");
        xassert_search($this->u_chair, "re:R1", "");
        xassert_search($this->u_chair, "re:R2", "13 17");
        xassert_search($this->u_chair, "re:R3", "12");
        xassert_search($this->u_chair, "round:none", "1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18");

        xassert_assign($this->u_chair, "action,paper,email,round\nreview,1-5,all,none:R1");
        xassert_search($this->u_chair, "re:R1", "1 2 3 4 5");
        xassert_search($this->u_chair, "re:R2", "13 17");
        xassert_search($this->u_chair, "re:R3", "12");
        xassert_search($this->u_chair, "round:none", "6 7 8 9 10 11 12 13 14 15 16 17 18");
        ConfInvariants::test_all($this->conf);
    }

    function test_assign_external_review() {
        xassert(!$this->conf->fresh_user_by_email("newexternal@_.com"));
        xassert_search_ignore_warnings($this->u_chair, "re:newexternal@_.com", "");
        xassert_assign($this->u_chair, "action,paper,email\nreview,3,newexternal@_.com");
        xassert(!!$this->conf->fresh_user_by_email("newexternal@_.com"));
        xassert_search($this->u_chair, "re:newexternal@_.com", "3");

        xassert_search($this->u_chair, "re:external@_.com", "2");
        xassert_assign($this->u_chair, "action,paper,email\nreview,3,external@_.com");
        xassert_search($this->u_chair, "re:external@_.com", "2 3");
    }

    function test_revpref_get_respects_paper_visibility() {
        // Exporting one's own review preferences must not leak the content of
        // papers the exporter cannot view
        $user = $this->u_marina;
        xassert($user->isPC);
        xassert(!$user->is_manager());

        $p3 = $this->conf->checked_paper_by_id(3);
        $title3 = $p3->title;
        $sub3 = $p3->timeSubmitted;
        // withdraw paper 3 -> a non-manager PC member can no longer view it
        $this->conf->qe("update Paper set timeWithdrawn=?, timeSubmitted=? where paperId=3", 100, -100);
        xassert(!$user->can_view_paper($this->conf->checked_paper_by_id(3)));

        $la = new Revpref_ListAction($this->conf, (object) ["name" => "get/revprefx"]);
        $ssel = new SearchSelection([1, 3]);
        $qreq = TestQreq::get(["reviewer" => $user->email]);
        $csv = $la->run_get($user, $qreq, $ssel, $user, true)->unparse();
        // paper 1 is present, but the hidden paper 3's title must not leak
        xassert_str_contains($csv, "Scalable Timers");
        xassert(!str_contains($csv, $title3));
        xassert(!preg_match('/^3,/m', $csv));

        // restore paper 3
        $this->conf->qe("update Paper set timeWithdrawn=0, timeSubmitted=? where paperId=3", $sub3);
    }

    function test_reviewer_pdf_needs_active_review_of_submitted_paper() {
        // Reviewers can view the papers they review, but they can view PDFs
        // only for submitted papers and only while their review is active.
        // A PC member who fails that test may still view the PDF through the
        // ordinary PC rules.
        $pid = 25;
        $p = $this->conf->checked_paper_by_id($pid);
        $sub = $p->timeSubmitted;
        xassert($sub > 0);
        foreach ([$this->u_marina, $this->u_estrin, $this->u_kohler] as $u) {
            xassert(!$p->has_conflict($u));
            xassert(!$p->review_by_user($u));
        }
        xassert(!$this->u_kohler->isPC);

        // reviewers of a draft see the paper, but not the PDF
        xassert_assign($this->u_chair, "paper,action,email\n{$pid},primary,marina@poema.ru\n{$pid},external,kohler@seas.harvard.edu\n");
        $this->conf->qe("update Paper set timeSubmitted=0 where paperId=?", $pid);
        $p = $this->conf->checked_paper_by_id($pid);
        foreach ([$this->u_marina, $this->u_kohler] as $u) {
            xassert($u->can_view_paper($p));
            xassert(!$u->can_view_paper($p, true));
        }
        $this->conf->qe("update Paper set timeSubmitted=? where paperId=?", $sub, $pid);
        $p = $this->conf->checked_paper_by_id($pid);
        foreach ([$this->u_marina, $this->u_kohler] as $u) {
            xassert($u->can_view_paper($p, true));
        }

        // a review-accept link whose review is gone grants paper view only
        xassert_assign($this->u_chair, "paper,action,email\n{$pid},clearreview,kohler@seas.harvard.edu\n");
        $p = $this->conf->checked_paper_by_id($pid);
        xassert(!$p->review_by_user($this->u_kohler));
        $blank = Contact::make($this->conf);
        $blank->set_capability("@ra{$pid}", $this->u_kohler->contactId);
        xassert($blank->can_view_paper($p));
        xassert(!$blank->can_view_paper($p, true));

        // ...but a PC member holding such a link still gets PC access
        $this->u_estrin->set_capability("@ra{$pid}", $this->u_kohler->contactId);
        xassert($this->u_estrin->can_view_paper($p));
        xassert($this->u_estrin->can_view_paper($p, true));
        $this->u_estrin->set_capability("@ra{$pid}", null);

        xassert_assign($this->u_chair, "paper,action,email\n{$pid},clearreview,marina@poema.ru\n");
    }

    function test_assign_administrator() {
        xassert_search($this->u_chair, "has:admin", "");
        xassert_search($this->u_chair, "conflict:me", "");
        xassert_search($this->u_chair, "admin:me", "1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_search($this->u_marina, "admin:me", "");
        xassert(!$this->u_marina->is_manager());

        xassert_assign($this->u_chair, "action,paper,user\nadministrator,4,marina@poema.ru\n");
        xassert($this->conf->setting("papermanager") > 0);
        xassert_search($this->u_chair, "has:admin", "4");
        xassert_search($this->u_chair, "admin:me", "1 2 3 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_search($this->u_chair, "admin:marina", "4");
        xassert_search($this->u_marina, "admin:me", "4");
        xassert($this->u_marina->is_manager());
    }

    function test_disabled_chair_cannot_act_as() {
        // disabling an account leaves its roles alone, but the checks that
        // lock out a disabled account apply to the user `activate` returns
        $chair = $this->conf->fresh_user_by_email("chair@_.com");
        $chair->cflags |= Contact::CF_UDISABLED;
        xassert($chair->privChair);
        xassert($chair->is_disabled());
        $u = $chair->activate(TestQreq::get(["actas" => "estrin@usc.edu"]), true);
        xassert_eqq($u, $chair);
        xassert(!$u->is_actas_user());
        xassert($u->is_disabled());
    }

    /** `hidden_papers` (set by Contact::actas_user when a chair conflicted with
     * a paper managed by someone else "becomes" a user) forces can_view_paper()
     * to false at the top, but the rights/admin computation never consults it,
     * so can_manage() stays true. A principal who may not view a paper must not
     * be able to administer it (or the assignment paths leak its conflicts and
     * authors). This test FAILS until the hole is plugged. */
    function test_hidden_papers_block_management() {
        $paper4 = $this->conf->checked_paper_by_id(4);
        xassert_eqq($paper4->managerContactId, $this->u_marina->contactId);

        // baseline: as the paper's manager, marina may view and manage #4
        $marina = $this->conf->fresh_user_by_email("marina@poema.ru");
        xassert($marina->can_view_paper($paper4));
        xassert($marina->can_manage($paper4));

        // the state Contact::actas_user() produces for a hidden paper (set on a
        // fresh user object so it is applied before any rights are cached)
        $marina->hidden_papers = [$paper4->paperId => false];
        Contact::update_rights();
        xassert(!$marina->can_view_paper($paper4));
        xassert(!$marina->can_manage($paper4));

        // a hidden paper's failure doesn't depend on token scope, so a scoped
        // token doesn't learn that the paper is there
        $unscoped = $marina->perm_view_paper($paper4)->unparse_text();
        $marina->set_scope("settings:read");
        $fr = $marina->perm_view_paper($paper4);
        xassert(!isset($fr["scope"]));
        xassert_eqq($fr->unparse_text(), $unscoped);
        xassert(!$marina->can_view_paper($paper4));
        $marina->set_scope();

        Contact::update_rights(); // forget Marina's cached rights
    }

    function test_actas_hidden_papers_not_shared() {
        // a chair conflicted with a paper managed by someone else may act as
        // that manager, but the act-as user cannot see the paper; other
        // objects for the manager can, whichever is checked first
        $paper4 = $this->conf->checked_paper_by_id(4);
        xassert_eqq($paper4->managerContactId, $this->u_marina->contactId);
        xassert(!$paper4->has_conflict($this->u_chair));
        xassert_assign($this->u_chair, "paper,action,user\n4,conflict,chair@_.com\n");

        $chair = $this->conf->fresh_user_by_email("chair@_.com");
        $actas = $chair->activate(TestQreq::get(["actas" => "marina@poema.ru"]), true);
        xassert($actas->is_actas_user());
        $marina = $this->conf->fresh_user_by_email("marina@poema.ru");

        // plain user checked first
        $prow = $this->conf->checked_paper_by_id(4);
        xassert($marina->can_view_paper($prow));
        xassert($marina->can_manage($prow));
        xassert(!$actas->can_view_paper($prow));
        xassert(!$actas->can_manage($prow));

        // act-as user checked first
        $prow = $this->conf->checked_paper_by_id(4);
        xassert(!$actas->can_view_paper($prow));
        xassert(!$actas->can_manage($prow));
        xassert($marina->can_view_paper($prow));
        xassert($marina->can_manage($prow));

        xassert_assign($this->conf->root_user(), "paper,action,user\n4,clearconflict,chair@_.com\n");
        Contact::update_rights();
    }

    /** @param Contact $user
     * @param string $pids
     * @return string */
    private function get_pcconf_csv($user, $pids = "1") {
        $qreq = TestQreq::get(["p" => $pids]);
        $ssel = SearchSelection::make_papers($qreq, $user);
        $la = ListAction::lookup("get/pcconf", $user, $qreq, $ssel);
        xassert($la instanceof ListAction);
        $csvg = $la->run($user, $qreq, $ssel);
        xassert($csvg instanceof CsvGenerator);
        return $csvg->unparse();
    }

    /** @param Contact $viewer
     * @param Contact $pc
     * @param bool $force
     * @return string */
    private function revtype_description_html($viewer, $pc, $force = false) {
        $pl = new PaperList("empty", new PaperSearch($viewer, "1"));
        $pl->parse_view("revtype[description,user={$pc->email}]", ViewCommand::ORIGIN_MAX);
        if ($force) {
            $pl->add_view(ViewCommand::make_visibility("force", true));
        }
        xassert(!$pl->has_problem());
        if ($force) {
            // HTML output never renders overridden content
            return $pl->text_json()[1]["revtype"] ?? "";
        }
        return paper_list_html_cells($pl)[1]["revtype"] ?? "";
    }

    function test_conflict_column_sort_shows_pins_to_managers() {
        // Pinned non-conflicts sort apart from ordinary non-conflicts only
        // for a manager editing conflicts; others can't tell them apart.
        $conf = $this->conf;
        $pcm = $this->u_mgbaker;
        $pids = [7, 9];
        foreach ($pids as $pid) {
            xassert(!$conf->checked_paper_by_id($pid)->has_conflict($pcm));
        }
        $conf->qe("insert into PaperConflict (paperId,contactId,conflictType) values (7,?,?),(9,?,?)",
            $pcm->contactId, Conflict::F_PIN, $pcm->contactId, Conflict::F_PIN);
        Contact::update_rights();
        $order = function (Contact $viewer, $col) use ($conf, $pcm) {
            $srch = new PaperSearch($viewer, ["t" => "s", "q" => "6-10", "reviewer" => $pcm]);
            $pl = new PaperList("empty", $srch, ["sort" => true]);
            $pl->set_reviewer_user($pcm);
            $pl->parse_view("show:{$col} sort:{$col}", ViewCommand::ORIGIN_MAX);
            return $pl->paper_ids();
        };
        try {
            $pcm = $conf->checked_user_by_email($pcm->email);
            xassert(!$pcm->is_manager());
            xassert_eqq($order($pcm, "editconf"), $order($pcm, "conf"));
            xassert_neqq($order($this->u_chair, "editconf"), $order($this->u_chair, "conf"));
        } finally {
            $conf->qe("delete from PaperConflict where paperId?a and contactId=?", $pids, $pcm->contactId);
            Contact::update_rights();
        }
    }

    function test_pc_conflict_kind_hidden_with_authors() {
        // When PC conflicts are visible but (blind) authors are not,
        // neither get/pcconf nor revtype[description] may reveal which
        // conflicted PC members are authors
        xassert_eqq($this->conf->setting("sub_blind"), Conf::BLIND_ALWAYS);
        $pccv = $this->conf->setting("sub_pcconfvis");
        $pccs = $this->conf->setting("sub_pcconfsel");
        $this->conf->save_refresh_setting("sub_pcconfvis", 2);
        $u_mjh = $this->conf->checked_user_by_email("mjh@isi.edu");
        $u_vera = $this->conf->checked_user_by_email("vera@bombay.com");
        xassert(!$this->conf->checked_paper_by_id(2)->has_conflict($this->u_estrin));
        xassert(!$this->conf->checked_paper_by_id(6)->managerContactId);
        xassert_assign($this->u_chair, "paper,action,user,conflict\n1,conflict,vera@bombay.com,collaborator\n2,conflict,estrin@usc.edu,collaborator\n6,administrator,marina@poema.ru\n");

        // marina administers other papers, but not paper 1, where estrin
        // and floyd are PC authors, mjh has an administrative conflict,
        // and vera has a declared conflict
        $user = $this->u_marina;
        xassert($user->is_manager());
        $paper1 = $user->checked_paper_by_id(1);
        xassert(!$user->allow_admin($paper1));
        xassert($user->can_view_conflicts($paper1));
        xassert(!$user->allow_view_authors($paper1));
        xassert($paper1->has_author($this->u_estrin));
        xassert_eqq($paper1->conflict_type($u_mjh), Conflict::CT_ADMINISTRATIVE);
        xassert_eqq($paper1->conflict_type($u_vera), Conflict::CT_DEFAULT);

        foreach ([null, 1] as $sel) {
            $this->conf->save_refresh_setting("sub_pcconfsel", $sel);

            $csv = $this->get_pcconf_csv($this->u_chair);
            xassert_match($csv, '/^1,.*,estrin@usc\.edu,Author$/m');
            xassert_match($csv, '/^1,.*,floyd@ee\.lbl\.gov,Author$/m');
            xassert_match($csv, $sel ? '/^1,.*,mjh@isi\.edu,Administrative$/m' : '/^1,.*,mjh@isi\.edu,Conflict$/m');
            xassert_match($csv, $sel ? '/^1,.*,vera@bombay\.com,Recent collaborator$/m' : '/^1,.*,vera@bombay\.com,Conflict$/m');

            $csv = $this->get_pcconf_csv($user);
            xassert_match($csv, '/^1,.*,estrin@usc\.edu,Conflict$/m');
            xassert_match($csv, '/^1,.*,floyd@ee\.lbl\.gov,Conflict$/m');
            xassert_match($csv, '/^1,.*,mjh@isi\.edu,Conflict$/m');
            xassert_match($csv, '/^1,.*,vera@bombay\.com,Conflict$/m');
            xassert_not_str_contains($csv, "Author");
        }

        // get/pcconf must also skip submissions the user cannot view
        $p3 = $this->conf->checked_paper_by_id(3);
        $title3 = $p3->title;
        $sub3 = $p3->timeSubmitted;
        $wd3 = $p3->timeWithdrawn;
        xassert($p3->has_conflict($this->u_mgbaker));
        $this->conf->qe("update Paper set timeWithdrawn=?, timeSubmitted=? where paperId=3", 100, -100);
        xassert(!$user->can_view_paper($this->conf->checked_paper_by_id(3)));
        $csv = $this->get_pcconf_csv($user, "1 3");
        xassert_str_contains($csv, "Scalable Timers");
        xassert_not_str_contains($csv, $title3);
        xassert(!preg_match('/^3,/m', $csv));
        xassert_match($this->get_pcconf_csv($this->u_chair, "1 3"), '/^3,.*,mgbaker@cs\.stanford\.edu,/m');
        $this->conf->qe("update Paper set timeWithdrawn=?, timeSubmitted=? where paperId=3", $wd3, $sub3);

        // With conflict descriptions enabled, `revtype[description]` must
        // not render or sort a PC author’s conflict differently from a
        // declared conflict for a PC member who cannot see authors...
        xassert_eqq($this->conf->setting("sub_pcconfsel"), 1);
        $pc = $this->u_mgbaker;
        xassert(!$pc->is_manager());
        xassert($pc->can_view_conflicts($paper1));
        xassert(!$pc->allow_view_authors($paper1));
        $h = $this->revtype_description_html($pc, $u_vera);
        xassert_str_contains($h, "Conflict");
        xassert_not_str_contains($h, "collaborator");
        xassert_eqq($this->revtype_description_html($pc, $this->u_estrin), $h);
        xassert_eqq($this->revtype_description_html($user, $this->u_estrin), $h);
        xassert_search($pc, "1 2 sort:revtype[description,user=estrin@usc.edu]", "1 2");
        xassert_search($pc, "1 2 sort:-revtype[description,user=estrin@usc.edu]", "1 2");
        // ...but administrators still see declared conflict kinds (the
        // list censors the chair too until conflicts are overridden)
        xassert_eqq($this->revtype_description_html($this->u_chair, $u_vera), $h);
        xassert_eqq($this->revtype_description_html($this->u_chair, $u_vera, true), "Recent collaborator");
        xassert_eqq($this->revtype_description_html($this->u_chair, $this->u_estrin, true), "Author");
        // text output is censored the same way
        $pl = new PaperList("empty", new PaperSearch($pc, "1"));
        $pl->parse_view("revtype[description,user=estrin@usc.edu]", ViewCommand::ORIGIN_MAX);
        xassert_eqq($pl->text_json()[1]["revtype"] ?? "", "Conflict");

        xassert_assign($this->u_chair, "paper,action,user\n1,clearconflict,vera@bombay.com\n2,clearconflict,estrin@usc.edu\n6,clearadministrator,marina@poema.ru\n");
        xassert_eqq($this->conf->checked_paper_by_id(1)->conflict_type($u_vera), 0);
        xassert(!$this->conf->checked_paper_by_id(6)->managerContactId);
        $this->conf->save_refresh_setting("sub_pcconfsel", $pccs);
        $this->conf->save_refresh_setting("sub_pcconfvis", $pccv);
    }


    function test_override_conflicts() {
        xassert_assign($this->conf->root_user(), "action,paper,user,tag\nconflict,4 5,chair@_.com\ntag,4 5,,testtag");
        $paper4 = $this->u_chair->checked_paper_by_id(4);
        $paper5 = $this->u_chair->checked_paper_by_id(5);
        assert(!$this->u_chair->is_admin($paper4));
        assert(!$this->u_chair->allow_admin($paper4));
        assert(!$this->u_chair->is_admin($paper5));
        assert($this->u_chair->allow_admin($paper5));
        xassert_eqq($paper4->viewable_tags($this->u_chair), "");
        xassert_eqq($paper5->viewable_tags($this->u_chair), "");

        $overrides = $this->u_chair->add_overrides(Contact::OVERRIDE_CONFLICT);
        assert(!$this->u_chair->is_admin($paper4));
        assert(!$this->u_chair->allow_admin($paper4));
        assert($this->u_chair->is_admin($paper5));
        assert($this->u_chair->allow_admin($paper5));
        xassert_eqq($paper4->viewable_tags($this->u_chair), "");
        xassert_match($paper5->viewable_tags($this->u_chair), '/\A fart#\d+ testtag#0\z/');
        $this->u_chair->set_overrides($overrides);
        xassert_assign($this->conf->root_user(), "action,paper,user,tag\nclearconflict,4 5,chair@_.com\ncleartag,4 5,,testtag");
    }

    function test_assign_preference() {
        xassert_assign($this->u_chair, "paper,user,pref\n1,marina,10\n");
        xassert_assign($this->u_chair, "paper,user,pref\n1,chair@_.com,10\n");
        xassert_assign($this->u_chair, "paper,user,pref\n4,marina,10\n");
        xassert_assign($this->u_chair, "paper,user,pref\n4,chair@_.com,10\n");

        xassert_eqq($this->u_marina->contactId, $this->conf->checked_paper_by_id(4)->managerContactId);
        xassert_assign($this->u_marina, "paper,user,action\n4,chair@_.com,conflict\n");

        xassert_assign($this->u_chair, "paper,user,pref\n1,marina,11\n");
        xassert_assign($this->u_chair, "paper,user,pref\n1,chair@_.com,11\n");
        xassert_assign_fail($this->u_chair, "paper,user,pref\n4,marina,11\n");
        xassert_assign($this->u_chair, "paper,user,pref\n4,chair@_.com,11\n");

        xassert_assign($this->u_marina, "paper,user,pref\n1,marina,12\n");
        xassert_assign_fail($this->u_marina, "paper,user,pref\n1,chair@_.com,12\n");
        xassert_assign($this->u_marina, "paper,user,pref\n4,marina,12\n");
        xassert_assign($this->u_marina, "paper,user,pref\n4,chair@_.com,12\n");

        xassert_assign($this->u_marina, "paper,user,action\n4,chair@_.com,noconflict\n");

        $paper1 = $this->conf->checked_paper_by_id(1);
        $paper1->load_preferences();
        xassert_eqq($paper1->preference($this->u_marina)->as_list(), [12, null]);
        xassert_assign($this->u_marina, "paper,pref\n1,13\n");
        $paper1->load_preferences();
        xassert_eqq($paper1->preference($this->u_marina)->as_list(), [13, null]);
    }

    function test_assign_clear_administrator() {
        xassert($this->u_marina->is_manager());
        xassert_search($this->u_chair, "admin:marina", "4");

        // cannot remove self as administrator
        xassert_assign_fail($this->u_marina, "paper,action\n4,clearadministrator\n");
        xassert($this->u_marina->is_manager());
        xassert_search($this->u_chair, "admin:marina", "4");

        xassert_assign($this->u_chair, "paper,action\n4,clearadministrator\n");
        xassert(!$this->u_marina->is_manager());
        xassert_search($this->u_chair, "admin:marina", "");
    }

    function test_remove_pc_clears_manager() {
        // Removing a paper administrator from the PC (UserActions::remove_pc)
        // must also drop their manager assignments, not just the PC role.
        $us = new UserStatus($this->conf->root_user());
        $u = $us->save_user((object) ["email" => "pcmgr@_.com", "name" => "PC Manager", "roles" => ["pc"]]);
        xassert(!!$u, $us->full_feedback_text());
        $this->conf->invalidate_caches("users", "pc");
        $cid = $u->contactId;

        xassert_assign($this->u_chair, "action,paper,user\nadministrator,3,pcmgr@_.com\n");
        xassert_eqq((int) $this->conf->fetch_ivalue("select managerContactId from Paper where paperId=3"), $cid);

        (new UserActions($this->u_chair))->remove_pc([$cid]);
        $this->conf->invalidate_caches("users", "pc");

        // PC role removed...
        xassert_eqq((int) $this->conf->fetch_ivalue("select roles from ContactInfo where contactId=?", $cid) & Contact::ROLE_PCLIKE, 0);
        // ...and no longer paper 3's manager
        xassert_eqq((int) $this->conf->fetch_ivalue("select managerContactId from Paper where paperId=3"), 0);

        $this->conf->qe("delete from PaperConflict where contactId=?", $cid);
        $this->conf->qe("delete from ContactInfo where contactId=?", $cid);
        $this->conf->invalidate_caches("users", "pc");
    }

    function test_userstatus_remove_pc_clears_manager() {
        // Same as above, but via a normal profile save (UserStatus), not the
        // bulk remove-from-PC action.
        $us = new UserStatus($this->conf->root_user());
        $u = $us->save_user((object) ["email" => "pcmgr2@_.com", "name" => "PC Manager 2", "roles" => ["pc"]]);
        xassert(!!$u, $us->full_feedback_text());
        $this->conf->invalidate_caches("users", "pc");
        $cid = $u->contactId;

        xassert_assign($this->u_chair, "action,paper,user\nadministrator,3,pcmgr2@_.com\n");
        xassert_eqq((int) $this->conf->fetch_ivalue("select managerContactId from Paper where paperId=3"), $cid);

        $us2 = new UserStatus($this->conf->root_user());
        xassert($us2->save_user((object) ["email" => "pcmgr2@_.com", "roles" => (object) []]), $us2->full_feedback_text());
        $this->conf->invalidate_caches("users", "pc");

        xassert_eqq((int) $this->conf->fetch_ivalue("select roles from ContactInfo where contactId=?", $cid) & Contact::ROLE_PCLIKE, 0);
        xassert_eqq((int) $this->conf->fetch_ivalue("select managerContactId from Paper where paperId=3"), 0);

        $this->conf->qe("delete from PaperConflict where contactId=?", $cid);
        $this->conf->qe("delete from ContactInfo where contactId=?", $cid);
        $this->conf->invalidate_caches("users", "pc");
    }

    function test_admin_explicit_excludes_track_manager() {
        // `admin:USER:explicit` matches only papers where USER is the literal
        // managerContactId, never papers USER can administer via a track.
        $old_tracks = $this->conf->setting("tracks");
        $old_tracks_data = $this->conf->setting_data("tracks");
        $this->conf->save_refresh_setting("tracks", 1, '{"green":{"admin":"+red"}}');
        Contact::update_rights();
        try {
            $jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // carries the "red" user tag
            xassert($jon->is_track_manager());
            xassert_assign($this->u_chair, "action,paper,tag\ntag,3,green\n");
            $paper3 = $this->conf->checked_paper_by_id(3);
            xassert_eqq($paper3->managerContactId, 0);   // no explicit manager
            xassert($jon->allow_admin($paper3));         // jon administers #3 via the track
            // non-explicit admin/canadmin match #3 via the track fallback...
            xassert_in_eqq(3, (new PaperSearch($this->u_chair, "admin:jon@cs.ucl.ac.uk"))->paper_ids());
            xassert_in_eqq(3, (new PaperSearch($this->u_chair, "canadmin:jon@cs.ucl.ac.uk"))->paper_ids());
            // ...but `:explicit` matches only the literal managerContactId, never a track manager
            xassert_not_in_eqq(3, (new PaperSearch($this->u_chair, "admin:jon@cs.ucl.ac.uk:explicit"))->paper_ids());
        } finally {
            xassert_assign($this->u_chair, "action,paper,tag\ncleartag,3,green\n");
            $this->conf->save_refresh_setting("tracks", $old_tracks, $old_tracks_data);
            Contact::update_rights();
        }
    }

    function test_pc_api_assignable_for_conflicted_chair() {
        // A chair conflicted with a paper that has another administrator
        // can still change its administrator, so the paper's PC selector
        // must still get an assignable list.
        xassert_assign($this->u_chair, "action,paper,user\nconflict,3,chair@_.com\nadministrator,3,marina@poema.ru\n");
        try {
            $paper3 = $this->conf->checked_paper_by_id(3);
            xassert(!$this->u_chair->allow_admin($paper3));
            $j = call_api("pc", $this->u_chair, ["p" => 3, "ui" => 1], $paper3);
            xassert($j->ok);
            $assignable = $j->p[3]["assignable"] ?? null;
            xassert_eqq(is_array($assignable), true);
            xassert_in_eqq($this->u_marina->contactId, $assignable);
        } finally {
            xassert_assign($this->conf->root_user(), "action,paper,user\nclearadministrator,3\nclearconflict,3,chair@_.com\n");
        }
    }

    function test_assign_conflicts() {
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ALL), "mgbaker@cs.stanford.edu nickm@ee.stanford.edu sclin@leland.stanford.edu");
        xassert_eqq(sorted_conflicts($paper3, TESTSC_CONTACTS), "sclin@leland.stanford.edu");
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu sclin@leland.stanford.edu");

        // reopen submissions: author can update conflicts
        $user_sclin = $this->conf->checked_user_by_email("sclin@leland.stanford.edu");
        $this->conf->save_refresh_setting("sub_sub", Conf::$now + 10);
        xassert($user_sclin->can_edit_paper($paper3));

        xassert_assign($user_sclin, "paper,action,user\n3,conflict,rguerin@ibm.com\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu rguerin@ibm.com sclin@leland.stanford.edu");

        // test conflict types
        $user_rguerin = $this->conf->checked_user_by_email("rguerin@ibm.com");
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_DEFAULT);
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,pinned\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_DEFAULT);
        xassert_assign($this->u_chair, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,pinned\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::set_pinned(Conflict::CT_DEFAULT, true));
        xassert_assign($user_sclin, "paper,action,user,conflict type\n3,conflict,rguerin@ibm.com,pinned\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::set_pinned(Conflict::CT_DEFAULT, true));
        xassert_assign($this->u_chair, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,none\n");
        xassert_assign($user_sclin, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,conflict\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_DEFAULT);

        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,collaborator\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 2);
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,advisor\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 4);
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,advisee\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 4);
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin,collaborator:none\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 4);
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,any,advisee:collaborator\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 2);
        xassert_assign($this->u_chair, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,pin unconflicted\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 1);
        xassert(!$paper3->has_conflict($user_rguerin));
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,advisee\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 1);
        xassert_assign($this->u_chair, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,none\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 0);
        xassert_assign($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,advisee\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 4);

        // <empty-string> is not a valid conflict type
        xassert_assign_fail($user_sclin, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,\n");

        // normal user attempt to assign administrative type goes to preexisting
        // or default
        xassert_assign($user_sclin, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,administrative\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 4);
        xassert_assign($user_sclin, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,off\n3,conflict,rguerin@ibm.com,administrative\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_DEFAULT);

        // assignment of generic type preserves existing type
        xassert_assign($this->u_chair, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,on\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_DEFAULT);

        // admin assignment of generic type goes to administrative type
        xassert_assign($this->u_chair, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,off\n3,conflict,rguerin@ibm.com,on\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_ADMINISTRATIVE);

        // non-admin can assign administrative type once it exists,
        // or can override it
        xassert_assign($user_sclin, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,administrative\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_ADMINISTRATIVE);
        xassert_assign($user_sclin, "paper,action,user,conflicttype\n3,conflict,rguerin@ibm.com,collaborator\n");
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_rguerin), 2);

        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 5);
        xassert_assign_fail($user_sclin, "paper,action,user\n3,clearconflict,rguerin@ibm.com\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu rguerin@ibm.com sclin@leland.stanford.edu");

        xassert(!$paper3->has_author($user_rguerin));
        xassert($paper3->has_conflict($user_rguerin));
        xassert_assign($user_sclin, "paper,action,user\n3,contact,rguerin@ibm.com");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert($paper3->has_author($user_rguerin));
        xassert($paper3->has_conflict($user_rguerin));
        xassert_assign($user_sclin, "paper,action,user\n3,clearcontact,rguerin@ibm.com");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert(!$paper3->has_author($user_rguerin));
        xassert($paper3->has_conflict($user_rguerin));
        xassert_assign($user_sclin, "paper,action,user\n3,contact,rguerin@ibm.com");
        xassert_assign($this->u_chair, "paper,action,user\n3,clearconflict,rguerin@ibm.com");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert($paper3->has_author($user_rguerin));
        xassert($paper3->has_conflict($user_rguerin));
        xassert_assign($user_sclin, "paper,action,user\n3,clearcontact,rguerin@ibm.com");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert(!$paper3->has_author($user_rguerin));
        xassert(!$paper3->has_conflict($user_rguerin));

        xassert_assign($this->u_chair, "paper,action,user\n3,clearconflict,rguerin@ibm.com\n3,clearconflict,sclin@leland.stanford.edu\n3,clearcontact,mgbaker@cs.stanford.edu\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_CONTACTS), "sclin@leland.stanford.edu");
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu sclin@leland.stanford.edu");

        xassert_assign_fail($this->u_chair, "paper,action,user\n3,clearcontact,sclin@leland.stanford.edu\n");
        xassert_assign($this->u_chair, "paper,action,user\n3,clearcontact,sclin@leland.stanford.edu\n3,contact,mgbaker@cs.stanford.edu\n");
        // though no longer a contact, sclin is still a listed author, so
        // has a conflict that way
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_sclin), CONFLICT_AUTHOR);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_CONTACTS), "mgbaker@cs.stanford.edu sclin@leland.stanford.edu");
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu sclin@leland.stanford.edu");

        // change author list => remove conflict
        $ps = new PaperStatus($this->conf->root_user());
        xassert($ps->save_paper_json(json_decode('{"id":3,"authors":[{"name":"Nick McKeown", "email": "nickm@ee.stanford.edu", "affiliation": "Stanford University"}]}')));
        $paper3->invalidate_conflicts();
        xassert_eqq($paper3->conflict_type($user_sclin), 0);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_CONTACTS), "mgbaker@cs.stanford.edu");
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu");
    }

    // Authors may only assign conflicts to PC members, and only while the
    // PC conflicts field is editable; contacts are unaffected.
    function test_assign_conflicts_author_limits() {
        $user_sclin = $this->conf->checked_user_by_email("sclin@leland.stanford.edu");
        $user_rguerin = $this->conf->checked_user_by_email("rguerin@ibm.com");
        $user_nonpc = $this->conf->checked_user_by_email("kohler@seas.harvard.edu");
        xassert($user_rguerin->isPC);
        xassert(!$user_nonpc->isPC);
        $old_sub_sub = $this->conf->setting("sub_sub");
        $this->conf->save_refresh_setting("sub_sub", Conf::$now + 10);
        xassert_assign($this->u_chair, "paper,action,user\n3,contact,sclin@leland.stanford.edu\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert($paper3->has_author($user_sclin));
        xassert($user_sclin->can_edit_paper($paper3));
        xassert_eqq($paper3->conflict_type($user_nonpc), 0);

        // author cannot assign a conflict to a non-PC account, and the
        // refused assignment reveals nothing about that account
        $aset = new AssignmentSet($user_sclin);
        $aset->parse("paper,action,user\n3,conflict,kohler@seas.harvard.edu\n");
        xassert($aset->has_error());
        xassert_str_contains($aset->full_feedback_text(), "Only PC members can be assigned conflicts");
        xassert(!$aset->execute());
        xassert_eqq($aset->make_acsv()->rows(), []);
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_nonpc), 0);

        // nor to an account that does not exist
        xassert_assign_fail($user_sclin, "paper,action,user\n3,conflict,nobody-here-zzz@example.com\n");

        // nor an author-type conflict
        xassert_assign_fail($user_sclin, "paper,action,user,conflict\n3,conflict,rguerin@ibm.com,author\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_rguerin), 0);

        // PC conflicts still work for authors
        xassert_assign($user_sclin, "paper,action,user\n3,conflict,rguerin@ibm.com\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_rguerin), Conflict::CT_DEFAULT);
        xassert_assign($user_sclin, "paper,action,user\n3,clearconflict,rguerin@ibm.com\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_rguerin), 0);

        // administrators can still conflict non-PC accounts
        xassert_assign($this->u_chair, "paper,action,user\n3,conflict,kohler@seas.harvard.edu\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_nonpc), Conflict::CT_ADMINISTRATIVE);
        xassert_assign($this->u_chair, "paper,action,user\n3,clearconflict,kohler@seas.harvard.edu\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_nonpc), 0);

        // in the final phase the paper is editable but PC conflicts are not
        $old_au_seedec = $this->conf->setting("au_seedec");
        $old_final = [$this->conf->setting("final_open"), $this->conf->setting("final_soft"), $this->conf->setting("final_done")];
        $this->conf->save_refresh_setting("sub_sub", Conf::$now - 5);
        $this->conf->save_refresh_setting("au_seedec", 2);
        $this->conf->save_refresh_setting("final_open", 1);
        $this->conf->save_refresh_setting("final_soft", Conf::$now + 10);
        $this->conf->save_refresh_setting("final_done", Conf::$now + 10);
        xassert_assign($this->u_chair, "paper,action,decision\n3,decision,yes\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->viewable_phase($user_sclin), PaperInfo::PHASE_FINAL);
        xassert($user_sclin->can_edit_paper($paper3));
        xassert(!$user_sclin->can_edit_option($paper3, $this->conf->option_by_id(PaperOption::PCCONFID)));
        $aset = new AssignmentSet($user_sclin);
        $aset->parse("paper,action,user\n3,conflict,rguerin@ibm.com\n");
        xassert($aset->has_error());
        xassert_str_contains($aset->full_feedback_text(), "PC conflicts cannot be edited now");
        xassert(!$aset->execute());
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq($paper3->conflict_type($user_rguerin), 0);
        // contacts remain editable
        xassert_assign($user_sclin, "paper,action,user\n3,contact,rguerin@ibm.com\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert($paper3->has_author($user_rguerin));
        xassert_assign($user_sclin, "paper,action,user\n3,clearcontact,rguerin@ibm.com\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert(!$paper3->has_author($user_rguerin));
        xassert_eqq($paper3->conflict_type($user_rguerin), 0);

        // restore
        xassert_assign($this->u_chair, "paper,action,decision\n3,cleardecision,yes\n");
        xassert_assign($this->u_chair, "paper,action,user\n3,clearcontact,sclin@leland.stanford.edu\n");
        $paper3 = $this->u_chair->checked_paper_by_id(3);
        xassert_eqq(sorted_conflicts($paper3, TESTSC_CONTACTS), "mgbaker@cs.stanford.edu");
        xassert_eqq(sorted_conflicts($paper3, TESTSC_ENABLED), "mgbaker@cs.stanford.edu");
        $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
        $this->conf->save_refresh_setting("final_open", $old_final[0]);
        $this->conf->save_refresh_setting("final_soft", $old_final[1]);
        $this->conf->save_refresh_setting("final_done", $old_final[2]);
        $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
    }

    function test_decision_condition_field() {
        // A submission field whose presence condition names the decision
        // (`dec:yes`) must not disclose the decision: field presence tracks
        // the decision only through each viewer's own decision-visibility.
        // Field conditions are compiled and evaluated as the root user, so
        // this works only because Decision_SearchTerm consults Conf::viewer(),
        // which is null in tests unless swapped in.
        $chair = $this->u_chair;
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu"); // contact of #1
        $reviewer = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu"); // PC reviewer of #1

        $view_opt = function ($u, $prow, $opt) {
            $old = $this->conf->swap_viewer($u);
            try {
                return $u->can_view_option($prow, $opt);
            } finally {
                $this->conf->swap_viewer($old);
            }
        };
        // explicit limits ("s" for the PC reviewer, "a" for the author) so the
        // assertion turns only on field presence, not on the viewer's default
        // paper list (e.g. which papers they happen to review)
        $search = function ($u, $q, $t) {
            $old = $this->conf->swap_viewer($u);
            try {
                return (new PaperSearch($u, ["q" => $q, "t" => $t]))->paper_ids();
            } finally {
                $this->conf->swap_viewer($old);
            }
        };

        $old_seedec = $this->conf->setting("seedec");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $sv = SettingValues::make_request($chair, [
            "has_sf" => 1, "sf/1/id" => "new", "sf/1/name" => "Camera",
            "sf/1/order" => 100, "sf/1/type" => "text", "sf/1/visibility" => "all",
            "sf/1/presence" => "custom", "sf/1/condition" => "dec:yes"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        $opt = $this->conf->options()->find("Camera");
        xassert(!!$opt);

        try {
            // decisions hidden from authors and reviewers; accept #1 and store a value
            $this->conf->save_refresh_setting("seedec", 0);
            $this->conf->save_refresh_setting("au_seedec", null);
            xassert_assign($chair, "paper,action,decision\n1,decision,yes\n");
            $ps = new PaperStatus($this->conf->root_user());
            xassert($ps->save_paper_json(json_decode('{"id":1,"Camera":"Snapshot"}')), $ps->full_feedback_text());
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($paper1->outcome > 0);
            xassert($paper1->option_present($opt));

            // chair sees the decision, so the field is present
            xassert($view_opt($chair, $paper1, $opt));

            // author and reviewer cannot see the decision, so the field is absent for them
            xassert(!$author->can_view_decision($paper1));
            xassert(!$view_opt($author, $paper1, $opt));
            xassert_not_in_eqq(1, $search($author, "has:Camera", "a"));
            xassert(!$reviewer->can_view_decision($paper1));
            xassert(!$view_opt($reviewer, $paper1, $opt));
            xassert_not_in_eqq(1, $search($reviewer, "has:Camera", "s"));

            // let reviewers see decisions: field appears for the reviewer, still hidden from the author
            $this->conf->save_refresh_setting("seedec", Conf::SEEDEC_REV);
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($reviewer->can_view_decision($paper1));
            xassert($view_opt($reviewer, $paper1, $opt));
            xassert_in_eqq(1, $search($reviewer, "has:Camera", "s"));
            xassert(!$author->can_view_decision($paper1));
            xassert(!$view_opt($author, $paper1, $opt));
            xassert_not_in_eqq(1, $search($author, "has:Camera", "a"));

            // let authors see decisions too: field now appears for the author
            $this->conf->save_refresh_setting("au_seedec", 2);
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($author->can_view_decision($paper1));
            xassert($view_opt($author, $paper1, $opt));
            xassert_in_eqq(1, $search($author, "has:Camera", "a"));
        } finally {
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,yes\n");
            $sv = SettingValues::make_request($chair, ["has_sf" => 1, "sf/1/id" => $opt->id, "sf/1/delete" => 1]);
            $sv->execute();
            $this->conf->save_refresh_setting("seedec", $old_seedec);
            $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
        }
    }

    function test_decision_condition_field_mail() {
        // Mail expansion must describe a decision-conditioned field from the
        // recipient's perspective: Mailer::_expand swaps in the permuser, so a
        // `{{Camera}}` keyword expands only when the recipient may view the
        // decision the field is conditioned on.
        $chair = $this->u_chair;
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu");

        $old_seedec = $this->conf->setting("seedec");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $sv = SettingValues::make_request($chair, [
            "has_sf" => 1, "sf/1/id" => "new", "sf/1/name" => "Camera",
            "sf/1/order" => 100, "sf/1/type" => "text", "sf/1/visibility" => "all",
            "sf/1/presence" => "custom", "sf/1/condition" => "dec:yes"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        $opt = $this->conf->options()->find("Camera");
        xassert(!!$opt);

        try {
            $this->conf->save_refresh_setting("seedec", 0);
            $this->conf->save_refresh_setting("au_seedec", null);
            xassert_assign($chair, "paper,action,decision\n1,decision,yes\n");
            $ps = new PaperStatus($this->conf->root_user());
            xassert($ps->save_paper_json(json_decode('{"id":1,"Camera":"Snapshot"}')), $ps->full_feedback_text());
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($paper1->option_present($opt));

            // recipient (author) cannot see the decision: the field is not expanded
            $mailer = new HotCRPMailer($chair, $author, ["prow" => $paper1]);
            xassert_not_str_contains($mailer->expand("[{{Camera}}]", "body"), "Snapshot");

            // once authors may see decisions, the same mail expands the field
            $this->conf->save_refresh_setting("au_seedec", 2);
            $paper1 = $this->conf->checked_paper_by_id(1);
            $mailer = new HotCRPMailer($chair, $author, ["prow" => $paper1]);
            xassert_str_contains($mailer->expand("[{{Camera}}]", "body"), "Snapshot");
        } finally {
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,yes\n");
            $sv = SettingValues::make_request($chair, ["has_sf" => 1, "sf/1/id" => $opt->id, "sf/1/delete" => 1]);
            $sv->execute();
            $this->conf->save_refresh_setting("seedec", $old_seedec);
            $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
        }
    }

    function test_decision_formula_condition_field() {
        // Same decision-visibility guarantee as test_decision_condition_field,
        // but the field's presence condition is a *formula* that reads the
        // decision. Formula conditions compile as the root user, so this relies
        // on FormulaCompiler::prow_decision honoring Conf::viewer() when the
        // formula is realized with USE_VIEWER_PERMISSIONS (set for field
        // conditions).
        $chair = $this->u_chair;
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu");
        $reviewer = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");

        $view_opt = function ($u, $prow, $opt) {
            $old = $this->conf->swap_viewer($u);
            try {
                return $u->can_view_option($prow, $opt);
            } finally {
                $this->conf->swap_viewer($old);
            }
        };

        $old_seedec = $this->conf->setting("seedec");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $sv = SettingValues::make_request($chair, [
            "has_sf" => 1, "sf/1/id" => "new", "sf/1/name" => "Gizmo",
            "sf/1/order" => 100, "sf/1/type" => "text", "sf/1/visibility" => "all",
            "sf/1/presence" => "custom", "sf/1/condition" => "f:(decision>0)"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        $opt = $this->conf->options()->find("Gizmo");
        xassert(!!$opt);
        xassert($opt->has_complex_exists_condition());

        try {
            // decisions hidden from authors and reviewers; accept #1
            $this->conf->save_refresh_setting("seedec", 0);
            $this->conf->save_refresh_setting("au_seedec", null);
            xassert_assign($chair, "paper,action,decision\n1,decision,yes\n");
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($paper1->outcome > 0);

            // chair sees the decision, so the formula condition holds; author
            // and reviewer cannot, so the field is absent for them
            xassert($view_opt($chair, $paper1, $opt));
            xassert(!$view_opt($author, $paper1, $opt));
            xassert(!$view_opt($reviewer, $paper1, $opt));

            // let reviewers see decisions: field appears for the reviewer, not the author
            $this->conf->save_refresh_setting("seedec", Conf::SEEDEC_REV);
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($view_opt($reviewer, $paper1, $opt));
            xassert(!$view_opt($author, $paper1, $opt));

            // let authors see decisions: field now appears for the author too
            $this->conf->save_refresh_setting("au_seedec", 2);
            $paper1 = $this->conf->checked_paper_by_id(1);
            xassert($view_opt($author, $paper1, $opt));
        } finally {
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,yes\n");
            $sv = SettingValues::make_request($chair, ["has_sf" => 1, "sf/1/id" => $opt->id, "sf/1/delete" => 1]);
            $sv->execute();
            $this->conf->save_refresh_setting("seedec", $old_seedec);
            $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
        }
    }

    function test_hidden_decision_edit_withdraw() {
        // With decisions hidden from authors, a contact author's edit/withdraw
        // permissions must not reveal the decision: author_edit_state,
        // perm_edit_paper and perm_withdraw_paper give an identical result for
        // a hidden accept and a hidden reject. A decision the author can see
        // may legitimately differ -- a visible accept stays editable, while a
        // visible reject and a desk reject freeze.
        $chair = $this->u_chair;
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu"); // contact of #1

        $old_seedec = $this->conf->setting("seedec");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $old_sub_open = $this->conf->setting("sub_open");
        $old_sub_sub = $this->conf->setting("sub_sub");

        // set a decision on #1, read the author-facing permissions
        $probe = function ($decision) use ($chair, $author) {
            xassert_assign($chair, "paper,action,decision\n1,decision,{$decision}\n");
            $prow = $this->conf->checked_paper_by_id(1);
            $pw = $author->perm_withdraw_paper($prow);
            return [
                "edit_state" => $prow->author_edit_state(),
                "edit_denied" => $author->perm_edit_paper($prow) !== null,
                "withdraw_denied" => $pw !== null,
                "withdraw_decided" => $pw !== null && ($pw["decided"] ?? false),
                "author_sees" => $prow->can_author_view_decision()
            ];
        };

        try {
            // submissions still editable; decisions hidden from authors
            $this->conf->save_refresh_setting("sub_open", 1);
            $this->conf->save_refresh_setting("sub_sub", Conf::$now + 100);
            $this->conf->save_refresh_setting("seedec", 0);
            $this->conf->save_refresh_setting("au_seedec", null);

            // baseline: an undecided paper is editable and withdrawable
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,any\n");
            $prow = $this->conf->checked_paper_by_id(1);
            xassert_gt($prow->author_edit_state(), 0);
            xassert_eqq($author->perm_edit_paper($prow), null);
            xassert_eqq($author->perm_withdraw_paper($prow), null);

            // hidden accept and hidden reject are indistinguishable: both frozen,
            // both edit-denied, both withdraw-denied for the same `decided` reason
            $acc = $probe("accept");
            $rej = $probe("reject");
            xassert(!$acc["author_sees"] && !$rej["author_sees"]);
            xassert_le($acc["edit_state"], 0);
            xassert($acc["edit_denied"] && $acc["withdraw_denied"] && $acc["withdraw_decided"]);
            xassert_eqq($acc, $rej);

            // authors can see decisions: a visible accept becomes editable again,
            // a visible reject stays frozen and withdraw-blocked
            $this->conf->save_refresh_setting("au_seedec", 2);
            $vacc = $probe("accept");
            $vrej = $probe("reject");
            xassert($vacc["author_sees"] && $vrej["author_sees"]);
            xassert_gt($vacc["edit_state"], 0);
            xassert(!$vacc["edit_denied"]);
            xassert_le($vrej["edit_state"], 0);
            xassert($vrej["edit_denied"] && $vrej["withdraw_denied"]);

            // a desk reject is always author-visible and freezes even with
            // decisions otherwise hidden from authors
            $this->conf->save_refresh_setting("au_seedec", null);
            $sv = SettingValues::make_request($chair, [
                "has_decision" => 1, "decision/1/id" => "new",
                "decision/1/name" => "Desk reject", "decision/1/category" => "desk_reject"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            xassert_assign($chair, "paper,action,decision\n1,decision,Desk reject\n");
            $prow = $this->conf->checked_paper_by_id(1);
            xassert($prow->can_author_view_decision());
            xassert_le($prow->author_edit_state(), 0);
            xassert($author->perm_edit_paper($prow) !== null);
        } finally {
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,any\n");
            foreach ($this->conf->decision_set() as $dec) {
                if ($dec->name === "Desk reject") {
                    $sv = SettingValues::make_request($chair, [
                        "has_decision" => 1, "decision/1/id" => (string) $dec->id, "decision/1/delete" => "1"
                    ]);
                    $sv->execute();
                }
            }
            $this->conf->save_refresh_setting("seedec", $old_seedec);
            $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
            $this->conf->save_refresh_setting("sub_open", $old_sub_open);
            $this->conf->save_refresh_setting("sub_sub", $old_sub_sub);
        }
    }

    function test_rejected_author_cannot_comment() {
        $chair = $this->u_chair;
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu"); // contact of #1

        $old_seedec = $this->conf->setting("seedec");
        $old_au_seedec = $this->conf->setting("au_seedec");
        $old_cmt_author = $this->conf->setting("cmt_author");
        $old_cmt_always = $this->conf->setting("cmt_always");
        $old_chair_ct = $this->conf->fetch_ivalue("select conflictType from PaperConflict where paperId=1 and contactId=?", $chair->contactId);
        $restore_chair_conflict = function () use ($chair, $old_chair_ct) {
            if ($old_chair_ct === null) {
                $this->conf->qe("delete from PaperConflict where paperId=1 and contactId=?", $chair->contactId);
            } else {
                $this->conf->qe("update PaperConflict set conflictType=? where paperId=1 and contactId=?", $old_chair_ct, $chair->contactId);
            }
            Contact::update_rights();
        };

        try {
            $this->conf->save_refresh_setting("cmt_author", 2);
            $this->conf->save_refresh_setting("cmt_always", 1);
            $this->conf->save_refresh_setting("seedec", 0);
            $this->conf->save_refresh_setting("au_seedec", null);

            // undecided: author can initiate a comment
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,any\n");
            $prow = $this->conf->checked_paper_by_id(1);
            xassert_neqq($author->new_comment_flags($prow), 0);
            $j = call_api("=comment", $author, ["c" => "new", "text" => "Author comment"], $prow);
            xassert($j->ok);
            $cid = $j->comment->cid;

            $j = call_api("=comment", $chair, ["c" => "new", "text" => "Chair comment", "visibility" => "a"], $prow);
            xassert($j->ok);
            $cid2 = $j->comment->cid;
            $crow2 = $prow->fetch_comments("commentId={$cid2}")[0];

            // without comment:write scope, the failure names the scope,
            // plus any other reasons
            $author->set_scope("comment:read");
            xassert_eqq($author->new_comment_flags($prow), 0);
            $whyNot = $author->perm_edit_comment($prow, CommentInfo::make_new_template($author, $prow));
            xassert_eqq($whyNot["scope"] ?? null, TokenScope::S_CMT_WRITE);
            xassert(!($whyNot["differentReviewer"] ?? false));
            xassert_eqq($whyNot["permission"] ?? null, null);
            $whyNot = $author->perm_edit_comment($prow, $crow2);
            xassert_eqq($whyNot["scope"] ?? null, TokenScope::S_CMT_WRITE);
            xassert($whyNot["differentReviewer"] ?? false);
            $author->set_scope();

            // hidden reject: author can still comment
            xassert_assign($chair, "paper,action,decision\n1,decision,reject\n");
            $prow = $this->conf->checked_paper_by_id(1);
            xassert(!$author->can_view_decision($prow));
            xassert_neqq($author->new_comment_flags($prow), 0);

            // visible reject: author cannot create or edit comments
            $this->conf->save_refresh_setting("au_seedec", 2);
            $prow = $this->conf->checked_paper_by_id(1);
            xassert($author->can_view_decision($prow));
            xassert_eqq($author->new_comment_flags($prow), 0);
            $whyNot = $author->perm_edit_comment($prow, CommentInfo::make_new_template($author, $prow));
            xassert_eqq($whyNot["permission"] ?? null, "comment:edit");
            xassert(!($whyNot["differentReviewer"] ?? false));
            $j = call_api("=comment", $author, ["c" => "new", "text" => "Another comment"], $prow);
            xassert(!$j->ok);
            $crow = $prow->fetch_comments("commentId={$cid}")[0];
            xassert(!$author->can_edit_comment($prow, $crow));
            $j = call_api("=comment", $author, ["c" => (string) $cid, "text" => "Edited comment"], $prow);
            xassert(!$j->ok);

            // visible reject, chair author: commenting requires a conflict override
            xassert_assign($chair, "paper,action,user\n1,contact,chair@_.com\n");
            $prow = $this->conf->checked_paper_by_id(1);
            xassert($chair->can_view_decision($prow));
            xassert_eqq($chair->new_comment_flags($prow), 0);
            $whyNot = $chair->perm_edit_comment($prow, CommentInfo::make_new_template($chair, $prow));
            xassert_eqq($whyNot["permission"] ?? null, "comment:edit");
            xassert($whyNot["override"] ?? false);
            $overrides = $chair->add_overrides(Contact::OVERRIDE_CONFLICT);
            xassert_neqq($chair->new_comment_flags($prow), 0);
            xassert_eqq($chair->perm_edit_comment($prow, CommentInfo::make_new_template($chair, $prow)), null);
            $chair->set_overrides($overrides);
            unset($overrides);
            $restore_chair_conflict();

            // visible accept: author can comment
            xassert_assign($chair, "paper,action,decision\n1,decision,accept\n");
            $prow = $this->conf->checked_paper_by_id(1);
            xassert($author->can_view_decision($prow));
            xassert_neqq($author->new_comment_flags($prow), 0);
            xassert($author->can_edit_comment($prow, $crow));
        } finally {
            $author->set_scope();
            if (isset($overrides)) {
                $chair->set_overrides($overrides);
            }
            if (isset($cid)) {
                $this->conf->qe("delete from PaperComment where paperId=1 and commentId=?", $cid);
            }
            if (isset($cid2)) {
                $this->conf->qe("delete from PaperComment where paperId=1 and commentId=?", $cid2);
            }
            $restore_chair_conflict();
            xassert_assign($chair, "paper,action,decision\n1,cleardecision,any\n");
            MailChecker::clear();
            $this->conf->save_refresh_setting("seedec", $old_seedec);
            $this->conf->save_refresh_setting("au_seedec", $old_au_seedec);
            $this->conf->save_refresh_setting("cmt_author", $old_cmt_author);
            $this->conf->save_refresh_setting("cmt_always", $old_cmt_always);
        }
    }

    function test_tracker_permissionizer() {
        $user_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red

        $this->conf->save_refresh_setting("tracks", 1, '{"green":{"admin":"+red"}}');
        self::run_assignment($this->u_chair, "paper,tag\nall,-green\n3 9 13 17,green\n", true);
        SiteLoader::autoload("MeetingTracker");

        $permissionizer = new MeetingTracker_Permissionizer($this->conf, [1, 2, 3]);
        xassert_eqq($permissionizer->admin_perm(), []);
        xassert($permissionizer->check_admin_perm($this->conf->root_user()));
        xassert(!$permissionizer->check_admin_perm($user_jon));

        $permissionizer = new MeetingTracker_Permissionizer($this->conf, [3, 9, 13]);
        xassert_eqq($permissionizer->admin_perm(), [["+red"]]);
        xassert($permissionizer->check_admin_perm($this->conf->root_user()));
        xassert($permissionizer->check_admin_perm($user_jon));

        xassert_eqq($permissionizer->default_visibility(), "all");
        $this->conf->save_refresh_setting("tracks", 1, '{"green":{"admin":"+red","view":"-blue"}}');
        $permissionizer = new MeetingTracker_Permissionizer($this->conf, [3, 9, 13]);
        xassert_eqq($permissionizer->default_visibility(), "-blue");

        $this->conf->save_refresh_setting("tracks", null);
    }

    /** `has_permission(null)` must stay true for every user, PC or not.
     * `Conf::permissive_track_tag_for` passes an unrestricted (null) track perm to
     * it, and `Contact::can_view_some_review_identity` uses that so an external
     * (non-PC) reviewer gets review-identity visibility from a track that does not
     * restrict VIEWREVID. This pins the invariant noted in Contact::has_permission. */
    function test_has_permission_null_invariant() {
        xassert(!$this->u_kohler->isPC);
        xassert($this->u_kohler->has_permission(null));
        xassert($this->u_nobody->has_permission(null));

        // a non-default track with no VIEWREVID restriction is "permissively"
        // matched by a non-PC user precisely because has_permission(null) is true
        $this->conf->save_refresh_setting("tracks", 1, '{"green":{"admin":"+red"}}');
        Contact::update_rights();
        xassert_neqq($this->conf->permissive_track_tag_for($this->u_kohler, Track::VIEWREVID), null);
        $this->conf->save_refresh_setting("tracks", null);
        Contact::update_rights();
    }

    function test_tracks() {
        $user_jon = $this->conf->checked_user_by_email("jon@cs.ucl.ac.uk"); // pc, red
        $user_randy = $this->conf->checked_user_by_email("randy@cs.berkeley.edu"); // author

        // tracks and view-paper permissions
        self::run_assignment($this->u_chair, "paper,tag\nall,-green\n3 9 13 17,green\n", true);
        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"view\":\"-red\"},\"_\":{\"view\":\"+red\"}}");
        $this->conf->save_refresh_setting("viewrev", 1);
        $this->conf->save_refresh_setting("viewrevid", 1);
        xassert($user_jon->has_tag("red"));
        xassert(!$this->u_marina->has_tag("red"));

        $paper13 = $user_jon->checked_paper_by_id(13);
        xassert($paper13->has_tag("green"));
        xassert(!$paper13->has_author($user_jon));
        xassert(!$paper13->has_reviewer($user_jon));
        xassert(!$paper13->has_author($this->u_marina));
        xassert(!$paper13->has_reviewer($this->u_marina));

        xassert(!$user_jon->can_view_paper($paper13));
        xassert(!$user_jon->can_view_pdf($paper13));
        xassert(!$user_jon->can_view_review($paper13, null));
        xassert(!$user_jon->can_view_review_identity($paper13, null));
        xassert($user_jon->pc_track_assignable($paper13));
        xassert($user_jon->pc_assignable($paper13));
        xassert(!$user_jon->can_edit_some_review($paper13));
        xassert($this->u_marina->can_view_paper($paper13));
        xassert($this->u_marina->can_view_pdf($paper13));
        xassert($this->u_marina->can_view_review($paper13, null));
        xassert($this->u_marina->can_view_review_identity($paper13, null));
        xassert($this->u_marina->pc_track_assignable($paper13));
        xassert($this->u_marina->pc_assignable($paper13));
        xassert($this->u_marina->can_edit_some_review($paper13));

        xassert($user_jon->can_view_some_review_identity());
        xassert($this->u_marina->can_view_some_review_identity());
        xassert(!$user_randy->can_view_some_review_identity());
        xassert(!$this->u_nobody->can_view_some_review_identity());
        $this->conf->save_refresh_setting("rev_blind", 0);
        Contact::update_rights();
        xassert($user_jon->can_view_some_review_identity());
        xassert($this->u_marina->can_view_some_review_identity());
        // `rev_blind` no longer affects reviewers.
        xassert(!$user_randy->can_view_some_review_identity());
        xassert(!$this->u_nobody->can_view_some_review_identity());
        $this->conf->save_refresh_setting("rev_blind", null);
        Contact::update_rights();
        xassert($user_jon->can_view_some_review_identity());
        xassert($this->u_marina->can_view_some_review_identity());
        xassert(!$user_randy->can_view_some_review_identity());
        xassert(!$this->u_nobody->can_view_some_review_identity());

        $paper14 = $user_jon->checked_paper_by_id(14);
        xassert(!$paper14->has_tag("green"));
        xassert(!$paper14->has_author($user_jon));
        xassert(!$paper14->has_reviewer($user_jon));
        xassert(!$paper14->has_author($this->u_marina));
        xassert(!$paper14->has_reviewer($this->u_marina));

        xassert($user_jon->can_view_paper($paper14));
        xassert($user_jon->can_view_pdf($paper14));
        xassert($user_jon->can_view_review($paper14, null));
        xassert($user_jon->can_view_review_identity($paper14, null));
        xassert($user_jon->pc_track_assignable($paper14));
        xassert($user_jon->pc_assignable($paper14));
        xassert($user_jon->can_edit_some_review($paper14));
        xassert(!$this->u_marina->can_view_paper($paper14));
        xassert(!$this->u_marina->can_view_pdf($paper14));
        xassert(!$this->u_marina->can_view_review($paper14, null));
        xassert(!$this->u_marina->can_view_review_identity($paper14, null));
        xassert($this->u_marina->pc_track_assignable($paper14));
        xassert($this->u_marina->pc_assignable($paper14));
        xassert(!$this->u_marina->can_edit_some_review($paper14));

        xassert_assign($this->u_chair, "paper,action,user\n13,primary,jon@cs.ucl.ac.uk\n");
        xassert_assign($this->u_chair, "paper,action,user\n14,primary,jon@cs.ucl.ac.uk\n");
        xassert_assign($this->u_chair, "paper,action,user\n13,primary,marina@poema.ru\n");
        xassert_assign($this->u_chair, "paper,action,user\n14,primary,marina@poema.ru\n");
        xassert_assign($this->u_chair, "paper,action,user\n13-14,clearreview,jon@cs.ucl.ac.uk\n13-14,clearreview,marina@poema.ru\n");

        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"view\":\"-red\",\"assrev\":\"-red\"},\"_\":{\"view\":\"+red\",\"assrev\":\"+red\"}}");

        xassert(!$user_jon->can_view_paper($paper13));
        xassert(!$user_jon->can_view_pdf($paper13));
        xassert(!$user_jon->can_view_review($paper13, null));
        xassert(!$user_jon->can_view_review_identity($paper13, null));
        xassert(!$user_jon->pc_track_assignable($paper13));
        xassert(!$user_jon->pc_assignable($paper13));
        xassert(!$user_jon->can_edit_some_review($paper13));
        xassert($this->u_marina->can_view_paper($paper13));
        xassert($this->u_marina->can_view_pdf($paper13));
        xassert($this->u_marina->can_view_review($paper13, null));
        xassert($this->u_marina->can_view_review_identity($paper13, null));
        xassert($this->u_marina->pc_track_assignable($paper13));
        xassert($this->u_marina->pc_assignable($paper13));
        xassert($this->u_marina->can_edit_some_review($paper13));

        xassert($user_jon->can_view_paper($paper14));
        xassert($user_jon->can_view_pdf($paper14));
        xassert($user_jon->can_view_review($paper14, null));
        xassert($user_jon->can_view_review_identity($paper14, null));
        xassert($user_jon->pc_track_assignable($paper14));
        xassert($user_jon->pc_assignable($paper14));
        xassert($user_jon->can_edit_some_review($paper14));
        xassert(!$this->u_marina->can_view_paper($paper14));
        xassert(!$this->u_marina->can_view_pdf($paper14));
        xassert(!$this->u_marina->can_view_review($paper14, null));
        xassert(!$this->u_marina->can_view_review_identity($paper14, null));
        xassert(!$this->u_marina->pc_track_assignable($paper14));
        xassert(!$this->u_marina->pc_assignable($paper14));
        xassert(!$this->u_marina->can_edit_some_review($paper14));

        xassert_assign_fail($this->u_chair, "paper,action,user\n13,primary,jon@cs.ucl.ac.uk\n");
        xassert_assign($this->u_chair, "paper,action,user\n14,primary,jon@cs.ucl.ac.uk\n");
        xassert_assign($this->u_chair, "paper,action,user\n13,primary,marina@poema.ru\n");
        xassert_assign_fail($this->u_chair, "paper,action,user\n14,primary,marina@poema.ru\n");
        xassert_assign($this->u_chair, "paper,action,user\n13-14,clearreview,jon@cs.ucl.ac.uk\n13-14,clearreview,marina@poema.ru\n");

        // combinations of tracks
        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"view\":\"-red\",\"assrev\":\"-red\"},\"red\":{\"view\":\"+red\"},\"blue\":{\"view\":\"+blue\"},\"_\":{\"view\":\"+red\",\"assrev\":\"+red\"}}");

        // 1: none; 2: red; 3: green; 4: red green; 5: blue;
        // 6: red blue; 7: green blue; 8: red green blue
        xassert_assign($this->u_chair, "paper,tag\nall,-green\nall,-red\nall,-blue\n2 4 6 8,+red\n3 4 7 8,+green\n5 6 7 8,+blue\n");
        xassert_assign($this->u_chair, "paper,action,user\nall,clearadministrator\nall,clearlead\n");
        xassert_search($this->u_chair, "#red", "2 4 6 8");
        xassert_search($this->u_chair, "#green", "3 4 7 8");
        xassert_search($this->u_chair, "#blue", "5 6 7 8");

        $user_floyd = $this->conf->checked_user_by_email("floyd@ee.lbl.gov");
        $user_pfrancis = $this->conf->checked_user_by_email("pfrancis@ntt.jp");
        xassert(!$this->u_marina->has_tag("red") && !$this->u_marina->has_tag("blue"));
        xassert($this->u_estrin->has_tag("red") && !$this->u_estrin->has_tag("blue"));
        xassert(!$user_pfrancis->has_tag("red") && $user_pfrancis->has_tag("blue"));
        xassert($user_floyd->has_tag("red") && $user_floyd->has_tag("blue"));

        for ($pid = 1; $pid <= 8; ++$pid) {
            $paper = $this->u_chair->checked_paper_by_id($pid);
            foreach ([$this->u_marina, $this->u_estrin, $user_pfrancis, $user_floyd] as $cidx => $user) {
                if ((!($cidx & 1) && (($pid - 1) & 2)) /* user not red && paper green */
                    || (($cidx & 1) && ($pid === 1 || (($pid - 1) & 1))) /* user red && paper red or none */
                    || (($cidx & 2) && (($pid - 1) & 4))) /* user blue && paper blue */
                    xassert($user->can_view_paper($paper), "user {$user->email} can view paper $pid");
                else
                    xassert(!$user->can_view_paper($paper), "user {$user->email} can't view paper $pid");
            }
        }

        // primary administrators
        $this->conf->save_refresh_setting("tracks", null);
        for ($pid = 1; $pid <= 3; ++$pid) {
            $p = $this->u_chair->checked_paper_by_id($pid);
            xassert($this->u_chair->allow_admin($p));
            xassert(!$this->u_marina->allow_admin($p));
            xassert($this->u_chair->is_admin($p));
            xassert($this->u_chair->is_primary_administrator($p));
        }
        xassert_assign($this->u_chair, "paper,action,user\n2,administrator,marina@poema.ru");
        for ($pid = 1; $pid <= 3; ++$pid) {
            $p = $this->u_chair->checked_paper_by_id($pid);
            xassert($this->u_chair->allow_admin($p));
            xassert_eqq($this->u_marina->allow_admin($p), $pid === 2);
            xassert($this->u_chair->is_admin($p));
            xassert_eqq($this->u_marina->is_admin($p), $pid === 2);
            xassert_eqq($this->u_chair->is_primary_administrator($p), $pid !== 2);
            xassert_eqq($this->u_marina->is_primary_administrator($p), $pid === 2);
        }
        $this->conf->save_refresh_setting("tracks", 1, "{\"green\":{\"admin\":\"+red\"}}");
        for ($pid = 1; $pid <= 3; ++$pid) {
            $p = $this->u_chair->checked_paper_by_id($pid);
            xassert($this->u_chair->allow_admin($p));
            xassert_eqq($this->u_marina->allow_admin($p), $pid === 2);
            xassert_eqq($this->u_estrin->allow_admin($p), $pid === 3);
            xassert($this->u_chair->is_admin($p));
            xassert_eqq($this->u_marina->is_admin($p), $pid === 2);
            xassert_eqq($this->u_estrin->is_admin($p), $pid === 3);
            xassert_eqq($this->u_chair->is_primary_administrator($p), $pid === 1);
            xassert_eqq($this->u_marina->is_primary_administrator($p), $pid === 2);
            xassert_eqq($this->u_estrin->is_primary_administrator($p), $pid === 3);
        }
        $this->conf->save_refresh_setting("tracks", null);

        // check content upload
        $paper30 = $this->u_chair->checked_paper_by_id(30);
        $old_hash = $paper30->document(DTYPE_SUBMISSION)->text_hash();
        $ps = new PaperStatus($this->conf->root_user());
        $ps->save_paper_json(json_decode('{"id":30,"submission":{"content_file":"/etc/passwd","mimetype":"application/pdf"}}'));
        xassert($ps->has_error_at("submission"));
        $paper30 = $this->u_chair->checked_paper_by_id(30);
        xassert_eqq($paper30->document(DTYPE_SUBMISSION)->text_hash(), $old_hash);
        $ps->save_paper_json(json_decode('{"id":30,"submission":{"content_file":"./../../../../etc/passwd","mimetype":"application/pdf"}}'));
        xassert($ps->has_error_at("submission"));
        $paper30 = $this->u_chair->checked_paper_by_id(30);
        xassert_eqq($paper30->document(DTYPE_SUBMISSION)->text_hash(), $old_hash);

        // check accept invariant
        xassert_search($this->u_chair, "dec:yes", "");
        xassert(!$this->conf->setting("paperacc"));
        xassert_assign($this->u_chair, "paper,decision\n1,accept\n");
        xassert_search($this->u_chair, "dec:yes", "1");
        xassert($this->conf->setting("paperacc"));

        // check reviewAuthorSeen
        $user_author2 = $this->conf->checked_user_by_email("micke@cdt.luth.se");
        $user_pdruschel = $this->conf->checked_user_by_email("pdruschel@cs.rice.edu"); // pc
        $paper2 = $this->conf->checked_paper_by_id(2);
        $review2b = fresh_review($paper2, $user_pdruschel);
        xassert(!$user_author2->can_view_review($paper2, $review2b));
        xassert(!$review2b->reviewAuthorSeen);
        $this->conf->save_refresh_setting("au_seerev", Conf::AUSEEREV_YES);
        xassert($user_author2->can_view_review($paper2, $review2b));

        $pex = new PaperExport($this->u_chair);
        $rjson = $pex->review_json($paper2, $review2b);
        $this->conf->call_shutdown_function("ReviewAuthorSeenUpdate");
        $review2b = fresh_review($paper2, $user_pdruschel);
        xassert(!$review2b->reviewAuthorSeen);

        $pex = new PaperExport($user_author2);
        $rjson = $pex->review_json($paper2, $review2b);
        $this->conf->call_shutdown_function("ReviewAuthorSeenUpdate");
        $review2b = fresh_review($paper2, $user_pdruschel);
        xassert(!!$review2b->reviewAuthorSeen);

        // check review visibility
        $this->conf->save_refresh_setting("au_seerev", null);
        xassert_eqq($this->conf->_au_seerev, null);
        xassert(!$user_author2->can_view_review($paper2, $review2b));
        xassert($paper2->has_tag("fart"));
        xassert(!$paper2->has_tag("faart"));
        $this->conf->save_refresh_setting("au_seerev", Conf::AUSEEREV_SEARCH);
        $this->conf->save_refresh_setting("tag_au_seerev", 1, "fart");
        xassert($user_author2->can_view_review($paper2, $review2b));
        $this->conf->save_refresh_setting("tag_au_seerev", 1, "faart");
        xassert(!$user_author2->can_view_review($paper2, $review2b));
        $this->conf->save_refresh_setting("resp_active", 1);
        $this->conf->save_refresh_setting("responses", 1, '[{"open":1,"done":' . (Conf::$now + 100) . '}]');
        xassert($user_author2->can_view_review($paper2, $review2b));
        $this->conf->save_refresh_setting("au_seerev", null);
        xassert_eqq($this->conf->_au_seerev, null);
        xassert($user_author2->can_view_review($paper2, $review2b));
        $this->conf->save_refresh_setting("resp_active", null);
        xassert(!$user_author2->can_view_review($paper2, $review2b));

        // more tags
        $this->conf->save_refresh_setting("tag_vote", 1, "vote#10 crap#3");
        $this->conf->save_refresh_setting("tag_approval", 1, "app#0");
        $this->conf->update_automatic_tags();
        xassert_assign($this->u_chair,
            "paper,tag\n16,+huitema~vote#5 +crowcroft~vote#1 +crowcroft~crap#2 +estrin~app +estrin~crap#1 +estrin~bar");
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16->tag_value("{$this->u_estrin->contactId}~crap"), 1.0);
        xassert_eqq($paper16->tag_value("{$this->u_estrin->contactId}~app"), 0.0);
        xassert_eqq($paper16->tag_value("vote"), 6.0);
        xassert_eqq($paper16->tag_value("crap"), 3.0);
        xassert_eqq($paper16->tag_value("app"), 1.0);
        xassert_eqq($paper16->sorted_viewable_tags($this->u_chair), " app#1 crap#3 vote#6");
        xassert_eqq($paper16->sorted_searchable_tags($this->u_chair), " 2~vote#5 4~app#0 4~bar#0 4~crap#1 8~crap#2 8~vote#1 app#1 crap#3 vote#6");
        xassert(!$this->u_marina->allow_admin($paper16));
        xassert_eqq($paper16->sorted_viewable_tags($this->u_marina), " app#1 crap#3 vote#6");
        xassert_eqq($paper16->sorted_searchable_tags($this->u_marina), " 2~vote#5 4~app#0 4~crap#1 8~crap#2 8~vote#1 app#1 crap#3 vote#6");
        xassert(SettingValues::make_request($this->u_chair, [
            "has_tag_vote_approval" => 1, "tag_vote_approval" => ""
        ])->execute());
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16->sorted_searchable_tags($this->u_chair), " 2~vote#5 4~app#0 4~bar#0 4~crap#1 8~crap#2 8~vote#1 crap#3 vote#6");
        xassert_eqq($paper16->sorted_viewable_tags($this->u_marina), " crap#3 vote#6");
        xassert_eqq($paper16->sorted_searchable_tags($this->u_marina), " 2~vote#5 4~crap#1 8~crap#2 8~vote#1 crap#3 vote#6");
        xassert_assign($this->u_chair, "paper,tag\n16,+floyd~app#0");
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16->sorted_searchable_tags($this->u_chair), " 2~vote#5 4~app#0 4~bar#0 4~crap#1 8~crap#2 8~vote#1 17~app#0 crap#3 vote#6");

        xassert(SettingValues::make_request($this->u_chair, [
            "has_tag_vote_approval" => 1, "tag_vote_approval" => "app"
        ])->execute());
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16->sorted_viewable_tags($this->u_marina), " app#2 crap#3 vote#6");
        xassert_eqq($paper16->sorted_searchable_tags($this->u_chair), " 2~vote#5 4~app#0 4~bar#0 4~crap#1 8~crap#2 8~vote#1 17~app#0 app#2 crap#3 vote#6");

        xassert(SettingValues::make_request($this->u_chair, [
            "has_tag_vote_approval" => 1, "tag_vote_approval" => "app app2"
        ])->execute());
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16->sorted_viewable_tags($this->u_marina), " app#2 crap#3 vote#6");
        xassert_eqq($paper16->sorted_searchable_tags($this->u_chair), " 2~vote#5 4~app#0 4~bar#0 4~crap#1 8~crap#2 8~vote#1 17~app#0 app#2 crap#3 vote#6");

        $this->conf->save_refresh_setting("tag_approval", null);
        xassert_assign($this->u_chair, "paper,action,notify\n16,withdraw,no\n");
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16->sorted_searchable_tags($this->u_marina), " app#2");
        xassert_eqq($paper16->sorted_searchable_tags($this->u_estrin), " 4~app#0 4~bar#0 app#2");
        xassert_assign($this->u_chair, "paper,action\n16,revive\n");
        MailChecker::check0();

        ConfInvariants::test_all($this->conf);

        // assignment synonyms
        $user_varghese = $this->conf->checked_user_by_email("varghese@ccrc.wustl.edu"); // pc
        xassert_eqq($paper16->preference($user_varghese)->as_list(), [0, null]);
        xassert_assign($user_varghese, "ID,Title,Preference\n16,Potential Benefits of Delta Encoding and Data Compression for HTTP,1X\n");
        $paper16->load_preferences();
        xassert_eqq($paper16->preference($user_varghese)->as_list(), [1, 1]);

        xassert_eq($paper16->leadContactId, 0);
        xassert_assign($this->u_chair, "paperID,lead\n16,varghese\n", true);
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert_eq($paper16->leadContactId, $user_varghese->contactId);
    }

    function test_review_visibility_settings() {
        xassert_eqq($this->conf->_au_seerev, null);
        $paper10 = $this->conf->checked_paper_by_id(10);
        $paper2 = $this->conf->checked_paper_by_id(2);
        xassert(!$paper10->has_tag("fart"));
        xassert(!$paper10->has_tag("faart"));
        xassert($paper2->has_tag("fart"));
        xassert(!$paper2->has_tag("faart"));
        xassert(!$paper10->can_author_view_submitted_review());
        xassert(!$paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author" => Conf::AUSEEREV_SEARCH,
            "review_visibility_author_tags" => "fart"
        ])->execute());
        xassert(!$paper10->can_author_view_submitted_review());
        xassert($paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author_condition" => "#fart"
        ])->execute());
        xassert(!$paper10->can_author_view_submitted_review());
        xassert($paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author" => Conf::AUSEEREV_YES,
            "review_visibility_author_condition" => "#fart"
        ])->execute());
        xassert($paper10->can_author_view_submitted_review());
        xassert($paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author_condition" => "#fart OR 10"
        ])->execute());
        xassert($paper10->can_author_view_submitted_review());
        xassert($paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author" => Conf::AUSEEREV_NO,
            "review_visibility_author_condition" => "#fart"
        ])->execute());
        xassert(!$paper10->can_author_view_submitted_review());
        xassert(!$paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author" => Conf::AUSEEREV_SEARCH,
            "review_visibility_author_condition" => "#faart"
        ])->execute());
        xassert(!$paper10->can_author_view_submitted_review());
        xassert(!$paper2->can_author_view_submitted_review());

        xassert(SettingValues::make_request($this->u_chair, [
            "review_visibility_author" => Conf::AUSEEREV_NO,
            "review_visibility_author_tags" => ""
        ])->execute());
    }

    function test_author_view_capability_users() {
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        $paper19 = $this->u_chair->checked_paper_by_id(19);
        $blank1 = Contact::make($this->conf);
        $blank1->set_capability("@av19", true);
        $blank2 = Contact::make($this->conf);
        $blank2->set_capability("@av16", true);
        xassert($blank1->can_view_paper($paper19));
        xassert(!$blank1->can_view_paper($paper16));
        xassert(!$blank2->can_view_paper($paper19));
        xassert($blank2->can_view_paper($paper16));
        $blank2->set_capability("@av16", null);
        xassert($blank1->can_view_paper($paper19));
        xassert(!$blank1->can_view_paper($paper16));
        xassert(!$blank2->can_view_paper($paper19));
        xassert(!$blank2->can_view_paper($paper16));

        $pset = $blank1->paper_set(["author" => true]);
        xassert_array_eqq($pset->paper_ids(), [19]);
        $pset = $this->u_mogul->paper_set(["author" => true]);
        xassert_array_eqq($pset->paper_ids(), [16]);
        $this->u_mogul->set_capability("@av12", true);
        $pset = $this->u_mogul->paper_set(["author" => true]);
        xassert_array_eqq($pset->paper_ids(), [12, 16]);
    }

    function test_share_link_without_expiration() {
        // `expires_in` values meaning "no expiration" create a link that
        // never expires
        foreach (["0", "none", "never", ""] as $ei) {
            $jr = call_api("=share", $this->u_chair, TestQreq::post(["p" => 19, "share" => "new", "expires_in" => $ei]));
            xassert_eqq($jr->ok, true);
            xassert(is_string($jr->token ?? null));
            xassert(!isset($jr->expires_at));
            $tok = AuthorView_Capability::find($this->conf->checked_paper_by_id(19));
            xassert($tok && $tok->salt === $jr->token);
            xassert_eqq($tok->timeInvalid, 0);
        }
        foreach (["0", "none"] as $ei) {
            xassert_assign($this->u_chair, "action,paper,share,expires_in\nshare,19,new,{$ei}\n");
            $tok = AuthorView_Capability::find($this->conf->checked_paper_by_id(19));
            xassert($tok && $tok->timeInvalid === 0);
        }

        // a positive duration still expires
        $jr = call_api("=share", $this->u_chair, TestQreq::post(["p" => 19, "share" => "new", "expires_in" => "3600"]));
        xassert_eqq($jr->ok, true);
        xassert_eqq($jr->expires_at ?? null, Conf::$now + 3600);

        $jr = call_api("=share", $this->u_chair, TestQreq::post(["p" => 19, "share" => "no"]));
        xassert_eqq($jr->ok, true);
        xassert(!AuthorView_Capability::find($this->conf->checked_paper_by_id(19)));
    }

    function test_make_anonymous_user_nologin() {
        xassert(!maybe_user("anonymous10"));
        $u = Contact::make_keyed($this->conf, [
            "email" => "anonymous10",
            "disablement" => Contact::CF_UDISABLED
        ])->store(Contact::SAVE_ANY_EMAIL);
        xassert($u->contactId > 0);
        xassert_eqq($this->conf->fetch_value("select password from ContactInfo where email='anonymous10'"), " nologin");
    }

    function test_user_registration() {
        xassert(!maybe_user("sclinx@leland.stanford.edu"));
        $u = Contact::make_keyed($this->conf, ["email" => "sclinx@leland.stanford.edu", "name" => "Stephen Lon", "affiliation" => "Fart World"])->store();
        xassert(!!$u);
        xassert($u->contactId > 0);
        xassert_eqq($u->email, "sclinx@leland.stanford.edu");
        xassert_eqq($u->firstName, "Stephen");
        xassert_eqq($u->lastName, "Lon");
        xassert_eqq($u->affiliation, "Fart World");

        xassert(!maybe_user("scliny@leland.stanford.edu"));
        $u = Contact::make_keyed($this->conf, ["email" => "scliny@leland.stanford.edu", "affiliation" => "Fart World"])->store();
        xassert(!!$u);
        xassert($u->contactId > 0);
        xassert_eqq($u->email, "scliny@leland.stanford.edu");
        xassert_eqq($u->firstName, "");
        xassert_eqq($u->lastName, "");
        xassert_eqq($u->affiliation, "Fart World");

        // registering email of an author grants author privilege
        $u = maybe_user("thalerd@eecs.umich.edu");
        xassert(!!$u);
        xassert_eqq($u->disabled_flags(), Contact::CF_PLACEHOLDER);
        $u = Contact::make_email($this->conf, "thalerd@eecs.umich.edu")->store();
        assert($u !== null);
        xassert($u->contactId > 0);
        xassert_eqq($u->email, "thalerd@eecs.umich.edu");
        xassert_eqq($u->firstName, "David");
        xassert_eqq($u->lastName, "Thaler");
        xassert_eqq($u->affiliation, "University of Michigan");
        xassert_eqq($u->disabled_flags(), 0);
        xassert($this->conf->checked_paper_by_id(27)->has_author($u));

        // registration-time name overrides author name
        $u = maybe_user("schwartz@ctr.columbia.edu");
        xassert(!!$u);
        xassert_eqq($u->disabled_flags(), Contact::CF_PLACEHOLDER);
        $u = Contact::make_keyed($this->conf, ["email" => "schwartz@ctr.columbia.edu", "first" => "cengiz!", "last" => "SCHwarTZ", "affiliation" => "Coyumbia"])->store();
        assert($u !== null);
        xassert($u->contactId > 0);
        xassert_eqq($u->email, "schwartz@ctr.columbia.edu");
        xassert_eqq($u->firstName, "cengiz!");
        xassert_eqq($u->lastName, "SCHwarTZ");
        xassert_eqq($u->affiliation, "Coyumbia");
        xassert_eqq($u->disabled_flags(), 0);
        xassert($this->conf->checked_paper_by_id(26)->has_author($u));
    }

    function test_can_view_user_tags() {
        xassert($this->u_chair->can_view_user_tags());
        xassert($this->u_estrin->can_view_user_tags());
        xassert(!$this->u_kohler->can_view_user_tags());
        xassert(!$this->u_van->can_view_user_tags());
        xassert(!$this->u_nobody->can_view_user_tags());
    }

    function test_sub_blind() {
        $user_diot = $this->conf->checked_user_by_email("christophe.diot@sophia.inria.fr");
        $user_pdruschel = $this->conf->checked_user_by_email("pdruschel@cs.rice.edu");

        xassert_assign($this->u_chair, "paper,lead\n17,pdruschel\n");
        $paper17 = $this->u_mgbaker->checked_paper_by_id(17);
        xassert_eqq($paper17->review_type($this->u_mgbaker), REVIEW_PRIMARY);
        xassert_eqq($paper17->review_type($user_diot), 0);

        xassert(!$this->u_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        xassert(!$user_pdruschel->can_view_authors($paper17));

        $this->conf->save_setting("sub_blind", Conf::BLIND_NEVER);
        Contact::update_rights();
        xassert($this->u_mgbaker->can_view_authors($paper17));
        xassert($user_diot->can_view_authors($paper17));
        xassert($user_pdruschel->can_view_authors($paper17));

        $this->conf->save_setting("sub_blind", Conf::BLIND_OPTIONAL);
        Contact::update_rights();
        xassert(!$this->u_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        xassert(!$user_pdruschel->can_view_authors($paper17));

        $this->conf->save_setting("sub_blind", Conf::BLIND_UNTILREVIEW);
        Contact::update_rights();
        xassert(!$this->u_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        xassert(!$user_pdruschel->can_view_authors($paper17));

        $this->conf->save_refresh_setting("sub_blind", null);
        xassert_eqq($this->conf->setting("sub_blind"), Conf::BLIND_ALWAYS);
    }

    function test_search_authors() {
        // simple search
        $j = search_json($this->u_shenker, "au:berkeley", "id title");
        xassert_eqq(join(";", array_keys($j)), "1;6;13;15;24");

        // "and"
        xassert_search($this->u_shenker, "au:berkeley fountain", "24");
        xassert_search($this->u_shenker, "au:berkeley (fountain)", "24");
        xassert_search($this->u_shenker, "au:berkeley (fountain", "24");
        xassert_search($this->u_shenker, "au:berkeley fountain)", "24");
        xassert_search($this->u_shenker, "fountain au:berkeley", "24");
        xassert_search($this->u_shenker, "(fountain) au:berkeley", "24");
        xassert_search($this->u_shenker, "(fountain au:berkeley", "24");
        xassert_search($this->u_shenker, "fountain) au:berkeley", "24");

        // more complex author searches
        xassert_search($this->u_shenker, "au:estrin@usc.edu", "1");
        xassert_search($this->u_shenker, "au:usc.edu", "1");
        xassert_search($this->u_shenker, "au:stanford.edu", "3 18 19");
        xassert_search($this->u_shenker, "au:*@*.stanford.edu", "3 18 19");
        xassert_search($this->u_shenker, "au:n*@*u", "3 10");
    }

    function test_search_sort() {
        xassert_search($this->u_shenker, "au:berkeley sort:title", "24 15 13 1 6");
        xassert_search($this->u_shenker, "au:berkeley sort:[title]", "24 15 13 1 6");
        xassert_search($this->u_shenker, "au:berkeley sort:title[down forward]", "24 15 13 1 6");
        xassert_search($this->u_shenker, "au:berkeley sort:title[down,forward]", "24 15 13 1 6");
        xassert_search($this->u_shenker, "au:berkeley sort:-title", "6 1 13 15 24");
        xassert_search($this->u_shenker, "au:berkeley sort:title[reverse]", "6 1 13 15 24");
        xassert_search($this->u_shenker, "au:berkeley sort:[title reverse]", "6 1 13 15 24");
        xassert_search($this->u_shenker, "au:berkeley sort:[title down]", "6 1 13 15 24");
        xassert_search($this->u_shenker, "au:berkeley sort:[title down forward]", "24 15 13 1 6");
        xassert_search($this->u_shenker, "au:berkeley sort:[-title]", "6 1 13 15 24");
    }

    function test_search_shepherd() {
        $paper11 = $this->u_chair->checked_paper_by_id(11);
        $paper12 = $this->u_chair->checked_paper_by_id(12);
        $j = call_api("=shepherd", $this->u_chair, ["shepherd" => $this->u_estrin->email], $paper11);
        xassert_eqq($j->ok, true);
        $j = call_api("=shepherd", $this->u_chair, ["shepherd" => $this->u_estrin->email], $paper12);
        xassert_eqq($j->ok, true);
        xassert_search($this->u_chair, "shep:any", "11 12");
        xassert_search($this->u_chair, "shep:estrin", "11 12");
        xassert_search($this->u_shenker, "shep:any", "11 12");
        xassert_search($this->u_shenker, "has:shepherd", "11 12");
    }

    function test_search_numeric_order() {
        xassert_search($this->u_chair, "1-5 15-18", "1 2 3 4 5 15 16 17 18");
        xassert_search($this->u_chair, "#1-5 15-#18", "1 2 3 4 5 15 16 17 18");
        xassert_search($this->u_chair, "#1-#5 #15-18", "1 2 3 4 5 15 16 17 18");
        xassert_search($this->u_chair, "5–1 15—18", "5 4 3 2 1 15 16 17 18");
        xassert_search($this->u_chair, "5–1,#15—17,#20", "5 4 3 2 1 15 16 17 20");
        xassert_search($this->u_chair, "13 10 8 9 12", "13 10 8 9 12");
    }

    function test_search_then() {
        xassert_search($this->u_chair, "10-12 THEN re:huitema", "10 11 12 8 13");
        xassert_search($this->u_chair, "10-12 HIGHLIGHT re:huitema", "10 11 12");
        xassert_search($this->u_chair, "10-12 THEN re:huitema THEN 5-6", "10 11 12 8 13 5 6");
        xassert_search($this->u_chair, "(10-12 THEN re:huitema) THEN 5-6", "10 11 12 8 13 5 6");
    }

    function test_search_then_sort() {
        xassert_search($this->u_chair, "10-12 THEN 3-1", "10 11 12 3 2 1");
        xassert_search($this->u_chair, "10-12 THEN 3-1 sort:title", "10 11 12 3 1 2");
        xassert_search($this->u_chair, "(10-12 THEN 3-1) sort:title", "10 12 11 3 2 1");
    }

    function test_search_submission_field() {
        xassert_search($this->u_chair, "has:calories", "1 2 3 4 5");
        xassert_search($this->u_chair, "-has:calories", "6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_search($this->u_chair, "calories:any", "1 2 3 4 5");
        xassert_search($this->u_chair, "calories:none", "6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30");
        xassert_search($this->u_chair, "calories>200", "1 3 4");
        xassert_search($this->u_chair, "calories:<1000", "2 5");
        xassert_search($this->u_chair, "calories:1040", "3 4");
        xassert_search($this->u_chair, "calories≥200", "1 2 3 4");
    }

    function test_search_submission_field_edit_condition() {
        $this->conf->save_refresh_setting("options", 1, '[{"id":1,"name":"Calories","abbr":"calories","type":"numeric","position":1,"display":"default"},{"id":2,"name":"Fattening","type":"numeric","position":2,"display":"default","exists_if":"calories>200"}]');
        $this->conf->qe("insert into PaperOption (paperId,optionId,value) values (1,2,1),(2,2,1),(3,2,1),(4,2,1),(5,2,1)");
        xassert_search($this->u_chair, "has:fattening", "1 3 4");
    }

    function test_withdraw_admin() {
        $paper16 = $this->u_chair->checked_paper_by_id(16);
        xassert($paper16->timeSubmitted > 0);
        xassert_eq($paper16->timeWithdrawn, 0);
        xassert_eqq($paper16->withdrawReason, null);
        MailChecker::clear();
        xassert_assign($this->u_chair, "paper,action,reason,notify\n16,withdraw,Paper is bad,no\n");
        MailChecker::check0();

        $paper16b = $this->u_chair->checked_paper_by_id(16);
        xassert_eqq($paper16b->timeSubmitted, -$paper16->timeSubmitted);
        xassert($paper16b->timeWithdrawn > 0);
        xassert_eqq($paper16b->withdrawReason, "Paper is bad");
        xassert_assign($this->u_chair, "paper,action,reason\n16,revive\n");
    }

    function test_withdraw_author() {
        $paper16 = $this->u_mogul->checked_paper_by_id(16);
        xassert($paper16->timeSubmitted > 0);
        xassert($paper16->timeWithdrawn <= 0);

        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        $paper16 = $this->u_mogul->checked_paper_by_id(16);
        xassert($paper16->timeSubmitted < 0);
        xassert($paper16->timeWithdrawn > 0);
        xassert_eqq($paper16->withdrawReason, "Sucky");

        xassert_assign_fail($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");

        $this->conf->save_refresh_setting("sub_sub", Conf::$now + 5);
        xassert_assign($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");
        $paper16 = $this->u_mogul->checked_paper_by_id(16);
        xassert($paper16->timeSubmitted > 0);
        xassert($paper16->timeWithdrawn <= 0);
    }

    function test_withdraw_reason_normalized() {
        // like PaperStatus, store at most 1024 bytes of valid UTF-8
        $reason = str_repeat("é ", 40000);
        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,{$reason}\n");
        $paper16 = $this->u_mogul->checked_paper_by_id(16);
        xassert($paper16->timeWithdrawn > 0);
        xassert_eqq($paper16->withdrawReason, substr($reason, 0, 1023));

        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,caf\xE9\n");
        $paper16 = $this->u_mogul->checked_paper_by_id(16);
        xassert_eqq($paper16->withdrawReason, "café");

        xassert_assign($this->u_mogul, "paper,action\n16,revive\n");
        $paper16 = $this->u_mogul->checked_paper_by_id(16);
        xassert($paper16->timeWithdrawn <= 0);
    }

    function test_withdraw_nonauthor() {
        xassert_assign_fail($this->u_estrin, "paper,action,reason\n16,withdraw,Fucker\n");
    }

    function test_withdraw_review_interaction() {
        $this->u_chair->assign_review(16, $this->u_mgbaker, REVIEW_PC, []);
        // can withdraw because review not started
        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        xassert_assign($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");

        save_review(16, $this->u_mgbaker, ["ovemer" => 2, "revexp" => 1, "ready" => false]);
        // can withdraw because review not ready
        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        xassert_assign($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");

        save_review(16, $this->u_mgbaker, ["ovemer" => 2, "revexp" => 1, "ready" => true]);
        // can withdraw because review not seen
        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        xassert_assign($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");

        $this->conf->qe("update PaperReview set reviewAuthorSeen=1 where paperId=? and contactId=?", 16, $this->u_mgbaker->contactId);
        // cannot withdraw because review seen
        xassert_assign_fail($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        xassert_search($this->u_chair, "16", "16");

        $this->conf->save_setting("sub_withdraw", 1);
        // can withdraw because setting allows it
        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        xassert_assign($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");

        $this->conf->qe("update Paper set outcome=1 where paperId=?", 16);
        // cannot withdraw because decision set
        xassert_assign_fail($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");

        $this->conf->qe("update Paper set outcome=0 where paperId=?", 16);
        // can withdraw without decision set
        xassert_assign($this->u_mogul, "paper,action,reason\n16,withdraw,Sucky\n");
        xassert_assign($this->u_mogul, "paper,action,reason\n16,revive,Sucky\n");

        $this->conf->save_setting("sub_withdraw", null);
    }

    function test_withdraw_notification() {
        $u = $this->conf->checked_user_by_email("anja@research.att.com");
        xassert_eqq($u->disabled_flags(), 0);
        MailChecker::clear();
        xassert_assign($this->u_chair, "paper,action,reason\n16,withdraw,Suckola\n");
        MailChecker::check_db("withdraw-16-admin-notify");
        xassert_assign($this->u_chair, "paper,action,reason\n16,revive,Suckola\n");
        xassert_assign($this->u_chair, "paper,action,reason,notify\n16,withdraw,Suckola,no\n");
        MailChecker::check0();
        xassert_assign($this->u_chair, "paper,action,reason\n16,revive,Suckola\n");
        xassert_assign($this->u_chair, "paper,action,reason,notify\n16,withdraw,Suckola,yes\n");
        MailChecker::check_db("withdraw-16-admin-notify");
        xassert_assign($this->u_chair, "paper,action,reason\n16,revive,Suckola\n");
    }

    function test_review_tokens() {
        xassert_search($this->u_chair, "re:any 19", "");
        xassert_assign($this->u_chair, "paper,action,user\n19,review,anonymous\n");
        xassert_search($this->u_chair, "re:any 19", "19");
        xassert_search($this->u_chair, "re:1 19", "19");

        // check rev_tokens setting
        ConfInvariants::test_all($this->conf);
        xassert_assign($this->u_chair, "paper,action,user\n19,clearreview,anonymous\n");
        xassert_search($this->u_chair, "re:any 19", "");
        ConfInvariants::test_all($this->conf);
        xassert_assign($this->u_chair, "paper,action,user\n19,review,anonymous\n");

        xassert_assign($this->u_chair, "paper,action,user\n19,review,anonymous\n");
        xassert_search($this->u_chair, "re:1 19", "19");
        xassert_search($this->u_chair, "re:2 19", "");
        xassert_assign($this->u_chair, "paper,action,user\n19,review,new-anonymous\n");
        xassert_search($this->u_chair, "re:1 19", "");
        xassert_search($this->u_chair, "re:2 19", "19");
        xassert_assign($this->u_chair, "paper,action,user\n19,review,new-anonymous\n19,review,new-anonymous\n");
        xassert_search($this->u_chair, "re:1 19", "");
        xassert_search($this->u_chair, "re:4 19", "19");

        // check that there actually are tokens
        $paper19 = $this->u_chair->checked_paper_by_id(19);
        xassert_eqq(count($paper19->all_reviews()), 4);
        $revs = $paper19->reviews_as_list();
        for ($i = 0; $i < 4; ++$i) {
            xassert($revs[$i]->reviewToken);
            for ($j = $i + 1; $j < 4; ++$j) {
                xassert($revs[$i]->reviewToken != $revs[$j]->reviewToken);
            }
        }
    }

    function test_rights_recursion() {
        $this->conf->save_setting("au_seedec", 1, "#accept OR #reject");
        $this->conf->save_setting("au_seerev", 3, "#accept OR #reject");
        $this->conf->refresh_settings();
        Contact::update_rights();

        $p1 = $this->u_chair->checked_paper_by_id(1);
        xassert_neqq($p1->outcome, 0);
        xassert($this->u_chair->allow_view_authors($p1));

        $this->conf->save_setting("au_seedec", null);
        $this->conf->save_setting("au_seerev", null);
        $this->conf->refresh_settings();
    }

    function test_review_identity_implies_assignment() {
        // Invariant: seeing a review's reviewer identity entails being allowed to
        // know the review exists, so `can_view_review_identity` must imply
        // `can_view_review_assignment` — both for a specific review and for the
        // null "can view all identities" form. The historical gap was an author of
        // a NON-BLIND review whose content wasn't released to authors (`au_seerev`
        // off): they saw the reviewer's identity without clearing the existence
        // gate. The BLIND_NEVER + au_seerev=off configuration below exercises that
        // case against every paper an author-viewer owns.
        $conf = $this->conf;
        $old_revblind = $conf->setting("rev_blind");
        $old_auseerev = $conf->setting("au_seerev");

        $viewers = [$this->u_chair, $this->u_estrin, $this->u_mgbaker, $this->u_marina,
                    $this->u_van, $this->u_shenker, $this->u_mogul];
        $configs = [[Conf::BLIND_ALWAYS, null], [Conf::BLIND_NEVER, null],
                    [Conf::BLIND_NEVER, 1], [Conf::BLIND_OPTIONAL, 1]];
        $identity_seen = 0;
        foreach ($configs as list($rb, $au)) {
            $conf->save_refresh_setting("rev_blind", $rb);
            $conf->save_refresh_setting("au_seerev", $au);
            foreach ($conf->paper_set(["allConflictType" => true]) as $prow) {
                foreach ($viewers as $v0) {
                    $v = $conf->checked_user_by_email($v0->email);
                    if ($v->can_view_review_identity($prow, null)) {
                        ++$identity_seen;
                        xassert($v->can_view_review_assignment($prow, null));
                    }
                    foreach ($prow->all_reviews() as $rrow) {
                        if ($v->can_view_review_identity($prow, $rrow)) {
                            ++$identity_seen;
                            xassert($v->can_view_review_assignment($prow, $rrow));
                        }
                    }
                }
            }
        }
        // Non-vacuous: the assertion body actually fired for real visible identities.
        xassert_gt($identity_seen, 0);

        $conf->save_refresh_setting("rev_blind", $old_revblind);
        $conf->save_refresh_setting("au_seerev", $old_auseerev);
    }

    /** @param Contact $who
     * @param int|string $pid
     * @param string $action
     * @param string $user
     * @return string */
    private function assign_feedback($who, $pid, $action, $user) {
        $aset = new AssignmentSet($who);
        $aset->parse("paper,action,user\n{$pid},{$action},{$user}\n");
        // feedback may echo the looked-up user; normalize that away
        return str_replace($user, "<user>", $aset->full_feedback_text());
    }

    // User lookup errors in bulk assignment must not reveal whether an email
    // address has an account. For a viewer who cannot administer the paper, an
    // unknown address, a non-PC account, and a placeholder author account all
    // produce the same feedback; only visible PC membership may show through.
    function test_assignment_user_lookup_oracle() {
        $conf = $this->conf;
        $unknown = "nobody-at-all@_.com";
        $placeholder = "puneet@catarina.usc.edu"; // author of #1, never signed in
        $nonpc = $this->u_van->email;             // registered, not PC
        $pc = $this->u_estrin->email;
        xassert_eqq($conf->fetch_ivalue("select count(*) from ContactInfo where email=?", $unknown), 0);
        $u_placeholder = $conf->checked_user_by_email($placeholder);
        xassert($u_placeholder->is_placeholder());
        xassert(!$u_placeholder->isPC);
        xassert(!$this->u_van->isPC);
        xassert($this->u_estrin->isPC);

        // an unlisted PC member is visible only to viewers with full PC
        // visibility
        $unlisted = "unlisted-oracle@_.com";
        $us = new UserStatus($conf->root_user());
        $u_unlisted = $us->save_user((object) ["email" => $unlisted, "roles" => ["unlistedpc"]]);
        xassert(!!$u_unlisted, $us->full_feedback_text());
        $conf->invalidate_caches("users", "pc");
        Contact::update_rights();

        $viewer = $this->u_kohler; // registered, not PC, not an author of #1
        $prow1 = $conf->checked_paper_by_id(1);
        xassert(!$viewer->isPC);
        xassert(!$prow1->has_author($viewer));
        xassert(!$viewer->can_manage($prow1));
        xassert($viewer->can_view_pc());
        xassert(!isset($conf->viewable_pc_members($viewer)[$u_unlisted->contactId]));

        foreach (["lead", "conflict", "pref", "follow"] as $action) {
            $expected = $this->assign_feedback($viewer, 1, $action, $unknown);
            xassert_neqq($expected, "");
            foreach ([$placeholder, $nonpc, $unlisted] as $email) {
                xassert_eqq($this->assign_feedback($viewer, 1, $action, $email), $expected);
            }
            // name lookups are in the same boat
            $expected = $this->assign_feedback($viewer, 1, $action, "Nobody");
            xassert_eqq($this->assign_feedback($viewer, 1, $action, "Sharma"), $expected);
        }

        // a PC member who can see the papers but cannot administer them, and
        // a paper range rather than a single paper (messages are downgraded
        // and then re-marked for non-exact paper specifications)
        $pcviewer = $conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert($pcviewer->isPC && !$pcviewer->privChair);
        foreach ([1, 2] as $pid) {
            $prow = $conf->checked_paper_by_id($pid);
            xassert($pcviewer->can_view_paper($prow) && !$pcviewer->can_manage($prow));
        }
        foreach (["lead", "conflict", "pref", "follow"] as $action) {
            $expected = $this->assign_feedback($pcviewer, "1-2", $action, $unknown);
            xassert_neqq($expected, "");
            foreach ([$placeholder, $nonpc, $unlisted] as $email) {
                xassert_eqq($this->assign_feedback($pcviewer, "1-2", $action, $email), $expected);
            }
            $expected = $this->assign_feedback($pcviewer, "1-2", $action, "Nobody");
            xassert_eqq($this->assign_feedback($pcviewer, "1-2", $action, "Sharma"), $expected);
        }

        // nor does a nonexistent paper change the answer
        $expected = $this->assign_feedback($viewer, 9999, "lead", $unknown);
        xassert_neqq($expected, "");
        foreach ([$placeholder, $nonpc, $unlisted] as $email) {
            xassert_eqq($this->assign_feedback($viewer, 9999, "lead", $email), $expected);
        }

        // with a secret PC, even PC membership is hidden
        $conf->set_opt("secretPC", true);
        Contact::update_rights();
        $viewer = $conf->checked_user_by_email($viewer->email);
        xassert(!$viewer->can_view_pc());
        foreach (["lead", "pref"] as $action) {
            $expected = $this->assign_feedback($viewer, 1, $action, $unknown);
            xassert_neqq($expected, "");
            foreach ([$placeholder, $nonpc, $unlisted, $pc] as $email) {
                xassert_eqq($this->assign_feedback($viewer, 1, $action, $email), $expected);
            }
            $expected = $this->assign_feedback($viewer, 1, $action, "Nobody");
            xassert_eqq($this->assign_feedback($viewer, 1, $action, "Estrin"), $expected);
        }

        // a non-PC author can still follow their own paper by email
        $u_van = $conf->checked_user_by_email($this->u_van->email);
        xassert($prow1->has_author($u_van));
        xassert_assign($u_van, "paper,action,user\n1,follow,{$u_van->email}\n");
        xassert_assign($u_van, "paper,action,user\n1,clearfollow,{$u_van->email}\n");

        $conf->set_opt("secretPC", null);
        Contact::update_rights();
        $u_van = $conf->checked_user_by_email($this->u_van->email);
        xassert_assign($u_van, "paper,action,user\n1,follow,{$u_van->email}\n");
        xassert_assign($u_van, "paper,action,user\n1,clearfollow,{$u_van->email}\n");

        // administrators still get useful feedback
        $t = $this->assign_feedback($this->u_chair, 1, "lead", $unknown);
        xassert_str_contains($t, "not found");
        xassert_assign($this->u_chair, "paper,action,user\n1,lead,{$unlisted}\n");
        // ...but a conflicted PC member cannot replace an existing lead
        xassert_str_contains($this->assign_feedback($this->u_chair, 1, "lead", $pc), "conflicted");
        xassert_assign_fail($this->u_chair, "paper,action,user\n1,lead,{$pc}\n");
        xassert_assign($this->u_chair, "paper,action,user\n1,clearlead,any\n");
        // ...and a missing user is reported as missing, not as a non-PC user
        foreach ([1, "1-2"] as $pid) {
            $t = $this->assign_feedback($this->u_chair, $pid, "pref", $unknown);
            xassert_str_contains($t, "not found");
            xassert_not_str_contains($t, "Only PC members");
            $t = $this->assign_feedback($this->u_chair, $pid, "pref", $nonpc);
            xassert_str_contains($t, "Only PC members");
            xassert_not_str_contains($t, "not found");
        }

        $conf->qe("delete from ContactInfo where email=?", $unlisted);
        $conf->invalidate_caches("users", "pc");
        Contact::update_rights();
    }

    function test_lead_replacement_checks_conflicts() {
        // Replacing an existing lead with a conflicted PC member is rejected,
        // just as a fresh assignment would be. Reassigning the same lead,
        // clearing the lead, and an explicit override still work.
        $conf = $this->conf;
        $p1 = $conf->checked_paper_by_id(1);
        $estrin = $this->u_estrin;
        xassert($estrin->isPC && $p1->has_author($estrin));
        $lixia = $conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert($lixia->isPC && !$p1->has_conflict($lixia));
        $lead = function () use ($conf) {
            return $conf->fetch_ivalue("select leadContactId from Paper where paperId=1");
        };

        xassert_assign($this->u_chair, "paper,action,user\n1,clearlead,any\n");
        xassert_assign($this->u_chair, "paper,action,user\n1,lead,{$lixia->email}\n");
        xassert_eqq($lead(), $lixia->contactId);

        xassert_assign_fail($this->u_chair, "paper,action,user\n1,lead,{$estrin->email}\n");
        xassert_eqq($lead(), $lixia->contactId);
        xassert_str_contains($this->assign_feedback($this->u_chair, 1, "lead", $estrin->email), "conflicted");
        xassert_eqq($lead(), $lixia->contactId);

        xassert_assign($this->u_chair, "paper,action,user\n1,lead,{$lixia->email}\n");
        xassert_eqq($lead(), $lixia->contactId);
        xassert_assign($this->u_chair, "paper,action,user,override\n1,lead,{$estrin->email},yes\n");
        xassert_eqq($lead(), $estrin->contactId);
        xassert_assign($this->u_chair, "paper,action,user\n1,clearlead,any\n");
        xassert_eqq($lead(), 0);
    }

    // `shepherd` maps to UU_PC_REVIEWERS when `extrev_shepherd` is set, so
    // `resolve_users` unions the viewable PC with the paper's reviewers and
    // resolves a `uid` column against that set through ContactSearch. The union
    // must preserve contactId keys: `array_merge` renumbers them, which both
    // drops valid reviewers and admits any uid smaller than the set's size,
    // since the set is only an existence gate and the raw uid is what gets
    // assigned. Only a numeric uid covers this path; a bare email, the form the
    // UI sends, short-circuits on the exact-email match in `pre_resolve_users`
    // and never reaches ContactSearch.
    function test_assign_uid_pc_reviewers_universe() {
        $conf = $this->conf;
        $chair = $this->u_chair;
        $old_extrev = $conf->setting("extrev_shepherd");
        $conf->save_refresh_setting("extrev_shepherd", 1);

        $email = "extshep@example.edu";
        $conf->qe("delete from ContactInfo where email=?", $email);
        $conf->invalidate_caches("users", "pc");
        xassert_assign($chair, "paper,action,email,name\n1,review,{$email},Ext Shepherd\n");
        $conf->invalidate_caches("users", "pc");

        $ext = $conf->checked_user_by_email($email);
        $marina = $this->u_marina;   // PC, not a reviewer of #1
        $kohler = $this->u_kohler;   // neither PC nor a reviewer of #1
        $p1 = $conf->checked_paper_by_id(1);
        xassert(!$ext->isPC);
        xassert_eqq($p1->review_type($ext), REVIEW_EXTERNAL);
        xassert($marina->isPC);
        xassert_eqq($p1->review_type($marina), 0);
        xassert(!$kohler->isPC);
        xassert_eqq($p1->review_type($kohler), 0);

        $shepherd = function () use ($conf) {
            return $conf->fetch_ivalue("select shepherdContactId from Paper where paperId=1");
        };

        // the PC side of the union resolves by uid
        xassert_assign($chair, "paper,action,uid\n1,shepherd,{$marina->contactId}\n");
        xassert_eqq($shepherd(), $marina->contactId);

        // so does the reviewer side
        xassert_assign($chair, "paper,action,uid\n1,shepherd,{$ext->contactId}\n");
        xassert_eqq($shepherd(), $ext->contactId);

        // a uid outside the union is refused, even though it is smaller than
        // the set's size
        xassert_assign_fail($chair, "paper,action,uid\n1,shepherd,{$kohler->contactId}\n");
        xassert_eqq($shepherd(), $ext->contactId);

        // without `extrev_shepherd` the universe narrows to UU_PC, so the
        // external reviewer stops being nameable and the PC member does not
        xassert_assign($chair, "paper,action,user\n1,clearshepherd,any\n");
        $conf->save_refresh_setting("extrev_shepherd", null);
        xassert_assign_fail($chair, "paper,action,uid\n1,shepherd,{$ext->contactId}\n");
        xassert_eqq($shepherd(), 0);
        xassert_assign($chair, "paper,action,uid\n1,shepherd,{$marina->contactId}\n");
        xassert_eqq($shepherd(), $marina->contactId);

        xassert_assign($chair, "paper,action,user\n1,clearshepherd,any\n");
        $conf->qe("delete from PaperReview where contactId=?", $ext->contactId);
        $conf->qe("delete from ContactInfo where contactId=?", $ext->contactId);
        $conf->save_refresh_setting("extrev_shepherd", $old_extrev);
        $conf->invalidate_caches("users", "pc");
    }

    function test_reviewers_only_uid_outside_reviewers_is_noop() {
        // A reviewers-only row whose uid names no reviewer of the paper has
        // nothing to do. It succeeds silently whether or not the uid is an
        // account, so it reveals nothing about which accounts exist.
        $conf = $this->conf;
        $chair = $this->u_chair;
        $marina = $this->u_marina;   // PC
        $kohler = $this->u_kohler;   // not PC
        $p1 = $conf->checked_paper_by_id(1);
        xassert_eqq($p1->review_type($marina), 0);
        xassert_eqq($p1->review_type($kohler), 0);
        xassert(!$p1->has_conflict($marina));
        foreach ([$marina->contactId, $kohler->contactId, 999999] as $uid) {
            foreach (["clearreview", "unsubmitreview"] as $action) {
                $aset = (new AssignmentSet($chair))->set_override_conflicts(true);
                $aset->parse("paper,action,uid\n1,{$action},{$uid}\n");
                xassert(!$aset->has_error());
                xassert_eqq($aset->message_list(), []);
                xassert_eqq(count($aset->assignments()), 0);
            }
        }

        // the assignment select sends clearreview + conflict by uid
        $select = function ($conflict) use ($chair, $marina, $p1) {
            $j = call_api("=assign", $chair, TestQreq::post(["p" => 1, "format" => "none", "assignments" => json_encode([
                ["pid" => 1, "uid" => $marina->contactId, "action" => "clearreview"],
                ["pid" => 1, "uid" => $marina->contactId, "action" => "conflict", "conflict" => $conflict]
            ])]), $p1);
            xassert_eqq($j->ok, true);
        };
        $select("conflict");
        xassert($conf->checked_paper_by_id(1)->has_conflict($marina));
        $select(false);
        xassert(!$conf->checked_paper_by_id(1)->has_conflict($marina));
    }

    function test_uid_must_be_numeric() {
        // the uid column takes user IDs, not search keywords like `me`
        foreach (["me", "chair", "pc", "12x", "1.5", "-3"] as $uid) {
            foreach (["shepherd", "clearreview", "contact"] as $action) {
                $aset = (new AssignmentSet($this->u_chair))->set_override_conflicts(true);
                $aset->parse("paper,action,uid\n1,{$action},{$uid}\n");
                xassert($aset->has_error(), "{$action} {$uid}");
                xassert_str_contains($aset->full_feedback_text(), "Invalid user ID");
                xassert_eqq(count($aset->assignments()), 0);
            }
        }
    }

    function test_uid_any_user_resolution_depends_on_viewer() {
        // A uid in a row with no candidate set, such as a contact, resolves
        // any account for a chair, who can list all users anyway. Other
        // administrators resolve only viewable PC members, and every other
        // uid gets the same message whether or not it is an account.
        $conf = $this->conf;
        $chair = $this->u_chair;
        $marina = $this->u_marina;   // PC, not chair
        $kohler = $this->u_kohler;   // not PC
        $estrin = $this->u_estrin;   // PC
        $none = $conf->fetch_ivalue("select max(contactId) from ContactInfo") + 1000;
        xassert_eqq($conf->checked_paper_by_id(1)->managerContactId, 0);
        xassert_assign($chair, "paper,action,email\n1,manager,{$marina->email}\n");
        $marina = $conf->checked_user_by_email($marina->email);
        xassert(!$marina->privChair);
        xassert($marina->can_manage($marina->checked_paper_by_id(1)));

        $parse = function (Contact $user, $uid) {
            $aset = (new AssignmentSet($user))->set_override_conflicts(true);
            $aset->parse("paper,action,uid\n1,contact,{$uid}\n");
            $msgs = [];
            foreach ($aset->message_list() as $mi) {
                $msgs[] = preg_replace('/#\d+/', "#N", $mi->message);
            }
            return [$aset->has_error(), count($aset->assignments()), $msgs];
        };

        // a chair can name any account
        xassert_eqq($parse($chair, $kohler->contactId), [false, 1, []]);
        xassert_eqq($parse($chair, $estrin->contactId), [false, 1, []]);
        xassert_eqq($parse($chair, $none)[0], true);

        // a non-chair manager can name PC members; other accounts look
        // exactly like nonexistent ones
        xassert_eqq($parse($marina, $estrin->contactId), [false, 1, []]);
        $nonpc = $parse($marina, $kohler->contactId);
        xassert_eqq($nonpc[0], true);
        xassert_eqq($nonpc, $parse($marina, $none));

        xassert_assign($chair, "paper,action\n1,clearmanager\n");
        xassert_eqq($conf->checked_paper_by_id(1)->managerContactId, 0);
    }

    function test_conflicted_chair_on_managed_paper() {
        // A chair conflicted with a paper that another user manages sees it
        // as a chair, whatever `pc_confpdf` says, and searches agree
        $conf = $this->conf;
        $old_confpdf = $conf->setting("pc_confpdf");
        xassert($this->u_shenker->privChair);
        xassert_assign($this->u_chair, "paper,action,user\n1,manager,{$this->u_marina->email}\n1,conflict,{$this->u_shenker->email}\n");
        foreach ([1, 2] as $confpdf) {
            $conf->save_refresh_setting("pc_confpdf", $confpdf);
            Contact::update_rights();
            $chair = $conf->checked_user_by_email($this->u_shenker->email);
            $p1 = $conf->checked_paper_by_id(1, $chair);
            xassert($p1->has_conflict($chair));
            xassert(!$chair->allow_admin($p1));
            xassert($chair->can_view_paper($p1));
            xassert($chair->can_view_pdf($p1));
            xassert($chair->can_view_all(true));
            xassert_in_eqq(1, (new PaperSearch($chair, "has:submission"))->paper_ids());
            xassert_not_in_eqq(1, (new PaperSearch($chair, "submission:none"))->paper_ids());
            xassert_not_in_eqq(1, (new PaperSearch($chair, "NOT has:submission"))->paper_ids());
        }
        $conf->save_refresh_setting("pc_confpdf", $old_confpdf);

        // ...but tracks that exclude the chair by tag still apply
        $old_tracks = $conf->setting_data("tracks");
        $chair = $conf->checked_user_by_email($this->u_shenker->email);
        $old_tags = $chair->contactTags;
        $chair->set_prop("contactTags", " red#0");
        $chair->save_prop();
        $conf->invalidate_caches("users", "pc");
        foreach ([["viewpdf", true, false], ["view", false, false]] as $t) {
            list($perm, $view, $pdf) = $t;
            $conf->save_refresh_setting("tracks", 1, json_encode(["_" => [$perm => "-red"]]));
            Contact::update_rights();
            $chair = $conf->checked_user_by_email($this->u_shenker->email);
            xassert($chair->has_tag("red"));
            $p1 = $conf->checked_paper_by_id(1);
            xassert(!$chair->allow_admin($p1));
            xassert_eqq($chair->can_view_paper($p1), $view, $perm);
            xassert_eqq($chair->can_view_pdf($p1), $pdf, $perm);
        }

        // ...while tracks that include by tag do not restrict chairs
        $chair->set_prop("contactTags", null);
        $chair->save_prop();
        $conf->invalidate_caches("users", "pc");
        foreach (["view", "viewpdf"] as $perm) {
            $conf->save_refresh_setting("tracks", 1, json_encode(["_" => [$perm => "+red"]]));
            Contact::update_rights();
            $chair = $conf->checked_user_by_email($this->u_shenker->email);
            xassert(!$chair->has_tag("red"));
            $p1 = $conf->checked_paper_by_id(1);
            xassert(!$chair->allow_admin($p1));
            xassert_eqq($chair->can_view_paper($p1), true, $perm);
            xassert_eqq($chair->can_view_pdf($p1), true, $perm);
            xassert($chair->can_view_all(true));
            xassert_in_eqq(1, (new PaperSearch($chair, "has:submission"))->paper_ids());
        }
        $conf->save_refresh_setting("tracks", $old_tracks === null ? null : 1, $old_tracks);
        $chair->set_prop("contactTags", $old_tags);
        $chair->save_prop();
        $conf->invalidate_caches("users", "pc");

        xassert_assign($this->u_chair, "paper,action,user\n1,clearmanager\n1,noconflict,{$this->u_shenker->email}\n");
        Contact::update_rights();
    }

    function test_ambiguous_reviewer_name_requires_visible_identity() {
        // When two reviewers of a paper share a name, reviewer lists
        // append “ <email>” to tell them apart. That disambiguation must
        // only consider reviewers whose identities the viewer can see:
        // otherwise a PC reviewer who cannot see co-reviewer names can
        // request an external review from a throwaway account named
        // after a PC member and learn, from the presence of the email
        // suffix on their own requestee, whether that PC member reviews
        // the paper.
        $conf = $this->conf;
        $old_revopen = $conf->setting("rev_open");
        $old_viewrevid = $conf->setting("viewrevid");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("viewrevid", Conf::VIEWREV_NEVER);
        Contact::update_rights();

        $paper1 = $this->u_chair->checked_paper_by_id(1);
        $mrow = $paper1->review_by_user($this->u_mgbaker);
        xassert($mrow && $mrow->reviewType >= REVIEW_PC);
        $victim = null;
        foreach ($paper1->all_reviews() as $rrow) {
            if ($rrow->reviewType >= REVIEW_PC
                && $rrow->contactId !== $this->u_mgbaker->contactId) {
                $victim = $conf->user_by_id($rrow->contactId);
                break;
            }
        }
        xassert(!!$victim);
        xassert($victim->firstName !== "" && $victim->lastName !== "");
        $vrow = $paper1->review_by_user($victim);

        // mgbaker cannot see the victim's identity...
        $mgbaker = $conf->checked_user_by_email($this->u_mgbaker->email);
        xassert(!$mgbaker->can_view_review_identity($mgbaker->checked_paper_by_id(1), $vrow));

        // ...and requests a review from a lookalike account
        $probe = Contact::make_keyed($conf, [
            "email" => "probe-lookalike@_.com",
            "firstName" => $victim->firstName,
            "lastName" => $victim->lastName
        ])->store();
        $rid = $this->u_mgbaker->assign_review(1, $probe, REVIEW_EXTERNAL);
        xassert($rid > 0);
        MailChecker::clear();
        $paper1 = $conf->checked_paper_by_id(1);
        $prrow = $paper1->review_by_id($rid);
        xassert($prrow && $prrow->requestedBy === $this->u_mgbaker->contactId);

        $args = ["q" => "1", "t" => "s", "reviewer" => $this->u_mgbaker->email,
                 "f" => "show:revdelegation", "format" => "html", "report" => "pl"];
        $cell = function ($j) {
            xassert($j->ok);
            xassert_eqq(count($j->papers), 1);
            return $j->papers[0]["revdelegation"] ?? "";
        };
        $probe_name = htmlspecialchars(Text::nameo($probe, NAME_P));
        $probe_email = htmlspecialchars($probe->email);

        // the requester sees the requestee, but no disambiguating email
        $mgbaker = $conf->checked_user_by_email($this->u_mgbaker->email);
        $t = $cell(call_api("search", $mgbaker, $args));
        xassert_str_contains($t, $probe_name);
        xassert_not_str_contains($t, $probe_email);
        $rrow = $mgbaker->checked_paper_by_id(1)->review_by_id($rid);
        xassert_not_str_contains($mgbaker->reviewer_html_for($rrow), $probe_email);

        // the chair sees both identities, so the email is useful
        $t = $cell(call_api("search", $this->u_chair, $args));
        xassert_str_contains($t, $probe_name);
        xassert_str_contains($t, $probe_email);

        // so does mgbaker once reviewer names are open to the PC
        $conf->save_refresh_setting("viewrevid", Conf::VIEWREV_ALWAYS);
        Contact::update_rights();
        $mgbaker = $conf->checked_user_by_email($this->u_mgbaker->email);
        xassert($mgbaker->can_view_review_identity($mgbaker->checked_paper_by_id(1), $vrow));
        $t = $cell(call_api("search", $mgbaker, $args));
        xassert_str_contains($t, $probe_name);
        xassert_str_contains($t, $probe_email);

        $rrow = $this->u_chair->checked_paper_by_id(1)->review_by_id($rid);
        xassert($rrow->delete($this->u_chair));
        xassert(!$conf->checked_paper_by_id(1)->review_by_user($probe));
        $conf->qe("delete from ContactInfo where email=?", $probe->email);
        if (($cdb = $conf->contactdb())) {
            Dbl::qe($cdb, "delete from ContactInfo where email=?", $probe->email);
        }
        $conf->invalidate_user($probe);
        MailChecker::clear();
        $conf->save_refresh_setting("rev_open", $old_revopen);
        $conf->save_refresh_setting("viewrevid", $old_viewrevid);
        Contact::update_rights();
    }

    function test_deadline_failure_names_failing_deadline() {
        $conf = $this->conf;
        $names = ["rev_open", "pcrev_hard", "extrev_hard", "pcrev_hard_1", "extrev_hard_1", "final_open", "final_done"];
        $old = [];
        foreach ($names as $n) {
            $old[$n] = $conf->setting($n);
        }
        $conf->save_setting("rev_open", 1);
        $conf->save_setting("pcrev_hard", Conf::$now - 100);
        $conf->save_setting("extrev_hard", Conf::$now + 100);
        $conf->save_setting("pcrev_hard_1", Conf::$now + 100);
        $conf->save_setting("extrev_hard_1", Conf::$now - 100);
        $conf->save_setting("final_open", Conf::$now - 200);
        $conf->save_refresh_setting("final_done", Conf::$now - 100);

        $text = function ($a) use ($conf) {
            return (new FailureReason($conf, $a + ["paperId" => 1]))->unparse_text();
        };
        xassert_str_contains($text(["deadline" => "pcrev_hard", "reviewRound" => 0]), "deadline for this review has passed");
        xassert_not_str_contains($text(["deadline" => "extrev_hard", "reviewRound" => 0]), "has passed");
        xassert_not_str_contains($text(["deadline" => "pcrev_hard", "reviewRound" => 1]), "has passed");
        xassert_str_contains($text(["deadline" => "extrev_hard", "reviewRound" => 1]), "deadline for this external review has passed");
        xassert_str_contains($text(["deadline" => "extrev_chairreq", "reviewRound" => 1]), "deadline for requesting reviews has passed");
        xassert_str_contains($text(["deadline" => "final_done"]), "deadline to update final versions has passed");

        // the round comes from the failing review
        $conf->save_setting("pcrev_hard", Conf::$now + 100);
        $conf->save_refresh_setting("pcrev_hard_1", Conf::$now - 100);
        $paper = $conf->checked_paper_by_id(1);
        $rrow = null;
        foreach ($paper->reviews_as_list() as $r) {
            if ($r->reviewType >= REVIEW_PC) {
                $rrow = $r;
                break;
            }
        }
        $conf->qe("update PaperReview set reviewRound=1 where paperId=1 and reviewId=?", $rrow->reviewId);
        $paper = $conf->checked_paper_by_id(1);
        $reviewer = $conf->user_by_id($rrow->contactId);
        $fr = $reviewer->perm_edit_review($paper, $paper->review_by_id($rrow->reviewId));
        xassert_str_contains($fr ? $fr->unparse_text() : "", "deadline for this review has passed");
        $conf->qe("update PaperReview set reviewRound=? where paperId=1 and reviewId=?", $rrow->reviewRound, $rrow->reviewId);

        foreach ($names as $n) {
            $conf->save_setting($n, $old[$n]);
        }
        $conf->refresh_settings();
    }

    function test_reviewer_email_title_escaped() {
        // external logins can create emails that `validate_email` rejects
        $email = '"><svg/onload=alert(1)>"@evil.edu';
        $u = Contact::make_keyed($this->conf, ["email" => $email]);
        $h = $this->u_chair->reviewer_extended_html_for($u);
        xassert_not_str_contains($h, "<svg/onload");
        xassert_str_contains($h, "title=\"" . htmlspecialchars($email) . "\"");

        // review form header
        $prow = $this->conf->checked_paper_by_id(1);
        $rrow = ($prow->reviews_as_list())[0];
        $rrow->set_reviewer(Contact::make_keyed($this->conf, ["contactId" => $rrow->contactId, "email" => $email]));
        Qrequest::set_main_request(TestQreq::user_get($this->u_chair, ["p" => "1"])->set_page("review"));
        ob_start();
        try {
            $this->conf->review_form()->print_form($prow, $rrow, $this->u_chair, new ReviewValues($this->u_chair));
        } finally {
            $h = ob_get_clean();
        }
        xassert_not_str_contains($h, "<svg/onload");
        xassert_str_contains($h, "<span title=\"" . htmlspecialchars($email) . "\">");
    }

    function test_reset_deadlines() {
        $this->conf->save_setting("sub_reg", Conf::$now + 10);
        $this->conf->save_setting("sub_sub", Conf::$now + 10);
    }

    function test_invariants_last() {
        ConfInvariants::test_all($this->conf);
    }
}
