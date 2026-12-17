<?php
// t_comments.php -- HotCRP tests
// Copyright (c) 2006-2022 Eddie Kohler; see LICENSE.

class Comments_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_floyd;
    /** @var Contact
     * @readonly */
    public $u_mgbaker;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_floyd = $conf->checked_user_by_email("floyd@ee.lbl.gov");
        $this->u_mgbaker = $conf->checked_user_by_email("mgbaker@cs.stanford.edu");
    }

    /** Ensure mgbaker has a submitted review on paper 1. The mention tests
     * below rely on this: under VIEWREV_UNLESSINCOMPLETE a reviewer must
     * finish their own review before they can view others' comments, so an
     * unsubmitted mgbaker is neither notified nor anonymized as a reviewer.
     * In the normal test06/test08 ordering Reviews_Tester establishes this;
     * doing it here lets Comments_Tester also pass when run on its own.
     * Idempotent: a no-op once the review is submitted. */
    private function ensure_paper1_review(PaperInfo $paper1) {
        $rrow = $paper1->review_by_user($this->u_mgbaker);
        if ($rrow && $rrow->reviewStatus >= ReviewInfo::RS_COMPLETED) {
            return;
        }
        $tf = new ReviewValues($this->u_mgbaker);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "No summary", "comaut" => "No comments"]));
        xassert($tf->check_and_save($paper1));
    }

    function test_responses() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => "Hello"], $paper1);
        xassert(!$j->ok);
        if (!$j->ok) {
            xassert_match($j->message_list[0]->message, '/closed|not open/');
        }

        $sv = SettingValues::make_request($this->u_chair, [
            "review_open" => "1",
            "has_response" => "1",
            "response_active" => "1",
            "response/1/id" => "1",
            "response/1/name" => "",
            "response/1/open" => "@" . (Conf::$now - 1),
            "response/1/done" => "@" . (Conf::$now + 10000)
        ]);
        xassert($sv->execute());

        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => "Hello"], $paper1);
        xassert($j->ok);
        xassert(is_object($j->comment));
        xassert($j->comment->text === "Hello");
        $cid = $j->comment->cid;

        // check response comment tags
        $cmt = ($paper1->fetch_comments("commentId={$cid}"))[0];
        assert(!!$cmt);
        xassert($cmt->has_tag("response"));
        xassert($cmt->has_tag("unnamedresponse"));

        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1",
            "response_active" => "1",
            "response/1/id" => "1",
            "response/1/name" => "R1",
        ]);
        xassert($sv->execute());

        $cmt = ($paper1->fetch_comments("commentId={$cid}"))[0];
        assert(!!$cmt);
        xassert($cmt->has_tag("response"));
        xassert(!$cmt->has_tag("unnamedresponse"));
        xassert($cmt->has_tag("r1RESPONSE"));

        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1",
            "response_active" => "1",
            "response/1/id" => "1",
            "response/1/name" => "",
        ]);
        xassert($sv->execute());

        // return to response
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => "new", "text" => "Hi"], $paper1);
        xassert(!$j->ok);
        xassert_match($j->message_list[0]->message, '/concurrent/');
        xassert_eqq($j->conflict, true);
        xassert_eqq($j->valid, false);
        xassert(is_object($j->comment));
        xassert_eqq($j->comment->text, "Hello");

        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => "Hi"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Hi");
        xassert_eqq($j->comment->cid, $cid);

        $j = call_api("=comment", $this->u_floyd, ["c" => "response", "text" => "Ho ho ho"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Ho ho ho");
        xassert_eqq($j->comment->cid, $cid);

        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "text" => "Hee hee"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Hee hee");
        xassert_eqq($j->comment->cid, $cid);

        $j = call_api("comment", $this->u_floyd, ["response" => "1"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Hee hee");
        xassert_eqq($j->comment->cid, $cid);

        $j = call_api("comment", $this->u_floyd, ["c" => (string) $cid], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Hee hee");
        xassert_eqq($j->comment->cid, $cid);

        $j = call_api("=comment", $this->u_floyd, ["c" => "new", "text" => "Nope"], $paper1);
        xassert(!$j->ok);
        xassert_match($j->message_list[0]->message, '/aren’t allowed to comment/');

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Yep"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Yep");
        xassert_neqq($j->comment->cid, $cid);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => ""], $paper1);
        xassert(!$j->ok);
        xassert_match($j->message_list[0]->message, '/empty|required/');
    }

    function test_response_combination() {
        // ensure a PC member has a submitted review
        $paper = $this->conf->checked_paper_by_id(4);
        $reviewer = $this->conf->user_by_email("estrin@usc.edu");
        $tf = new ReviewValues($reviewer);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "No summary", "comaut" => "No comments"]));
        xassert($tf->check_and_save($paper));

        // PC author submit a draft response
        MailChecker::clear();
        $pc_author = $this->conf->user_by_email("varghese@ccrc.wustl.edu");
        xassert($paper->has_author($pc_author));
        $j = call_api("=comment", $pc_author, ["response" => "1", "text" => "Draft", "draft" => 1], $paper);
        xassert($j->ok);

        // non-PC author submits a non-draft response;
        // the original PC author should get a *separate* notification
        $author = $this->conf->user_by_email("plattner@tik.ee.ethz.ch");
        xassert($paper->has_author($author));
        $j = call_api("=comment", $author, ["response" => "1", "text" => "Non-Draft"], $paper);
        xassert($j->ok);
        MailChecker::check_db("t_comments-response-combination");
    }

    function test_multiple_mentions() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);
        MailChecker::clear();
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "@Christian Huitema @Christian Huitema @Christian Huitema Hello"], $paper1);
        xassert($j->ok);
        MailChecker::check_db("t_comments-multiple-mentions");
    }

    function test_email_mentions() {
        xassert_eqq($this->conf->setting("viewrev"), null);
        $this->conf->save_refresh_setting("viewrev", 1);
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "@Christian Huitema @rguerin @christophe.diot @d.francis2 @veraxx"], $paper1);
        xassert($j->ok);
        MailChecker::check_db("t_comments-email-mentions");
        $this->conf->save_refresh_setting("viewrev", null);
    }

    function test_mention_censor() {
        // paper1 wants at least two submitted reviews: mgbaker (Reviewer A,
        // ordinal 1) then lixia (Reviewer B, ordinal 2)
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);
        $reviewer = $this->conf->user_by_email("lixia@cs.ucla.edu");
        $tf = new ReviewValues($reviewer);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "Flanges", "comaut" => "On the Wilbur Cross Parkway, December 15, 2024"]));
        xassert($tf->check_and_save($paper1));
        MailChecker::clear();

        $this->conf->save_setting("viewrev", Conf::VIEWREV_UNLESSINCOMPLETE);
        $this->conf->save_refresh_setting("tracks", 1, ["_" => ["viewrevid" => "+none"]]);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Hello @Reviewer A @Lixia Zhang @Reviewer B @Mary Baker @Christophe Diot"], $paper1);
        xassert($j->ok);
        $cid = $j->comment->cid;

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($cid);

        $lixia = $this->conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert($lixia->can_view_comment($paper1, $cmt));
        $cmtj = $cmt->unparse_json($lixia);
        xassert_eqq($cmtj->text, "Hello @Reviewer A @Lixia Zhang @Reviewer B @Reviewer A @Anonymous");
        $pos1a = strpos($cmtj->text, "@Lixia");
        $pos1b = strpos($cmtj->text, "@Reviewer B");
        xassert_eqq($cmtj->my_mentions,
            [[$lixia->contactId, $pos1a, $pos1a + strlen("@Lixia Zhang"), 9],
             [$lixia->contactId, $pos1b, $pos1b + strlen("@Reviewer B"), 8]]);

        $mgbaker = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        xassert($mgbaker->can_view_comment($paper1, $cmt));
        $cmtj = $cmt->unparse_json($mgbaker);
        xassert_eqq($cmtj->text, "Hello @Reviewer A @Reviewer B @Reviewer B @Mary Baker @Anonymous");
        $pos1a = strpos($cmtj->text, "@Reviewer A");
        $pos1b = strpos($cmtj->text, "@Mary");
        xassert_eqq($cmtj->my_mentions,
            [[$mgbaker->contactId, $pos1a, $pos1a + strlen("@Reviewer A"), 8],
             [$mgbaker->contactId, $pos1b, $pos1b + strlen("@Mary Baker"), 9]]);

        $diot = $this->conf->checked_user_by_email("christophe.diot@sophia.inria.fr");
        xassert($diot->can_view_comment($paper1, $cmt));
        $cmtj = $cmt->unparse_json($diot);
        xassert_eqq($cmtj->text, "Hello @Reviewer A @Reviewer B @Reviewer B @Reviewer A @Christophe Diot");
        $pos1a = strpos($cmtj->text, "@Chr");
        xassert_eqq($cmtj->my_mentions,
            [[$diot->contactId, $pos1a, $pos1a + strlen("@Christophe Diot"), 3]]);

        MailChecker::check_db("t_comments-mention-censor");

        $this->conf->save_setting("viewrev", null);
        $this->conf->save_refresh_setting("tracks", null);
    }

    function test_mention_censor_hides_authorship() {
        // A PC reviewer who cannot see paper 1’s authors mentions Estrin, a
        // PC member who is one of them. The censored form shown to another
        // reviewer must not reveal that relationship.
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->conf->save_setting("viewrev", Conf::VIEWREV_UNLESSINCOMPLETE);
        $this->conf->save_setting("cmt_revid", 1); // comments visible though identities hidden
        $this->conf->save_refresh_setting("tracks", 1, ["_" => ["viewrevid" => "+none"]]);
        $lixia = $this->conf->checked_user_by_email("lixia@cs.ucla.edu");
        $estrin = $this->conf->checked_user_by_email("estrin@usc.edu");
        xassert($estrin->isPC && $paper1->has_author($estrin));
        xassert(!$lixia->can_view_authors($paper1));

        $j = call_api("=comment", $lixia, ["c" => "new", "text" => "Hi @Deborah Estrin"], $paper1);
        xassert($j->ok);
        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($j->comment->cid);
        xassert_eqq($cmt->unparse_json($lixia)->text, "Hi @Deborah Estrin");

        $diot = $this->conf->checked_user_by_email("christophe.diot@sophia.inria.fr");
        xassert(!$diot->can_view_authors($paper1));
        xassert(!$diot->can_view_review_identity($paper1, null));
        xassert_eqq($cmt->unparse_json($diot)->text, "Hi @Anonymous");

        MailChecker::clear();
        $this->conf->save_setting("viewrev", null);
        $this->conf->save_setting("cmt_revid", null);
        $this->conf->save_refresh_setting("tracks", null);
    }

    /** A former shepherd's author-visible comment must not let the paper's
     * authors link the shepherd's revealed name to the blind review's ordinal.
     * The comment JSON may show the shepherd's name (shepherd identity is
     * author-visible) but must omit the review pseudonym ("Reviewer A") for a
     * viewer who can see who wrote the comment yet not the identity of that
     * person's review. */
    function test_shepherd_comment_hides_review_pseudonym() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);   // mgbaker: Reviewer A, blind

        // capture settings so they can be restored exactly (e.g. `rev_blind`
        // is read unconditionally by Conf::review_blindness)
        $old = [];
        foreach (["au_seerev", "rev_blind", "shepherd_hide", "au_seedec"] as $s) {
            $old[$s] = $this->conf->setting($s);
        }
        $this->conf->save_setting("au_seerev", Conf::AUSEEREV_YES);
        $this->conf->save_setting("rev_blind", Conf::BLIND_ALWAYS);
        $this->conf->save_refresh_setting("shepherd_hide", null); // 0: authors see shepherd
        $this->conf->save_refresh_setting("au_seedec", 1);        // authors see decisions (derived cache)

        // a decision lets the paper's authors view the shepherd (can_view_shepherd)
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,accept\n");

        // mgbaker becomes shepherd and writes an author-visible comment
        xassert_assign($this->u_chair, "paper,action,email\n1,shepherd,mgbaker@cs.stanford.edu\n");
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_mgbaker,
            ["c" => "new", "text" => "Hello authors, I will shepherd your paper.",
             "visibility" => "au", "topic" => "rev"], $paper1);
        xassert($j->ok);
        $cid = $j->comment->cid;

        // the shepherd is reassigned; mgbaker is now a *former* shepherd
        xassert_assign($this->u_chair, "paper,action,email\n1,shepherd,lixia@cs.ucla.edu\n");

        $paper1 = $this->conf->checked_paper_by_id(1);
        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($cid);
        xassert(!!$cmt);
        $rrow = $paper1->review_by_user($this->u_mgbaker);

        // preconditions: an author sees the comment and the shepherd's name,
        // but not the (blind) review's identity
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu");
        xassert($author->can_view_comment($paper1, $cmt));
        xassert($author->can_view_comment_identity($paper1, $cmt));
        xassert(!$author->can_view_review_identity($paper1, $rrow));

        // the leak: name is shown, but the review pseudonym must not be
        $cj = $cmt->unparse_json($author);
        xassert_eqq($cj->author ?? null, "Mary Baker");
        xassert(!isset($cj->author_pseudonym));

        // control: a viewer who may view the review identity (chair) still gets
        // both, so the fix does not over-suppress
        xassert($this->u_chair->can_view_review_identity($paper1, $rrow));
        $cjc = $cmt->unparse_json($this->u_chair);
        xassert_eqq($cjc->author_pseudonym ?? null, "Reviewer A");

        // cleanup: restore settings to their prior values
        xassert_assign($this->u_chair, "paper,action,email\n1,shepherd,none\n");
        $this->conf->save_setting("au_seerev", $old["au_seerev"]);
        $this->conf->save_setting("rev_blind", $old["rev_blind"]);
        $this->conf->save_refresh_setting("shepherd_hide", $old["shepherd_hide"]);
        $this->conf->save_refresh_setting("au_seedec", $old["au_seedec"]);
    }

    // A reviewer's pseudonymous comment must never be grouped with a named
    // comment by the same person (e.g. one written later as shepherd): the
    // grouped summary would link "Reviewer A" to the name
    function test_pseudonymous_comment_grouped_separately() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);   // mgbaker: Reviewer A, blind
        $old = [];
        foreach (["au_seerev", "rev_blind", "shepherd_hide", "au_seedec"] as $s) {
            $old[$s] = $this->conf->setting($s);
        }
        $this->conf->save_setting("au_seerev", Conf::AUSEEREV_YES);
        $this->conf->save_setting("rev_blind", Conf::BLIND_ALWAYS);
        $this->conf->save_refresh_setting("shepherd_hide", null);
        $this->conf->save_refresh_setting("au_seedec", 1);
        xassert_assign($this->u_chair, "paper,action,email\n1,shepherd,none\n");

        // as a plain reviewer, mgbaker's comment is pseudonymous to authors
        $j = call_api("=comment", $this->u_mgbaker,
            ["c" => "new", "text" => "A reviewer comment.", "visibility" => "au", "topic" => "rev"], $paper1);
        xassert($j->ok);
        $c1 = $j->comment->cid;

        // as shepherd, mgbaker's next comment is named to authors
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,accept\n");
        xassert_assign($this->u_chair, "paper,action,email\n1,shepherd,mgbaker@cs.stanford.edu\n");
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_mgbaker,
            ["c" => "new", "text" => "A shepherd comment.", "visibility" => "au", "topic" => "rev"], $paper1);
        xassert($j->ok);
        $c2 = $j->comment->cid;

        $paper1 = $this->conf->checked_paper_by_id(1);
        $author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu");
        $cm1 = $paper1->comment_by_id($c1);
        $cm2 = $paper1->comment_by_id($c2);
        xassert(!$author->can_view_comment_identity($paper1, $cm1));
        xassert_eqq($cm1->unparse_json($author)->author_pseudonym ?? null, "Reviewer A");
        xassert($author->can_view_comment_identity($paper1, $cm2));

        // every group is either all named or all pseudonymous to the author
        $crows = $paper1->viewable_comments($author);
        $named = $pseud = $gnamed = $gpseud = 0;
        foreach ($crows as $cr) {
            $author->can_view_comment_identity($paper1, $cr) ? ++$named : ++$pseud;
        }
        foreach (CommentInfo::group_by_identity($crows, $author, true) as $g) {
            $author->can_view_comment_identity($paper1, $g[0]) ? $gnamed += $g[1] : $gpseud += $g[1];
        }
        xassert_gt($named, 0);
        xassert_gt($pseud, 0);
        xassert_eqq([$gnamed, $gpseud], [$named, $pseud]);

        // cleanup
        call_api("=comment", $this->u_chair, ["c" => (string) $c1, "delete" => 1], $paper1);
        call_api("=comment", $this->u_chair, ["c" => (string) $c2, "delete" => 1], $paper1);
        xassert_assign($this->u_chair, "paper,action,email\n1,shepherd,none\n");
        $this->conf->save_setting("au_seerev", $old["au_seerev"]);
        $this->conf->save_setting("rev_blind", $old["rev_blind"]);
        $this->conf->save_refresh_setting("shepherd_hide", $old["shepherd_hide"]);
        $this->conf->save_refresh_setting("au_seedec", $old["au_seedec"]);
    }

    function test_attachments() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $qreq = new Qrequest("POST", ["c" => "new", "text" => "Hello", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "Fart", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);
        $newid = $j->comment->cid;

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($newid);
        xassert(!!$cmt);
        xassert_eqq($cmt->content(), "Hello");
        xassert($cmt->has_attachments());
        $dset = $cmt->attachments();
        xassert_eqq(count($dset), 1);
        xassert_eqq($dset->document_by_index(0)->content(), "Fart");

        // posting a new attachment doesn’t delete the old
        $qreq = new Qrequest("POST", ["c" => (string) $newid, "text" => "Hello.", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "Barfo", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($j->comment->cid);
        xassert(!!$cmt);
        xassert_eqq($cmt->content(), "Hello.");
        xassert($cmt->has_attachments());
        $dset = $cmt->attachments();
        xassert_eqq(count($dset), 2);
        $attachments = [];
        foreach ($dset as $doc) {
            $attachments[] = $doc->content();
        }
        xassert_eqq($attachments, ["Fart", "Barfo"]);

        // posting without referencing attachments doesn’t delete them
        $qreq = new Qrequest("POST", ["c" => (string) $newid, "text" => "Hello..."]);
        $qreq->approve_token();
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($j->comment->cid);
        xassert(!!$cmt);
        xassert_eqq($cmt->content(), "Hello...");
        xassert($cmt->has_attachments());
        $dset = $cmt->attachments();
        xassert_eqq(count($dset), 2);
        $attachments = [];
        foreach ($dset as $doc) {
            $attachments[] = $doc->content();
        }
        xassert_eqq($attachments, ["Fart", "Barfo"]);

        // it is possible to delete attachments
        $deldoc = $dset->document_by_index(0);
        $qreq = new Qrequest("POST", ["c" => (string) $newid, "text" => "Hello??", "attachment:1" => $deldoc->paperStorageId, "attachment:1:delete" => 1, "attachment:2" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:2:file", "New", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($j->comment->cid);
        xassert(!!$cmt);
        xassert_eqq($cmt->content(), "Hello??");
        xassert($cmt->has_attachments());
        $dset = $cmt->attachments();
        xassert_eqq(count($dset), 2);
        $attachments = [];
        foreach ($dset as $doc) {
            $attachments[] = $doc->content();
        }
        xassert_eqq($attachments, ["Barfo", "New"]);

        // it is possible to delete all attachments
        $deldoc = $dset->document_by_index(0);
        $deldoc2 = $dset->document_by_index(1);
        $qreq = new Qrequest("POST", ["c" => (string) $newid, "text" => "Hello!", "attachment:1" => $deldoc->paperStorageId, "attachment:1:delete" => 1, "attachment:2" => $deldoc2->paperStorageId, "attachment:2:delete" => 1]);
        $qreq->approve_token();
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($j->comment->cid);
        xassert(!!$cmt);
        xassert_eqq($cmt->content(), "Hello!");
        xassert(!$cmt->has_attachments());
    }

    // An attachment described in JSON must have its MIME type sanitized like
    // a form upload; a stored non-UTF-8 type makes json_encode fail for the
    // whole comment list.
    function test_json_attachment_mimetype_sanitized() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        foreach (["a/\xFF", "x y", "text/html\r\nx-a:b"] as $type) {
            $qreq = new Qrequest("POST", ["c" => "new", "json" => '{"text":"Hello","docs":[{"content_file":"notes"}]}']);
            $qreq->approve_token();
            $qreq->set_file_content("notes", "some notes, some notes", "notes.bin", $type);
            $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
            xassert($j->ok);
            xassert_eqq($j->comment->docs[0]->mimetype ?? null, "text/plain");
            xassert(json_encode($j) !== false);
        }
    }

    // A PC-only comment’s attachment must not be reachable by requesting it
    // under a different document type. The /api/document existence oracle came
    // from PaperInfo::document materialising the DTYPE_COMMENT row for a dt=0
    // (submission) request, letting a viewer who can’t see the comment tell its
    // docid from a nonexistent one.
    function test_hidden_comment_attachment_docid_not_oracle() {
        $paper1 = $this->conf->checked_paper_by_id(1);

        // chair posts a PC-only comment with an attachment
        $qreq = new Qrequest("POST", ["c" => "new", "text" => "PC eyes only", "visibility" => "pc", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "secret", "s.txt", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $attach_docid = (int) $j->comment->docs[0]->docid;
        xassert_gt($attach_docid, 1);

        // an author of paper 1 cannot see the PC-only comment
        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($cid);
        xassert(!!$cmt);
        xassert(!$this->u_floyd->can_view_comment($paper1, $cmt));

        // asking for the comment attachment as a submission document must find
        // nothing, so a dt=0 probe cannot confirm the row exists…
        $fresh = $this->conf->checked_paper_by_id(1);
        xassert_eqq($fresh->document(DTYPE_SUBMISSION, $attach_docid, true), null);
        xassert_eqq($fresh->document(DTYPE_FINAL, $attach_docid, true), null);
        // …while the legitimate comment-attachment lookup still resolves it
        $cdoc = $fresh->document(DTYPE_COMMENT, $attach_docid, true);
        xassert(!!$cdoc);
        xassert_eqq($cdoc->paperStorageId, $attach_docid);

        call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper1);
    }

    // a comment attachment’s history lists only that comment’s attachments
    function test_attachment_history_per_comment() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $cids = $docids = [];
        foreach (["a", "b"] as $name) {
            $qreq = new Qrequest("POST", ["c" => "new", "text" => "Attached {$name}", "attachment:1" => "new"]);
            $qreq->approve_token();
            $qreq->set_file_content("attachment:1:file", "File {$name}", "{$name}.txt", "text/plain");
            $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
            xassert($j->ok);
            $cids[] = (int) $j->comment->cid;
            $docids[] = $j->comment->docs[0]->docid;
        }

        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert($this->u_chair->can_view_document_history($paper1));
        $j = call_api("documentlist", $this->u_chair, ["p" => "1", "dt" => "comment-cx{$cids[0]}", "attachment" => "a.txt", "history" => "1"], $paper1);
        xassert($j->ok);
        xassert_eqq(array_map(function ($dj) { return $dj->docid; }, $j->document_history), [$docids[0]]);

        foreach ($cids as $cid) {
            call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper1);
        }
    }

    function test_plain_comment_visibility_topic() {
        $paper1 = $this->conf->checked_paper_by_id(1);

        // create a normal (non-response) comment with explicit visibility + topic
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Visible comment", "visibility" => "rev", "topic" => "paper"], $paper1);
        xassert($j->ok);
        xassert(is_object($j->comment));
        xassert_eqq($j->comment->text, "Visible comment");
        xassert_eqq($j->comment->visibility, "rev");
        xassert_eqq($j->comment->topic, "paper");
        $cid = $j->comment->cid;

        // editing changes visibility + topic, round-tripping through the JSON
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Visible comment", "visibility" => "au", "topic" => "rev"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert_eqq($j->comment->visibility, "au");
        xassert_eqq($j->comment->topic, "rev");

        // GET the single comment by `c`
        $j = call_api("comment", $this->u_chair, ["c" => (string) $cid], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert_eqq($j->comment->text, "Visible comment");

        // GET all comments: the list contains our comment, with content
        $j = call_api("comment", $this->u_chair, [], $paper1);
        xassert($j->ok);
        xassert(is_array($j->comments));
        $found = null;
        foreach ($j->comments as $c) {
            if ($c->cid === $cid)
                $found = $c;
        }
        xassert(!!$found);
        xassert_eqq($found->text, "Visible comment");

        // GET with content=0 omits the comment text
        $j = call_api("comment", $this->u_chair, ["c" => (string) $cid, "content" => "0"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert(!isset($j->comment->text));

        MailChecker::clear();
    }

    /** Dry-run a reviewer-only comment on paper 1 and report whether the
     * "intended for authors" warning fires.
     * @param string $text
     * @return bool */
    private function author_salutation_warning($text) {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => $text, "visibility" => "rev", "dry_run" => "1"], $paper1);
        xassert($j->ok);
        foreach ($j->message_list ?? [] as $mi) {
            if (($mi->field ?? null) === "visibility"
                && str_starts_with($mi->message ?? "", "<0>This comment appears")) {
                return true;
            }
        }
        return false;
    }

    function test_author_salutation_warning() {
        // salutations addressed to the authors
        xassert($this->author_salutation_warning("Dear authors,\n\nThe committee has decided to reject this paper."));
        xassert($this->author_salutation_warning("### Decision Rationale\n\nDear authors,\n\nThe committee has decided to reject this paper."));
        xassert($this->author_salutation_warning("Authors,\n\nThe badge requirement was marked incorrectly; that has been fixed."));
        xassert($this->author_salutation_warning("Hi authors, will the build scripts be added to the artifact?"));
        xassert($this->author_salutation_warning("Comments for authors:\n\nThe reviewers agree the paper is not ready."));
        // salutations to colleagues, or third-person prose about the authors
        xassert(!$this->author_salutation_warning("Dear @Mary Baker - the authors have submitted a revision. Could you take a look?"));
        xassert(!$this->author_salutation_warning("DRAFT\n\nDear authors, the committee has decided to reject this paper."));
        xassert(!$this->author_salutation_warning("Author-suggested reviewers: Sally Floyd, Mary Baker"));
        xassert(!$this->author_salutation_warning("Hello, authors have not fully addressed the revision comments."));
        xassert(!$this->author_salutation_warning("Comments for authors look fine to me."));
    }

    function test_comment_blind() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        // blindness is forced by config unless review blindness is optional
        $this->conf->save_refresh_setting("rev_blind", Conf::BLIND_OPTIONAL);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Blind on", "blind" => 1], $paper1);
        xassert($j->ok);
        xassert($j->comment->blind === true);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Blind off", "blind" => 0], $paper1);
        xassert($j->ok);
        xassert(!isset($j->comment->blind));

        $this->conf->save_refresh_setting("rev_blind", null);
        MailChecker::clear();
    }

    function test_author_comment_blindness() {
        $old = [];
        foreach (["sub_blind", "au_seedec"] as $s) {
            $old[$s] = $this->conf->setting($s);
        }
        $paper1 = $this->conf->checked_paper_by_id(1);
        $old_outcome = $paper1->outcome;
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,none\n");
        $this->conf->save_refresh_setting("sub_blind", Conf::BLIND_ALWAYS);
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert($paper1->blind);

        // stored type: the submission blindness setting overrides a stale
        // `Paper.blind`
        $cinfo = new CommentInfo($paper1);
        $auct = CommentInfo::CT_BYAUTHOR | CommentInfo::CTVIS_AUTHOR | CommentInfo::CT_TOPIC_PAPER;
        xassert_eqq($cinfo->fix_type($auct) & CommentInfo::CT_BLIND, CommentInfo::CT_BLIND);
        xassert_eqq($cinfo->fix_type(CommentInfo::CT_RESPONSE) & CommentInfo::CT_BLIND, CommentInfo::CT_BLIND);
        $this->conf->save_refresh_setting("sub_blind", Conf::BLIND_NEVER);
        xassert($paper1->blind);
        xassert_eqq($cinfo->fix_type($auct) & CommentInfo::CT_BLIND, 0);
        xassert_eqq($cinfo->fix_type(CommentInfo::CT_RESPONSE) & CommentInfo::CT_BLIND, 0);
        $this->conf->save_refresh_setting("sub_blind", Conf::BLIND_UNTILREVIEW);
        xassert_eqq($cinfo->fix_type($auct) & CommentInfo::CT_BLIND, CommentInfo::CT_BLIND);

        // `author_pseudonymous`: some viewer of the comment sees “Author”
        $this->conf->qe("insert into PaperComment set paperId=1, contactId=?, timeModified=?, comment=?, commentType=?, commentRound=0, replyTo=0",
            $this->u_floyd->contactId, Conf::$now, "An author comment",
            $auct | CommentInfo::CT_BLIND);
        $cid = $this->conf->dblink->insert_id;
        $pseudonymous = function ($viewer) use ($cid) {
            $prow = $this->conf->checked_paper_by_id(1);
            $cmt = $prow->comment_by_id($cid);
            xassert($viewer->can_view_comment_identity($prow, $cmt));
            $cj = $cmt->unparse_json($viewer);
            xassert_eqq($cj->author ?? null, "Sally Floyd");
            return $cj->author_pseudonymous ?? false;
        };

        // blind until review: mgbaker has completed a review and sees Sally
        // Floyd, but reviewers with incomplete reviews see “Author”
        $this->ensure_paper1_review($this->conf->checked_paper_by_id(1));
        xassert($pseudonymous($this->u_mgbaker));
        // decision visible to authors: reviewers who cannot see the decision
        // see “Author”
        $this->conf->save_refresh_setting("sub_blind", Conf::BLIND_ALWAYS);
        $this->conf->save_refresh_setting("au_seedec", 1);
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,accept\n");
        xassert_eqq($this->conf->checked_paper_by_id(1)->blindness_state(false), 0);
        xassert($pseudonymous($this->u_chair));
        // not blind
        $this->conf->save_refresh_setting("sub_blind", Conf::BLIND_NEVER);
        xassert(!$pseudonymous($this->u_chair));
        xassert(!$pseudonymous($this->u_mgbaker));

        // cleanup
        $this->conf->qe("delete from PaperComment where commentId=?", $cid);
        $decname = $old_outcome === 0 ? "none" : $this->conf->decision_set()->get($old_outcome)->name;
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,{$decname}\n");
        $this->conf->save_refresh_setting("sub_blind", $old["sub_blind"]);
        $this->conf->save_refresh_setting("au_seedec", $old["au_seedec"]);
    }

    function test_comment_tags() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Tagged comment", "visibility" => "rev", "tags" => "hot fixme"], $paper1);
        xassert($j->ok);
        $cid = $j->comment->cid;
        xassert(is_array($j->comment->tags));
        // tags are reported with their values (e.g. "hot#0")
        $tagnames = array_map(function ($t) { return explode("#", $t)[0]; }, $j->comment->tags);
        xassert(in_array("hot", $tagnames, true));
        xassert(in_array("fixme", $tagnames, true));

        // tags persist on the stored comment
        $cmt = ($paper1->fetch_comments("commentId={$cid}"))[0];
        xassert(!!$cmt);
        xassert($cmt->has_tag("hot"));
        xassert($cmt->has_tag("fixme"));

        MailChecker::clear();
    }

    function test_comment_form_text_utf8() {
        // invalid UTF-8 in stored text would break `json_encode` for every
        // response that includes the comment
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "caf\xE9", "visibility" => "admin"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "café");
        $cid = $j->comment->cid;

        $cmt = ($paper1->fetch_comments("commentId={$cid}"))[0];
        xassert_eqq($cmt->raw_content(), "café");
        xassert(json_encode($cmt->unparse_json($this->u_chair)) !== false);

        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper1);
        xassert($j->ok);
        MailChecker::clear();
    }

    function test_comment_delete_flag() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Doomed comment", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $cid = $j->comment->cid;

        // explicit delete via `delete` flag
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper1);
        xassert($j->ok);
        xassert(!isset($j->comment));

        $paper1->load_comments();
        xassert(!$paper1->comment_by_id($cid));

        MailChecker::clear();
    }

    // When a comment is deleted, the activity-log line should describe the
    // comment's *stored* topic, independent of any (about-to-be-discarded)
    // topic carried by the delete request.
    function test_comment_delete_log_topic() {
        $paper1 = $this->conf->checked_paper_by_id(1);

        // create a plain comment on the submission thread (topic=paper)
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Topic log victim", "visibility" => "rev", "topic" => "paper"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->comment->topic, "paper");
        $cid = (int) $j->comment->cid;

        // delete it, but the request carries a *different* topic ("rev").
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "topic" => "rev", "delete" => 1], $paper1);
        xassert($j->ok);

        // the log reflects the stored topic ("on submission thread"),
        // not the discarded request topic ("rev", which has no thread suffix)
        $action = $this->conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            $paper1->paperId, "Comment {$cid}%deleted");
        xassert_eqq($action, "Comment {$cid} on submission thread deleted");

        MailChecker::clear();
    }

    // Editing a comment's text *without* supplying a `tags` field should not
    // affect its existing tags.
    function test_comment_edit_preserves_tags() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Tagged body", "visibility" => "rev", "tags" => "hot"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt && $cmt->has_tag("hot"));

        // edit the text, supplying no `tags` field at all
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Tagged body edited", "visibility" => "rev"], $paper1);
        xassert($j->ok);

        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt);
        xassert($cmt->has_tag("hot"));

        MailChecker::clear();
    }

    // Re-saving a comment with identical content should be a no-op: no new
    // "edited" activity-log entry.
    function test_comment_noop_edit() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Stable comment", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        $like = "Comment {$cid} edited%";
        $before = $this->conf->fetch_ivalue("select count(*) from ActionLog where paperId=? and action like ?", $paper1->paperId, $like);

        // re-save identical content
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Stable comment", "visibility" => "rev"], $paper1);
        xassert($j->ok);

        $after = $this->conf->fetch_ivalue("select count(*) from ActionLog where paperId=? and action like ?", $paper1->paperId, $like);
        xassert_eqq($after, $before);

        MailChecker::clear();
    }

    // Editing a comment to remove all mentions should clear its stored
    // mention data.
    function test_comment_edit_clears_mentions() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        MailChecker::clear();
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "@Christian Huitema Hello"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt && !empty($cmt->data("mentions")));

        MailChecker::clear();
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Hello"], $paper1);
        xassert($j->ok);
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt);
        xassert_eqq($cmt->data("mentions"), null);
        MailChecker::clear();
    }

    // Adding/removing an attachment without otherwise changing the comment
    // must still persist the attachment change.
    function test_comment_attachment_only_edit() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $qreq = new Qrequest("POST", ["c" => "new", "text" => "Same text", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "First", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($cid);
        xassert(!!$cmt && count($cmt->attachments()) === 1);

        // add a second attachment, keeping text (and everything else) identical
        $qreq = new Qrequest("POST", ["c" => (string) $cid, "text" => "Same text", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "Second", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);

        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($cid);
        xassert(!!$cmt);
        $contents = [];
        foreach ($cmt->attachments() as $doc) {
            $contents[] = $doc->content();
        }
        xassert_eqq($contents, ["First", "Second"]);

        MailChecker::clear();
    }

    // Re-submitting a response after reverting it to draft must re-notify,
    // even inside the 3-hour notification window: the "was a draft, now
    // submitted" test has to read the *stored* comment type, not the
    // already-updated requested type.
    function test_response_resubmit_notifies() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_open" => "1",
            "has_response" => "1",
            "response_active" => "1",
            "response/1/id" => "1",
            "response/1/name" => "",
            "response/1/open" => "@" . (Conf::$now - 1),
            "response/1/done" => "@" . (Conf::$now + 10000)
        ]);
        xassert($sv->execute());

        // start from a clean slate: drop any existing response on this paper
        foreach ($paper1->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0") as $c) {
            call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $c->commentId, "delete" => 1], $paper1);
        }
        MailChecker::clear();

        // submit a response -- notifies, so timeNotified === timeModified
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => "Resp body"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt && $cmt->timeNotified === $cmt->timeModified);

        // revert to draft -- not displayed, so timeNotified is left behind
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "text" => "Resp body", "draft" => 1], $paper1);
        xassert($j->ok);
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt && $cmt->timeNotified !== $cmt->timeModified);

        // re-submit within the 3-hour window -- must notify again
        MailChecker::clear();
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "text" => "Resp body"], $paper1);
        xassert($j->ok);
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt && $cmt->timeNotified === $cmt->timeModified);
        xassert(!empty(MailChecker::$preps));

        MailChecker::clear();
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "delete" => 1], $paper1);
        xassert($j->ok);
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1", "response_active" => "0", "response/1/id" => "1"
        ]);
        xassert($sv->execute());
    }

    /** @return string */
    private function last_paper_log_action(PaperInfo $prow) {
        return $this->conf->fetch_value("select action from ActionLog where paperId=? order by logId desc limit 1", $prow->paperId);
    }

    function test_comment_log_verbs() {
        $paper1 = $this->open_clean_response_round();

        // new comment, then an edit
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Log verb comment", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        xassert_eqq($this->last_paper_log_action($paper1), "Comment {$cid} submitted");
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Log verb comment 2", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        xassert_eqq($this->last_paper_log_action($paper1), "Comment {$cid} edited: text");

        // new draft response, an edit, then submission
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => "Draft body", "draft" => 1], $paper1);
        xassert($j->ok);
        $rid = (int) $j->comment->cid;
        xassert_eqq($this->last_paper_log_action($paper1), "Response {$rid} started draft");
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $rid, "text" => "Draft body 2", "draft" => 1], $paper1);
        xassert($j->ok);
        xassert_eqq($this->last_paper_log_action($paper1), "Response {$rid} edited draft: text");
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $rid, "text" => "Draft body 2"], $paper1);
        xassert($j->ok);
        xassert_str_starts_with($this->last_paper_log_action($paper1), "Response {$rid} submitted");

        MailChecker::clear();
        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $rid, "delete" => 1], $paper1);
        call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper1);
        MailChecker::clear();
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1", "response_active" => "0", "response/1/id" => "1"
        ]);
        xassert($sv->execute());
    }

    /** @return int */
    private function draft_response_mail_count() {
        $n = 0;
        foreach (MailChecker::$preps as $prep) {
            if (strpos($prep->subject, "Draft response for #1 ") !== false)
                ++$n;
        }
        return $n;
    }

    function test_draft_response_notifies_contacts() {
        $paper1 = $this->open_clean_response_round();
        xassert_gt(count($paper1->contact_list()), 1);
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1", "response/1/id" => "1",
            "response/1/done" => "@" . (Conf::$now + 100000)
        ]);
        xassert($sv->execute());

        // starting a draft response notifies the other contacts
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => "Draft body", "draft" => 1], $paper1);
        xassert($j->ok);
        $rid = (int) $j->comment->cid;
        xassert_gt($this->draft_response_mail_count(), 0);
        xassert_eqq($this->mail_count_to("floyd@ee.lbl.gov"), 0);

        // edits within three hours do not
        MailChecker::clear();
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $rid, "text" => "Draft body 2", "draft" => 1], $paper1);
        xassert($j->ok);
        xassert_eqq($this->draft_response_mail_count(), 0);

        // later edits do
        Conf::advance_current_time(Conf::$now + 20000);
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $rid, "text" => "Draft body 3", "draft" => 1], $paper1);
        xassert($j->ok);
        xassert_gt($this->draft_response_mail_count(), 0);

        MailChecker::clear();
        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $rid, "delete" => 1], $paper1);
        MailChecker::clear();
        $this->close_response_round();
    }

    /** Open response round 1 on paper 1 and drop any response it already has.
     * @return PaperInfo */
    private function open_clean_response_round() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_open" => "1",
            "has_response" => "1",
            "response_active" => "1",
            "response/1/id" => "1",
            "response/1/name" => "",
            "response/1/open" => "@" . (Conf::$now - 1),
            "response/1/done" => "@" . (Conf::$now + 10000)
        ]);
        xassert($sv->execute());
        foreach ($paper1->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0") as $c) {
            call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $c->commentId, "delete" => 1], $paper1);
        }
        MailChecker::clear();
        return $paper1;
    }

    private function close_response_round() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1", "response_active" => "0", "response/1/id" => "1"
        ]);
        xassert($sv->execute());
        MailChecker::clear();
    }

    /** @return int */
    private function nresponses(PaperInfo $prow) {
        return count($prow->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0"));
    }

    /** Submit the response that wins a concurrent insert race.
     * @return int */
    private function winning_response($text) {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => $text], $paper1);
        xassert($j->ok);
        MailChecker::clear();
        return (int) $j->comment->cid;
    }

    /** Post a response for `$text` that loses a concurrent insert race. The
     * request resolves its target while paper 1 still has no response; a
     * competing response for `$winner_text` is committed from
     * `pre_save_function`, so this request's own insert is the one suppressed.
     * `$attachment`, if given, is attached to the losing request only.
     * @return object the losing request's JSON response */
    private function losing_response_post($text, $winner_text, $attachment = null) {
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($this->nresponses($paper1), 0);
        $args = ["response" => "1", "text" => $text];
        if ($attachment !== null) {
            $args["attachment:1"] = "new";
        }
        $qreq = TestQreq::post($args);
        if ($attachment !== null) {
            $qreq->set_file_content("attachment:1:file", $attachment, "text/plain");
        }
        $qreq->set_user($this->u_floyd);
        $qreq->set_paper($paper1);
        Qrequest::set_main_request($qreq);
        $capi = new Comment_API($this->u_floyd, $qreq, $paper1);
        $capi->set_pre_save_function(function () use ($qreq, $winner_text) {
            $this->winning_response($winner_text);
            // the winner ran as a nested request; restore this one
            Qrequest::set_main_request($qreq);
        });
        try {
            $jr = $capi->run_post($qreq, $paper1, DocumentLocator::M_ONE);
        } catch (JsonCompletion $jc) {
            $jr = $jc->result;
        }
        MailChecker::clear();
        return (object) $jr->content;
    }

    /** Stage the response save that loses that race: paper 1 already has a
     * response, and this status holds a skeleton whose target was resolved
     * before the winner committed. Returned after its save has failed.
     * @return array{CommentStatus,CommentInfo} */
    private function losing_response_save($text) {
        $rrd = $this->conf->response_round("1");
        $skel = CommentInfo::make_response_template($rrd, $this->conf->checked_paper_by_id(1));
        $cs = new CommentStatus($this->u_floyd);
        xassert($cs->prepare_save($skel, ["text" => $text, "submit" => true]));
        xassert_eqq($cs->execute_save(), false);
        return [$cs, $skel];
    }

    // A response insert is guarded by `not exists`, so a second concurrent
    // insert writes no row. `CommentInfo::save` must report that as a failure:
    // `Comment_API::save_comment` reaches its response re-entry branch — which
    // separates an identical re-entry (success) from a conflicting edit
    // (`conflict`) — only when the save fails. Two requests cannot be
    // interleaved in-process, so this drives the same objects the API drives,
    // with the skeleton standing in for a target resolved before the winner
    // committed.
    function test_response_reentry_losing_save() {
        $paper1 = $this->open_clean_response_round();
        $cid = $this->winning_response("Winning response");

        list($cs, $skel) = $this->losing_response_save("Losing response");
        xassert_eqq($skel->commentId, 0);

        // the winner is untouched and still the only response
        xassert_eqq($this->nresponses($paper1), 1);
        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert_eqq($cmt->raw_content(), "Winning response");

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    // A failed save must leave nothing behind. `execute_save` marks the status
    // saved only once the commit succeeds, so a failure still lets `abort_save`
    // roll back the staged properties, and still leaves `notify_followers` with
    // nothing to announce — otherwise a response that was never written mails
    // the submission's authors.
    function test_response_failed_save_leaves_nothing_behind() {
        $paper1 = $this->open_clean_response_round();
        $cid = $this->winning_response("Winning response");

        list($cs, $skel) = $this->losing_response_save("Losing response");

        // the loser's staged changes stay live until aborted, then are gone
        xassert_eqq($skel->prop_changed(), true);
        $cs->abort_save();
        xassert_eqq($skel->prop_changed(), false);

        // nothing is announced for a response that was never written
        $cs->notify_followers();
        xassert_eqq(count(MailChecker::$preps), 0);

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    // Losing the insert race with the *same* text is not an error: both
    // requests wanted the same response, and the one that arrives second
    // reports the committed response rather than a conflict.
    function test_response_reentry_identical() {
        $paper1 = $this->open_clean_response_round();

        $j = $this->losing_response_post("Simultaneous response", "Simultaneous response");
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert(!($j->conflict ?? false));
        // this request established nothing; the concurrent one did
        xassert_eqq($j->change_list, []);

        // the reported comment is the one that actually committed
        xassert_eqq($this->nresponses($paper1), 1);
        $cmt = $paper1->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0")[0];
        xassert_eqq((int) $j->cid, $cmt->commentId);
        xassert_eqq($cmt->raw_content(), "Simultaneous response");

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cmt->commentId, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    // Losing the insert race with *different* text is a conflict: the loser's
    // edit is refused and the committed response comes back so the client can
    // reconcile.
    function test_response_reentry_conflict() {
        $paper1 = $this->open_clean_response_round();

        $j = $this->losing_response_post("Loser text", "Winner text");
        xassert(!$j->ok);
        xassert_eqq($j->valid, false);
        xassert_eqq($j->conflict, true);
        // as for an `if_unmodified_since` conflict, report the attempted diff
        xassert_eqq($j->change_list, ["new", "text", "visibility"]);

        // the winner survives untouched and is returned to the loser
        xassert_eqq($this->nresponses($paper1), 1);
        $cmt = $paper1->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0")[0];
        xassert_eqq($cmt->raw_content(), "Winner text");
        xassert_eqq($j->comment->text, "Winner text");

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cmt->commentId, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    // The re-entry comparison must also see the losing request's own
    // attachments. Attaching a file to otherwise identical text is a different
    // response, so it is a conflict — not a success that drops the attachment.
    function test_response_reentry_conflict_attachment() {
        $paper1 = $this->open_clean_response_round();

        $j = $this->losing_response_post("Same text", "Same text", "Loser attachment");
        xassert(!$j->ok);
        xassert_eqq($j->conflict, true);

        // the winner survives, and the loser's attachment was not silently kept
        xassert_eqq($this->nresponses($paper1), 1);
        $cmt = $paper1->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0")[0];
        xassert_eqq($cmt->raw_content(), "Same text");
        xassert_eqq($cmt->attachment_ids(), []);

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cmt->commentId, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    // The re-entry comparison must read the response's full text. A response
    // over 32000 characters keeps only a prefix in `comment`, so comparing that
    // column would report a conflict for two requests that submitted exactly
    // the same long text.
    function test_response_reentry_identical_overflow() {
        $paper1 = $this->open_clean_response_round();

        $text = rtrim(str_repeat("Simultaneous overflowing response. ", 1000));
        xassert(strlen($text) > 32000);
        $j = $this->losing_response_post($text, $text);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert(!($j->conflict ?? false));

        xassert_eqq($this->nresponses($paper1), 1);
        $cmt = $paper1->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0")[0];
        xassert_neqq($cmt->comment, $text);
        xassert_eqq($cmt->raw_content(), $text);

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cmt->commentId, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    // A response over 32000 characters keeps only a prefix in `comment` and the
    // whole text in `commentOverflow`. The re-entry comparison must therefore
    // read `raw_content()`: comparing `comment` would make every long response
    // look like a conflicting edit rather than an identical re-entry.
    function test_response_overflow_raw_content() {
        $paper1 = $this->open_clean_response_round();

        $text = rtrim(str_repeat("Overflowing response. ", 2000));
        xassert(strlen($text) > 32000);
        $j = call_api("=comment", $this->u_floyd, ["response" => "1", "text" => $text], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        MailChecker::clear();

        $cmt = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt);
        xassert_neqq($cmt->comment, $text);
        xassert_eqq($cmt->commentOverflow, $text);
        xassert_eqq($cmt->raw_content(), $text);

        // a deleted comment keeps no overflow text behind
        $cmt->mark_deleted();
        xassert_eqq($cmt->raw_content(), "");

        call_api("=comment", $this->u_floyd, ["response" => "1", "c" => (string) $cid, "delete" => 1], $paper1);
        $this->close_response_round();
    }

    function test_response_c_mismatch() {
        // `response=N` combined with `c=MMM` that names a *different* comment
        // (here a plain comment, not the round-N response) is reported as a
        // concurrent-edit conflict, makes no database change, and returns the
        // named comment's current state.
        $paper1 = $this->conf->checked_paper_by_id(1);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_open" => "1", "has_response" => "1", "response_active" => "1",
            "response/1/id" => "1", "response/1/name" => "",
            "response/1/open" => "@" . (Conf::$now - 1), "response/1/done" => "@" . (Conf::$now + 10000)
        ]);
        xassert($sv->execute());

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "MMM original", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $mmm = $j->comment->cid;

        $j = call_api("=comment", $this->u_chair, ["response" => "1", "c" => (string) $mmm, "text" => "should not save"], $paper1);
        xassert(!$j->ok);
        xassert($j->conflict === true);
        xassert_match($j->message_list[0]->message, '/edited concurrently/');
        // the conflict returns the named comment, unchanged
        xassert_eqq($j->comment->cid, $mmm);
        xassert_eqq($j->comment->text, "MMM original");

        // no database change: the comment is untouched and the attempted
        // "should not save" text created nothing
        $paper1->load_comments();
        $cmt = $paper1->comment_by_id($mmm);
        xassert(!!$cmt);
        xassert_eqq($cmt->commentOverflow ?? $cmt->comment, "MMM original");
        foreach ($paper1->all_comments() as $c) {
            xassert_neqq($c->commentOverflow ?? $c->comment, "should not save");
        }

        MailChecker::clear();
    }

    function test_get_response_c_mismatch() {
        // GET `c=NNN&response=1` where comment NNN is not the round-1 response
        $paper1 = $this->conf->checked_paper_by_id(1);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_open" => "1", "has_response" => "1", "response_active" => "1",
            "response/1/id" => "1", "response/1/name" => "",
            "response/1/open" => "@" . (Conf::$now - 1), "response/1/done" => "@" . (Conf::$now + 10000)
        ]);
        xassert($sv->execute());

        // a viewable plain comment: the selector mismatch is a 400
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Plain not a response", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $cid = $j->comment->cid;
        $jr = call_api_result("comment", $this->u_chair, ["c" => (string) $cid, "response" => "1"], $paper1);
        xassert_eqq($jr->status, 404);
        xassert_eqq($jr->message_item(0)->field, "response");

        // a comment the caller can't see must NOT be disclosed by the mismatch:
        // the permission check wins, so the caller gets not-found, never 400
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Eyes only mismatch", "visibility" => "admin"], $paper1);
        xassert($j->ok);
        $acid = $j->comment->cid;
        $lixia = $this->conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert($lixia->can_view_paper($paper1));
        $jr = call_api_result("comment", $lixia, ["c" => (string) $acid, "response" => "1"], $paper1);
        xassert(in_array($jr->status, [403, 404], true));
        xassert_neqq($jr->status, 400);

        MailChecker::clear();
    }

    function test_comment_request_errors() {
        $paper1 = $this->conf->checked_paper_by_id(1);

        // nonexistent comment id => 404
        $jr = call_api_result("comment", $this->u_chair, ["c" => "99999999"], $paper1);
        xassert_eqq($jr->status, 404);

        // unknown response round => 404
        $jr = call_api_result("comment", $this->u_chair, ["response" => "99"], $paper1);
        xassert_eqq($jr->status, 404);

        // a non-admin cannot view an admin-only comment
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Eyes only", "visibility" => "admin"], $paper1);
        xassert($j->ok);
        $acid = $j->comment->cid;
        $lixia = $this->conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert($lixia->can_view_paper($paper1));
        $jr = call_api_result("comment", $lixia, ["c" => (string) $acid], $paper1);
        xassert(in_array($jr->status, [403, 404], true));

        MailChecker::clear();
    }

    // A form POST whose target or content fails to resolve must return a proper
    // error result, not crash. `run_post_form_data` records a failed status via
    // `execute_fail()` so `post_result` has an entry to serialize.
    function test_comment_form_post_bad_request() {
        $paper1 = $this->conf->checked_paper_by_id(1);

        // a `c` naming a nonexistent comment => 404, not a crash
        $jr = call_api_result("=comment", $this->u_chair, ["c" => "99999999", "text" => "hi"], $paper1);
        xassert_eqq($jr->status, 404);
        xassert(!$jr->content["ok"]);
        xassert_neqq($jr->content["message_list"] ?? null, null);

        // a form POST that carries no content => parameter error at `text`
        $jr = call_api_result("=comment", $this->u_chair, ["c" => "new"], $paper1);
        xassert_eqq($jr->status, 400);
        xassert(!$jr->content["ok"]);
        xassert_eqq($jr->message_item(0)->field, "text");

        MailChecker::clear();
    }

    function test_response_not_found_message() {
        // ensure response round 1 exists (configured, need not be open)
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => "1",
            "response_active" => "1",
            "response/1/id" => "1",
            "response/1/name" => ""
        ]);
        xassert($sv->execute());

        // GET a valid response round with no response posted on this paper
        // => 404, and the message names the response, not "Comment"
        $paper3 = $this->conf->checked_paper_by_id(3);
        xassert(!$paper3->fetch_comments("(commentType&" . CommentInfo::CT_RESPONSE . ")!=0"));
        $jr = call_api_result("comment", $this->u_chair, ["response" => "1"], $paper3);
        xassert_eqq($jr->status, 404);
        xassert_match($jr->message_item(0)->message, '/response not found/i');

        MailChecker::clear();
    }

    function test_comment_attachment_json_shape() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $qreq = new Qrequest("POST", ["c" => "new", "text" => "Has attachment", "visibility" => "rev", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "FIGURE", "fig.txt", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);
        $cid = $j->comment->cid;

        // GET the comment and inspect the docs JSON shape used by the round-trip importer
        $j = call_api("comment", $this->u_chair, ["c" => (string) $cid], $paper1);
        xassert($j->ok);
        xassert(isset($j->comment->docs));
        xassert_eqq(count($j->comment->docs), 1);
        $doc = $j->comment->docs[0];
        xassert_eqq($doc->filename, "fig.txt");
        xassert_eqq($doc->mimetype, "text/plain");
        xassert(isset($doc->docid)); // present because the comment is editable

        MailChecker::clear();
    }

    function test_comments_multi() {
        // comments on two different papers
        $paper1 = $this->conf->checked_paper_by_id(1);
        $paper2 = $this->conf->checked_paper_by_id(2);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Multi one", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $c1 = $j->comment->cid;
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Multi two", "visibility" => "rev"], $paper2);
        xassert($j->ok);
        $c2 = $j->comment->cid;

        // `comments?q=...` aggregates viewable comments across matching papers
        $j = call_api("comments", $this->u_chair, ["q" => "1 OR 2"]);
        xassert($j->ok);
        xassert(is_array($j->comments));
        $byid = [];
        foreach ($j->comments as $c) {
            $byid[$c->cid] = $c;
        }
        xassert(isset($byid[$c1]));
        xassert(isset($byid[$c2]));
        xassert_eqq($byid[$c1]->text, "Multi one");
        xassert_eqq($byid[$c2]->text, "Multi two");

        // `content=0` omits comment text
        $j = call_api("comments", $this->u_chair, ["q" => "1 OR 2", "content" => "0"]);
        xassert($j->ok);
        foreach ($j->comments as $c) {
            xassert(!isset($c->text));
        }

        // missing `q` => parameter error
        $jr = call_api_result("comments", $this->u_chair, []);
        xassert_eqq($jr->status, 400);
        xassert_match($jr->message_item(0)->message, '/required|missing/i');

        MailChecker::clear();
    }

    function test_comments_multi_paper_param() {
        // `comments?p=N` resolves the paper like a single-paper request and
        // returns just that paper's comments
        $paper1 = $this->conf->checked_paper_by_id(1);
        $paper2 = $this->conf->checked_paper_by_id(2);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "P-param one", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $c1 = $j->comment->cid;
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "P-param two", "visibility" => "rev"], $paper2);
        xassert($j->ok);
        $c2 = $j->comment->cid;

        $j = call_api("comments", $this->u_chair, ["p" => "1"]);
        xassert($j->ok);
        xassert(is_array($j->comments));
        $byid = [];
        foreach ($j->comments as $c) {
            $byid[$c->cid] = $c;
        }
        xassert(isset($byid[$c1]));   // paper 1's comment is present
        xassert(!isset($byid[$c2]));  // paper 2's comment is not

        // an unresolvable `p` reports a paper error (not a generic "missing q")
        $jr = call_api_result("comments", $this->u_chair, ["p" => "99999999"]);
        xassert_eqq($jr->status, 404);

        // `q` and `p` together is a conflict error
        $jr = call_api_result("comments", $this->u_chair, ["q" => "1", "p" => "2"]);
        xassert_eqq($jr->status, 400);
        xassert_eqq($jr->message_item(0)->field, "p");
        xassert_match($jr->message_item(0)->message, '/conflict/i');

        MailChecker::clear();
    }

    // A visible (non-admin-only) comment is assigned a sequential ordinal on
    // save; an admin-only comment gets none. This pins save_ordinal /
    // ordinal_missing / commenttype_needs_ordinal, which the JSON `ordinal`
    // field exposes.
    function test_comment_ordinal_assignment() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "First visible", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        xassert(isset($j->comment->ordinal));
        $o1 = (int) $j->comment->ordinal;
        xassert($o1 > 0);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Second visible", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        xassert(isset($j->comment->ordinal));
        $o2 = (int) $j->comment->ordinal;
        xassert_eqq($o2, $o1 + 1);

        // an admin-only comment is not assigned an ordinal
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Hidden", "visibility" => "admin"], $paper3);
        xassert($j->ok);
        xassert(!isset($j->comment->ordinal));

        MailChecker::clear();
    }

    // The activity-log line names exactly the fields that changed. This pins
    // the per-field change detection in CommentInfo::save (`$ch`), which a
    // future change-list/history object must reproduce.
    function test_comment_log_change_fields() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Change body", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        $last_change = function () use ($paper3, $cid) {
            return $this->conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
                $paper3->paperId, "Comment {$cid} edited%");
        };

        // visibility-only edit logs ": visibility"
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Change body", "visibility" => "pc"], $paper3);
        xassert($j->ok);
        xassert_eqq($last_change(), "Comment {$cid} edited: visibility");

        // text-only edit logs ": text"
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Change body 2", "visibility" => "pc"], $paper3);
        xassert($j->ok);
        xassert_eqq($last_change(), "Comment {$cid} edited: text");

        // tags-only edit logs ": tags"
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Change body 2", "visibility" => "pc", "tags" => "hot"], $paper3);
        xassert($j->ok);
        xassert_eqq($last_change(), "Comment {$cid} edited: tags");

        MailChecker::clear();
    }

    // The API response reports `change_list`, the same per-field diff that the
    // activity log names, computed by CommentStatus.
    function test_comment_change_list() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // a new comment is a creation: the API change list leads with `new`
        // (the new comment id) and then reports the fresh comment's text and
        // visibility, but the initial log still names no fields (a creation is
        // not a set of logged field changes)
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "CL body", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert(isset($j->change_list));
        xassert_eqq($j->change_list, ["new", "text", "visibility"]);
        $cid = (int) $j->comment->cid;
        $create_log = $this->conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            $paper3->paperId, "Comment {$cid} %");
        xassert(!!$create_log);
        xassert(strpos($create_log, ":") === false);

        // a creation that also carries tags leads with `new`, then its fields
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "CL tagged", "visibility" => "rev", "tags" => "hot"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, ["new", "text", "visibility", "tags"]);
        // ...but the log names only the non-creation fields (no new/text/visibility)
        $tcid = (int) $j->comment->cid;
        $tagged_log = $this->conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            $paper3->paperId, "Comment {$tcid} %");
        xassert_str_ends_with($tagged_log, ": tags");

        // visibility-only edit
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "CL body", "visibility" => "pc"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, ["visibility"]);

        // text-only edit
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "CL body 2", "visibility" => "pc"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, ["text"]);

        // tags-only edit
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "CL body 2", "visibility" => "pc", "tags" => "hot"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, ["tags"]);

        // an unchanged re-save reports no changes
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "CL body 2", "visibility" => "pc", "tags" => "hot"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, []);

        // delete
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper3);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["delete"]);

        MailChecker::clear();
    }

    // `valid` is true only when a modification is actually committed; failed
    // saves report `"valid": false`.
    function test_comment_valid() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // a successful save is valid and committed
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Valid body", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        $cid = (int) $j->comment->cid;

        // refusing to save an empty new comment is not valid
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => ""], $paper3);
        xassert(!$j->ok);
        xassert_eqq($j->valid, false);

        // an unchanged re-save is still valid (it committed the requested state)
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Valid body", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, []);

        // GET responses carry no `valid` field
        $j = call_api("comment", $this->u_chair, ["c" => (string) $cid], $paper3);
        xassert($j->ok);
        xassert(!isset($j->valid));

        MailChecker::clear();
    }

    // `dry_run` validates a modification and reports `valid`/`change_list`
    // without committing anything or returning a `comment` object.
    function test_comment_dry_run() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // dry-run create: valid, reports the prospective creation, saves nothing
        $before = $this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=?", $paper3->paperId);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Dry body", "visibility" => "rev", "dry_run" => 1], $paper3);
        xassert($j->ok);
        xassert_eqq($j->dry_run, true);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["new", "text", "visibility"]);
        xassert(!isset($j->comment));
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=?", $paper3->paperId), $before);

        // a real comment to edit/delete
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Real body", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        // dry-run edit: reports the change but does not apply it
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "Real body", "visibility" => "pc", "dry_run" => 1], $paper3);
        xassert($j->ok);
        xassert_eqq($j->dry_run, true);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["visibility"]);
        xassert(!isset($j->comment));
        // the stored comment keeps its original visibility
        $cmt = $paper3->fetch_comments("commentId={$cid}")[0];
        xassert_eqq($cmt->unparse_json($this->u_chair)->visibility, "rev");

        // dry-run delete: reports `["delete"]` but the comment remains
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1, "dry_run" => 1], $paper3);
        xassert($j->ok);
        xassert_eqq($j->dry_run, true);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["delete"]);
        xassert(!isset($j->comment));
        xassert(!!$paper3->fetch_comments("commentId={$cid}"));

        // a real delete afterward still works (state was left clean)
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper3);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["delete"]);
        xassert(!$paper3->fetch_comments("commentId={$cid}"));

        // a dry-run of an invalid (empty) comment is not valid
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "", "dry_run" => 1], $paper3);
        xassert(!$j->ok);
        xassert_eqq($j->valid, false);

        MailChecker::clear();
    }

    /** @param list<object> $message_list
     * @return ?object */
    static private function find_warning($message_list) {
        foreach ($message_list as $mi) {
            if ($mi->status >= MessageSet::WARNING)
                return $mi;
        }
        return null;
    }

    /** @param list<object> $message_list
     * @param string $substr
     * @return bool */
    static private function has_message($message_list, $substr) {
        foreach ($message_list as $mi) {
            if (strpos($mi->message, $substr) !== false)
                return true;
        }
        return false;
    }

    /** Count the mails queued so far addressed to `$email`.
     * @param string $email
     * @return int */
    private function mail_count_to($email) {
        $u = $this->conf->checked_user_by_email($email);
        $n = 0;
        foreach (MailChecker::$preps as $prep) {
            if ($prep->has_recipient($u))
                ++$n;
        }
        return $n;
    }

    /** @return int */
    private function ncomments($pid) {
        return $this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=?", $pid);
    }

    // `dry_run=if_warning` saves only when the save produces no warnings.
    // Mentioning a user who cannot view the comment warns, so such a comment is
    // validated and reported, but not stored.
    function test_comment_dry_run_if_warning() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        // `viewrev=1` fixes mention visibility: mgbaker, a paper-1 reviewer, can
        // view a `rev` comment; mjh, a PC member conflicted with paper 1, cannot
        xassert_eqq($this->conf->setting("viewrev"), null);
        $this->conf->save_refresh_setting("viewrev", 1);
        MailChecker::clear();
        $before = $this->ncomments(1);

        // a mention the mentionee cannot see: valid, warned, and not saved
        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "Hello @Mark Handley", "visibility" => "rev",
             "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->dry_run ?? false, true);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["new", "text", "visibility"]);
        xassert(!isset($j->comment));
        $mi = self::find_warning($j->message_list ?? []);
        xassert(!!$mi);
        $mi && xassert_str_contains($mi->message, "cannot see");
        xassert_eqq($this->ncomments(1), $before);

        // the same request without `dry_run` saves: only the warning held it back
        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "Hello @Mark Handley", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        xassert(!($j->dry_run ?? false));
        xassert_eqq($j->valid, true);
        xassert_eqq($this->ncomments(1), $before + 1);
        $cid = (int) $j->comment->cid;

        // a mention the mentionee can see does not warn, so `if_warning` commits
        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "Hello @Mary Baker", "visibility" => "rev",
             "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert(!($j->dry_run ?? false));
        xassert_eqq($j->valid, true);
        xassert_eqq(self::find_warning($j->message_list ?? []), null);
        xassert(isset($j->comment));
        xassert_eqq($this->ncomments(1), $before + 2);
        $cid2 = (int) $j->comment->cid;

        // a comment with no mentions commits too
        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "No mentions here", "visibility" => "rev",
             "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert(!($j->dry_run ?? false));
        xassert(isset($j->comment));
        $cid3 = (int) $j->comment->cid;

        // editing an existing comment to add an unviewable mention is withheld,
        // and the stored comment keeps its original text
        $j = call_api("=comment", $this->u_chair,
            ["c" => (string) $cid3, "text" => "No mentions here @Mark Handley",
             "visibility" => "rev", "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->dry_run ?? false, true);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["text"]);
        xassert(!isset($j->comment));
        $cmt = $paper1->fetch_comments("commentId={$cid3}")[0];
        xassert_eqq($cmt->unparse_json($this->u_chair)->text, "No mentions here");

        // `notify=off` means no mention would have been notified anyway, so an
        // unviewable mention is not a warning and the comment commits
        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "Silent @Mark Handley", "visibility" => "rev",
             "notify" => "off", "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert(!($j->dry_run ?? false));
        xassert_eqq(self::find_warning($j->message_list ?? []), null);
        xassert(isset($j->comment));
        $cid4 = (int) $j->comment->cid;

        // a draft response notifies no one, so an unviewable mention in one is
        // not a warning either
        $j = call_api("=comment", $this->u_chair,
            ["response" => "1", "text" => "Draft @Mark Handley", "draft" => 1,
             "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert(!($j->dry_run ?? false));
        xassert_eqq(self::find_warning($j->message_list ?? []), null);
        xassert(isset($j->comment));
        $cid5 = (int) $j->comment->cid;

        // an error is not a withheld dry run: `valid` is false and `dry_run` unset
        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "", "dry_run" => "if_warning"], $paper1);
        xassert(!$j->ok);
        xassert_eqq($j->valid, false);
        xassert(!($j->dry_run ?? false));

        foreach ([$cid, $cid2, $cid3, $cid4, $cid5] as $c) {
            $j = call_api("=comment", $this->u_chair, ["c" => (string) $c, "delete" => 1], $paper1);
            xassert($j->ok);
        }
        xassert_eqq($this->ncomments(1), $before);

        $this->conf->save_refresh_setting("viewrev", null);
        MailChecker::clear();
    }

    // The mention warning must not become an oracle for facts the commenter
    // cannot otherwise learn. A conflicted PC member cannot see any comment on
    // the submission, so warning about them would tell any PC member whether an
    // arbitrary other PC member is conflicted -- which `sub_pcconfvis` hides.
    // Such a mention is therefore reported exactly like a mention that was
    // really notified, and the save proceeds.
    function test_comment_mention_conflict_not_an_oracle() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);
        xassert_eqq($this->conf->setting("viewrev"), null);
        $pccv0 = $this->conf->setting("sub_pcconfvis");
        // `viewrev=always` makes mention visibility depend on conflict alone
        $this->conf->save_refresh_setting("viewrev", Conf::VIEWREV_ALWAYS);
        MailChecker::clear();
        $before = $this->ncomments(1);

        $mjh = $this->conf->checked_user_by_email("mjh@isi.edu");
        xassert($paper1->has_conflict($mjh));
        $diot = $this->conf->checked_user_by_email("christophe.diot@sophia.inria.fr");
        xassert(!$paper1->has_conflict($diot));

        // hide PC conflicts, so mgbaker may not learn that mjh is conflicted
        $this->conf->save_refresh_setting("sub_pcconfvis", 1);
        $mgbaker = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        xassert(!$mgbaker->can_view_conflicts($paper1));
        xassert(!$mjh->can_view_comment($paper1, new CommentInfo($paper1)));

        // the unviewable mention and the viewable one are indistinguishable:
        // both commit under `if_warning`, neither warns, both are reported
        $cids = [];
        foreach (["@Mark Handley", "@Christophe Diot"] as $mention) {
            $j = call_api("=comment", $mgbaker,
                ["c" => "new", "text" => "Hello {$mention}", "visibility" => "rev",
                 "dry_run" => "if_warning"], $paper1);
            xassert($j->ok);
            xassert(!($j->dry_run ?? false));
            xassert_eqq(self::find_warning($j->message_list ?? []), null);
            xassert(isset($j->comment));
            xassert(self::has_message($j->message_list ?? [], "Mentioned user"));
            $cids[] = (int) $j->comment->cid;
        }
        xassert_eqq($this->ncomments(1), $before + 2);

        // only the mention that could see the comment was actually notified
        xassert_eqq($this->mail_count_to("mjh@isi.edu"), 0);
        xassert_eqq($this->mail_count_to("christophe.diot@sophia.inria.fr"), 1);

        // where the commenter may see conflicts, the warning is allowed, and
        // `if_warning` withholds the save as usual
        $this->conf->save_refresh_setting("sub_pcconfvis", 2);
        $mgbaker = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        xassert($mgbaker->can_view_conflicts($paper1));
        $j = call_api("=comment", $mgbaker,
            ["c" => "new", "text" => "Hello @Mark Handley", "visibility" => "rev",
             "dry_run" => "if_warning"], $paper1);
        xassert($j->ok);
        xassert_eqq($j->dry_run ?? false, true);
        $mi = self::find_warning($j->message_list ?? []);
        xassert(!!$mi);
        $mi && xassert_str_contains($mi->message, "cannot see");
        xassert(!isset($j->comment));
        xassert_eqq($this->ncomments(1), $before + 2);

        foreach ($cids as $c) {
            $j = call_api("=comment", $mgbaker, ["c" => (string) $c, "delete" => 1], $paper1);
            xassert($j->ok);
        }
        xassert_eqq($this->ncomments(1), $before);

        $this->conf->save_refresh_setting("viewrev", null);
        $this->conf->save_refresh_setting("sub_pcconfvis", $pccv0);
        MailChecker::clear();
    }

    // A mention typed anonymously is echoed back anonymously, even when the
    // commenter could resolve the identity themselves: the confirmation repeats
    // the phrase the commenter used rather than resolving it for them.
    function test_comment_mention_pseudonym_echo() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);
        xassert_eqq($this->conf->setting("viewrev"), null);
        $this->conf->save_refresh_setting("viewrev", Conf::VIEWREV_ALWAYS);
        MailChecker::clear();
        $before = $this->ncomments(1);

        $rrow = $paper1->review_by_user($this->u_mgbaker);
        xassert(!!$rrow && $rrow->reviewOrdinal > 0);
        $pseudonym = "Reviewer " . unparse_latin_ordinal($rrow->reviewOrdinal);
        // the chair can see that {$pseudonym} is mgbaker, but asked anonymously
        xassert($this->u_chair->can_view_review_identity($paper1, $rrow));

        $j = call_api("=comment", $this->u_chair,
            ["c" => "new", "text" => "Hello @{$pseudonym}", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        xassert(isset($j->comment));
        $cid = (int) $j->comment->cid;
        xassert(self::has_message($j->message_list ?? [], $pseudonym));
        xassert(!self::has_message($j->message_list ?? [], "Baker"));

        // mgbaker is both the mentionee and a paper-1 reviewer, but is notified
        // just once
        xassert_eqq($this->mail_count_to("mgbaker@cs.stanford.edu"), 1);

        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper1);
        xassert($j->ok);
        xassert_eqq($this->ncomments(1), $before);

        $this->conf->save_refresh_setting("viewrev", null);
        MailChecker::clear();
    }

    // `if_unmodified_since` guards an edit against a concurrent change. A stale
    // (or `0`) precondition rejects the edit as a `conflict`, keyed to the
    // `if_unmodified_since` field, and returns the server's current version.
    function test_comment_if_unmodified_since() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "IUS body", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $mod = $j->comment->modified_at;
        xassert(is_int($mod));

        // a stale precondition rejects the edit as a conflict
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "IUS changed", "visibility" => "rev", "if_unmodified_since" => $mod - 1], $paper3);
        xassert(!$j->ok);
        xassert_eqq($j->conflict, true);
        xassert_eqq($j->valid, false);
        // the conflict still reports the diff the edit *would* have made
        xassert_eqq($j->change_list, ["text"]);
        $keyed = false;
        foreach ($j->message_list as $mi) {
            $keyed = $keyed || ($mi->field ?? null) === "if_unmodified_since";
        }
        xassert($keyed);
        // the comment was not changed; the response carries the server version
        xassert_eqq($j->comment->text, "IUS body");
        xassert_eqq(($paper3->fetch_comments("commentId={$cid}"))[0]->content(), "IUS body");

        // `if_unmodified_since=0` also rejects editing an existing comment
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "IUS zero", "visibility" => "rev", "if_unmodified_since" => 0], $paper3);
        xassert(!$j->ok);
        xassert_eqq($j->conflict, true);

        // a current precondition allows the edit
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "IUS ok", "visibility" => "rev", "if_unmodified_since" => $mod], $paper3);
        xassert($j->ok);
        xassert(!isset($j->conflict));
        xassert_eqq($j->comment->text, "IUS ok");

        MailChecker::clear();
    }

    // A comment can be uploaded as an `application/json` request body carrying a
    // comment object (the `unparse_json` round-trip shape).
    function test_comment_json_upload() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // create via JSON body
        $qreq = TestQreq::post_json(["text" => "JSON body", "visibility" => "rev", "topic" => "paper"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "JSON body");
        xassert_eqq($j->comment->visibility, "rev");
        xassert_eqq($j->comment->topic, "paper");
        $cid = (int) $j->comment->cid;

        // edit via JSON, addressing the comment by `cid`
        $qreq = TestQreq::post_json(["cid" => $cid, "text" => "JSON edited", "visibility" => "pc"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert_eqq($j->comment->text, "JSON edited");
        xassert_eqq($j->comment->visibility, "pc");
        xassert_eqq($j->change_list, ["text", "visibility"]);

        // a one-element array names one comment
        $qreq = TestQreq::post_json([["cid" => $cid, "text" => "JSON array", "visibility" => "pc"]]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "JSON array");

        // a multi-element array is rejected (bulk upload is TBD)
        $qreq = TestQreq::post_json([["text" => "a"], ["text" => "b"]]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);

        // a wrong `object` type is rejected, keyed to the `object` field
        $qreq = TestQreq::post_json(["object" => "paper", "text" => "nope"]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        xassert_eqq($jr->message_item(0)->field, "object");
        // `object: "comment"` is explicitly accepted
        $qreq = TestQreq::post_json(["object" => "comment", "text" => "yep", "visibility" => "rev", "topic" => "paper"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "yep");

        // a `pid` that disagrees with the request's paper is rejected
        $qreq = TestQreq::post_json(["cid" => $cid, "pid" => 4, "text" => "wrong paper"]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        xassert_eqq($jr->message_item(0)->field, "pid");
        // a matching `pid` is fine (and `id` is ignored, not a target)
        $qreq = TestQreq::post_json(["cid" => $cid, "pid" => 3, "id" => 99999, "text" => "right paper"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert_eqq($j->comment->text, "right paper");

        // a `cid` that disagrees with a request-set `c` is a conflict
        $qreq = TestQreq::post_json(["cid" => $cid, "text" => "mismatch"]);
        $qreq->c = (string) ($cid + 1);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        xassert_eqq($jr->message_item(0)->field, "cid");
        // a `cid` that agrees with `c` is fine
        $qreq = TestQreq::post_json(["cid" => $cid, "text" => "agrees"]);
        $qreq->c = (string) $cid;
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert_eqq($j->comment->text, "agrees");

        // round-trip: GET the comment JSON and re-POST it unchanged
        $j = call_api("comment", $this->u_chair, ["c" => (string) $cid], $paper3);
        xassert($j->ok);
        $qreq = TestQreq::post_json($j->comment);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->cid, $cid);
        xassert_eqq($j->comment->text, "agrees");
        xassert_eqq($j->change_list, []);

        // delete via JSON
        $qreq = TestQreq::post_json(["cid" => $cid, "delete" => true]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, ["delete"]);
        xassert(!$paper3->fetch_comments("commentId={$cid}"));

        MailChecker::clear();
    }

    function test_comment_json_absent_text() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // a new comment needs text
        $qreq = TestQreq::post_json(["visibility" => "rev", "topic" => "paper"]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->content["ok"], false);
        xassert_eqq($jr->message_item(0)->field, "text");

        // an edit without text keeps the existing text
        $qreq = TestQreq::post_json(["text" => "Keep this text", "visibility" => "rev", "topic" => "paper"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $qreq = TestQreq::post_json(["cid" => $cid, "visibility" => "pc"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "Keep this text");
        xassert_eqq($j->comment->visibility, "pc");
        xassert_eqq($j->change_list, ["visibility"]);
        xassert(!!$paper3->fetch_comments("commentId={$cid}"));

        // explicitly empty text still deletes
        $qreq = TestQreq::post_json(["cid" => $cid, "text" => ""]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->change_list, ["delete"]);
        xassert(!$paper3->fetch_comments("commentId={$cid}"));

        MailChecker::clear();
    }

    function test_comment_json_and_upload_conflict() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        // `json` and `upload` are alternative payload selectors; supplying both
        // is an error (the upload token need not even resolve)
        $qreq = TestQreq::post([
            "json" => json_encode(["text" => "nope", "visibility" => "rev", "topic" => "paper"]),
            "upload" => "hct_nonexistent"
        ]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        xassert_str_contains($jr->message_item(0)->message, "at most one of `json` and `upload`");
    }

    function test_comment_delete_method() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        // create a comment, then remove it with an HTTP DELETE
        $qreq = TestQreq::post_json(["text" => "delete me", "visibility" => "rev", "topic" => "paper"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        // dry-run delete reports the change without removing the comment
        $j = call_api("comment", $this->u_chair, TestQreq::delete(["p" => 3, "c" => (string) $cid, "dry_run" => 1]), $paper3);
        xassert($j->ok);
        xassert_eqq($j->dry_run, true);
        xassert_eqq($j->change_list, ["delete"]);
        xassert(!!$paper3->fetch_comments("commentId={$cid}"));

        // real delete
        $j = call_api("comment", $this->u_chair, TestQreq::delete(["p" => 3, "c" => (string) $cid]), $paper3);
        xassert($j->ok);
        xassert_eqq($j->valid, true);
        xassert_eqq($j->change_list, ["delete"]);
        xassert(!$paper3->fetch_comments("commentId={$cid}"));

        // deleting again → not found
        $jr = call_api_result("comment", $this->u_chair, TestQreq::delete(["p" => 3, "c" => (string) $cid]), $paper3);
        xassert_eqq($jr->status, 404);

        // a DELETE with no `c` names no comment and does not create one
        $jr = call_api_result("comment", $this->u_chair, TestQreq::delete(["p" => 3]), $paper3);
        xassert_eqq($jr->status, 404);
    }

    // JSON `docs`: inline `content_base64`/`content` uploads, `docid` retains,
    // and an omitted `docs` key keeps the existing attachments.
    function test_comment_json_attachment() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        $qreq = TestQreq::post_json(["text" => "attach", "visibility" => "rev",
            "docs" => [["filename" => "inline.txt", "mimetype" => "text/plain",
                        "content_base64" => base64_encode("INLINE")]]]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $docid = $j->comment->docs[0]->docid;
        xassert(is_int($docid));

        $paper3->load_comments();
        $dset = $paper3->comment_by_id($cid)->attachments();
        xassert_eqq(count($dset), 1);
        xassert_eqq($dset->document_by_index(0)->content(), "INLINE");
        xassert_eqq($dset->document_by_index(0)->filename, "inline.txt");

        // omitting `docs` retains the existing attachment
        $qreq = TestQreq::post_json(["cid" => $cid, "text" => "attach 2", "visibility" => "rev"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $paper3->load_comments();
        xassert_eqq(count($paper3->comment_by_id($cid)->attachments()), 1);

        // an explicit list retains by `docid` and adds a new inline doc
        $qreq = TestQreq::post_json(["cid" => $cid, "text" => "attach 2", "visibility" => "rev",
            "docs" => [["docid" => $docid], ["filename" => "b.txt", "content" => "BBB"]]]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $paper3->load_comments();
        $contents = [];
        foreach ($paper3->comment_by_id($cid)->attachments() as $doc) {
            $contents[] = $doc->content();
        }
        xassert_eqq($contents, ["INLINE", "BBB"]);

        MailChecker::clear();
    }

    // Security: a JSON `docid` may retain only the *same comment's* attachments.
    // A docid belonging to another comment on the paper is not honored — this is
    // what stops a caller from pulling an attachment out of a comment they can't
    // view. (docids are enumerable; the scope is enforced per comment.)
    function test_comment_json_attachment_docid_scope() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // comment A owns an attachment
        $qreq = TestQreq::post_json(["text" => "A", "visibility" => "admin",
            "docs" => [["filename" => "secret.txt", "content" => "SECRET"]]]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cidA = (int) $j->comment->cid;
        $didA = $j->comment->docs[0]->docid;
        xassert(is_int($didA));

        // comment B starts with no attachments
        $qreq = TestQreq::post_json(["text" => "B", "visibility" => "admin"]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cidB = (int) $j->comment->cid;

        // editing B with A's docid is rejected; nothing is moved
        $qreq = TestQreq::post_json(["cid" => $cidB, "text" => "B", "visibility" => "admin",
            "docs" => [["docid" => $didA]]]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        $paper3->load_comments();
        xassert_eqq(count($paper3->comment_by_id($cidB)->attachments()), 0);
        xassert_eqq(count($paper3->comment_by_id($cidA)->attachments()), 1);

        // but B may retain its *own* attachment by docid
        $qreq = TestQreq::post_json(["cid" => $cidB, "text" => "B", "visibility" => "admin",
            "docs" => [["filename" => "b.txt", "content" => "BEE"]]]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $didB = $j->comment->docs[0]->docid;
        $qreq = TestQreq::post_json(["cid" => $cidB, "text" => "B2", "visibility" => "admin",
            "docs" => [["docid" => $didB]]]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $paper3->load_comments();
        $bset = $paper3->comment_by_id($cidB)->attachments();
        xassert_eqq(count($bset), 1);
        xassert_eqq($bset->document_by_index(0)->content(), "BEE");

        MailChecker::clear();
    }

    // A comment may list only so many attachments (like an attachments
    // field), and one request upload only so many new ones among all the
    // comments it saves; within those bounds each costs bounded work.
    function test_comment_many_attachments() {
        $orig_rev_open = $this->conf->setting("rev_open");
        $this->conf->save_refresh_setting("rev_open", 1);
        $psid0 = (int) $this->conf->fetch_ivalue("select coalesce(max(paperStorageId),0) from PaperStorage");
        $cids = []; // comments to delete
        try {
            $this->_test_comment_many_attachments($cids);
        } finally {
            $paper6 = $this->u_chair->checked_paper_by_id(6);
            foreach ($cids as $cid) {
                $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1], $paper6);
                xassert($j->ok);
            }
            // (nor leave their documents behind)
            $this->conf->qe("delete from PaperStorage where paperId=6 and documentType=? and paperStorageId>?", DTYPE_COMMENT, $psid0);
            $this->conf->save_refresh_setting("rev_open", $orig_rev_open);
            MailChecker::clear();
        }
    }

    /** @param list<int> &$cids */
    private function _test_comment_many_attachments(&$cids) {
        $paper6 = $this->u_mgbaker->checked_paper_by_id(6);
        $storage_count = function () {
            return (int) $this->conf->fetch_ivalue("select count(*) from PaperStorage where paperId=6");
        };
        $nps = $storage_count();
        $max = Attachments_PaperOption::MAX_PARSE_COUNT;
        $msg = "Too many attachments (at most {$max})";
        $reqmsg = "Too many attachments (at most {$max} new per request)";
        $make_docs = function ($pfx, $n) {
            $docs = [];
            for ($i = 0; $i !== $n; ++$i) {
                $docs[] = ["filename" => "{$pfx}{$i}.txt", "content" => "{$pfx}-{$i}"];
            }
            return $docs;
        };

        // one comment listing MAX+1, as JSON and as form: rejected, nothing
        // stored...
        $qreq = TestQreq::post_json(["text" => "too many", "visibility" => "rev", "docs" => $make_docs("d", $max + 1)]);
        $j = call_api("=comment", $this->u_mgbaker, $qreq, $paper6);
        xassert(!$j->ok);
        xassert_eqq($j->status_code, 400);
        xassert_str_contains(json_encode_db($j->message_list), $msg);
        $qreq = TestQreq::post(["text" => "too many", "visibility" => "rev"]);
        for ($i = 1; $i <= $max + 1; ++$i) {
            $qreq["attachment:{$i}"] = "new";
            $qreq->set_file_content("attachment:{$i}:file", "f-{$i}", "f{$i}.txt", "text/plain");
        }
        $j = call_api("=comment", $this->u_mgbaker, $qreq, $paper6);
        xassert(!$j->ok);
        xassert_eqq($j->status_code, 400);
        xassert_str_contains(json_encode_db($j->message_list), $msg);
        xassert_eqq($storage_count(), $nps);
        xassert(!$paper6->fetch_comments("comment='too many'"));

        // ...except from a site administrator as JSON (say for an import)
        xassert(!$this->u_mgbaker->privChair);
        xassert($this->u_chair->privChair);
        $qreq = TestQreq::post_json(["text" => "so many", "visibility" => "rev", "docs" => $make_docs("d", $max + 1)]);
        $j = call_api("=comment", $this->u_chair, $qreq, $this->u_chair->checked_paper_by_id(6));
        xassert($j->ok);
        xassert_eqq(count($j->comment->docs), $max + 1);
        $cids[] = $j->comment->cid;
        $nps += $max + 1;
        xassert_eqq($storage_count(), $nps);

        // two comments with $n attachments each, 2*$n > MAX, saved by two
        // requests can be fetched and posted back together: naming one’s
        // own attachments by `docid`, as that does, uploads nothing
        $n = intdiv($max * 3, 5);
        xassert($max < 2 * $n && $n + 1 <= $max);
        foreach ([1, 2] as $i) {
            $j = call_api("=comment", $this->u_mgbaker, TestQreq::post_json(["text" => "enn {$i}", "visibility" => "rev", "docs" => $make_docs("e{$i}x", $n)]), $paper6);
            xassert($j->ok);
            xassert_eqq(count($j->comment->docs), $n);
            $cids[] = $j->comment->cid;
        }
        $nps += 2 * $n;
        xassert_eqq($storage_count(), $nps);
        $j = call_api("comments", $this->u_mgbaker, ["p" => "6"], $this->u_mgbaker->checked_paper_by_id(6));
        xassert($j->ok);
        $cjs = [];
        foreach ($j->comments as $cj) {
            if (str_starts_with($cj->text ?? "", "enn ")) {
                xassert_eqq(count($cj->docs), $n);
                xassert(is_int($cj->docs[0]->docid));
                $cj->text .= "*";
                $cjs[] = $cj;
            }
        }
        xassert_eqq(count($cjs), 2);
        $j = call_api("=comments", $this->u_mgbaker, TestQreq::post_json($cjs));
        xassert($j->ok);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, true);
        xassert_eqq($j->comments[0]->text, "enn 1*");
        xassert_eqq(count($j->comments[0]->docs), $n);
        xassert_eqq($j->comments[1]->text, "enn 2*");
        xassert_eqq(count($j->comments[1]->docs), $n);
        xassert_eqq($storage_count(), $nps);

        // but one non-administrator request may upload at most MAX new
        // attachments among the comments it saves: here the second item
        // would pass that, so it fails (using up none of the allowance),
        // while the third, which keeps its $n by `docid` and adds one,
        // still fits
        $docs1 = [];
        foreach ($cjs[0]->docs as $dj) {
            $docs1[] = ["docid" => $dj->docid];
        }
        $docs1[] = ["filename" => "straw.txt", "content" => "straw"];
        $qreq = TestQreq::post_json([
            ["pid" => 6, "text" => "enn 3", "visibility" => "rev", "docs" => $make_docs("e3x", $n)],
            ["pid" => 6, "text" => "enn 4", "visibility" => "rev", "docs" => $make_docs("e4x", $n)],
            ["pid" => 6, "cid" => $cjs[0]->cid, "text" => "enn 1**", "docs" => $docs1]
        ]);
        $j = call_api("=comments", $this->u_mgbaker, $qreq);
        xassert($j->ok);
        xassert_eqq(count($j->status_list), 3);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, false);
        xassert_eqq($j->status_list[2]->valid, true);
        xassert_eqq(count($j->comments[0]->docs), $n);
        $cids[] = $j->comments[0]->cid;
        xassert_eqq($j->comments[1], null);
        xassert_eqq($j->comments[2]->text, "enn 1**");
        xassert_eqq(count($j->comments[2]->docs), $n + 1);
        xassert_eqq($j->comments[2]->docs[0]->docid, $cjs[0]->docs[0]->docid);
        $nerrors = 0;
        foreach ($j->message_list as $mi) {
            if ($mi->status >= 2) {
                ++$nerrors;
                xassert_eqq($mi->landmark, 1);
                xassert_eqq($mi->field, "docs");
                xassert_str_contains($mi->message, $reqmsg);
            }
        }
        xassert_eqq($nerrors, 1);
        $nps += $n + 1;
        xassert_eqq($storage_count(), $nps);
        $paper6->load_comments();
        xassert(!$paper6->fetch_comments("comment='enn 4'"));

        // - a comment that fails part way has used up only the uploads it
        //   attempted: here just the first, which has no content
        $docs5 = $make_docs("e5x", $n);
        array_unshift($docs5, ["filename" => "empty.txt"]);
        $qreq = TestQreq::post_json([
            ["pid" => 6, "text" => "enn 5", "visibility" => "rev", "docs" => $docs5],
            ["pid" => 6, "text" => "enn 6", "visibility" => "rev", "docs" => $make_docs("e6x", $n)]
        ]);
        $j = call_api("=comments", $this->u_mgbaker, $qreq);
        xassert($j->ok);
        xassert_eqq($j->status_list[0]->valid, false);
        xassert_eqq($j->status_list[1]->valid, true);
        xassert_str_contains(json_encode_db($j->message_list), "without any content");
        xassert_eqq(count($j->comments[1]->docs), $n);
        $cids[] = $j->comments[1]->cid;
        $nps += $n;
        xassert_eqq($storage_count(), $nps);

        // (a site administrator’s request may upload any number)
        $qreq = TestQreq::post_json([
            ["pid" => 6, "text" => "chair 1", "visibility" => "rev", "docs" => $make_docs("c1x", $n)],
            ["pid" => 6, "text" => "chair 2", "visibility" => "rev", "docs" => $make_docs("c2x", $n)]
        ]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, true);
        xassert_eqq(count($j->comments[0]->docs), $n);
        xassert_eqq(count($j->comments[1]->docs), $n);
        $cids[] = $j->comments[0]->cid;
        $cids[] = $j->comments[1]->cid;
        $nps += 2 * $n;
        xassert_eqq($storage_count(), $nps);

        // within the bounds, each listed attachment should cost a bounded
        // amount of work however many comment documents the submission has
        // stored (a few hundred on paper 6 by now, and each batch here adds
        // $n more): they are read to look for stored copies once per batch, not
        // once or twice per attachment (`db_rows_read` counts rows the
        // database reads, not time)
        $half = intdiv($n, 2);
        $rounds = 3;
        $nreads = [];
        for ($r = 0; $r < $rounds; ++$r) {
            $items = [];
            foreach ([0, 1] as $i) {
                $items[] = ["pid" => 6, "text" => "batch {$r}.{$i}", "visibility" => "rev", "docs" => $make_docs("r{$r}{$i}x", $half)];
            }
            $nr = db_rows_read($this->conf);
            $j = call_api("=comments", $this->u_mgbaker, TestQreq::post_json($items));
            $nreads[] = db_rows_read($this->conf) - $nr;
            xassert($j->ok);
            xassert_eqq(count($j->comments), 2);
            foreach ($j->comments as $i => $cj) {
                xassert_eqq($j->status_list[$i]->valid, true);
                xassert_eqq(count($cj->docs), $half);
                $cids[] = $cj->cid;
            }
        }
        $nps += $rounds * 2 * $half;
        xassert_eqq($storage_count(), $nps);
        // - the last batch started with `$grown` more stored rows, and
        //   document links, than the first; a batch passes over them a
        //   fixed few times (to index them, to reload the submission’s
        //   document list...), so allow it several more passes’ worth of
        //   reads -- where it used to pass over the stored rows once or
        //   twice per listed attachment
        $grown = ($rounds - 1) * 2 * $half;
        $passes = 10;
        xassert_lt($passes, $half);
        xassert_lt($nreads[$rounds - 1] - $nreads[0], $grown * $passes);
    }

    // Attachments with duplicate names get stable uniquified member names
    // end to end (the naming rule and its cost are pinned by
    // DocumentBasics::test_docset_unique_filenames).
    function test_comment_duplicate_attachment_names() {
        $orig_rev_open = $this->conf->setting("rev_open");
        $this->conf->save_refresh_setting("rev_open", 1);
        $paper6 = $this->u_mgbaker->checked_paper_by_id(6);

        $qreq = TestQreq::post_json(["text" => "figs", "visibility" => "rev",
            "docs" => [["filename" => "fig.txt", "content" => "F0"],
                       ["filename" => "fig (2).txt", "content" => "F1"],
                       ["filename" => "fig (2).txt", "content" => "F2"],
                       ["filename" => "fig.txt", "content" => "F3"]]]);
        $j = call_api("=comment", $this->u_mgbaker, $qreq, $paper6);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $ufns = [];
        foreach ($j->comment->docs as $dj) {
            $ufns[] = $dj->unique_filename ?? $dj->filename;
        }
        xassert_eqq($ufns, ["fig.txt", "fig (2).txt", "fig (3).txt", "fig (1).txt"]);
        $paper6 = $this->u_mgbaker->checked_paper_by_id(6);
        $dl = call_api_result("document", $this->u_mgbaker, ["p" => "6", "dt" => "comment-cx{$cid}", "attachment" => "fig (1).txt"], $paper6);
        xassert_eqq($dl->response_code(), 200);
        xassert_eqq($dl->header("ETag"), "\"" . $j->comment->docs[3]->hash . "\"");
        $dl = call_api_result("document", $this->u_mgbaker, ["p" => "6", "dt" => "comment-cx{$cid}", "attachment" => "fig (4).txt"], $paper6);
        xassert_eqq($dl->response_code(), 404);

        $docs = array_fill(0, 50, ["filename" => "same.txt", "content" => "SAME"]);
        $qreq = TestQreq::post_json(["text" => "many", "visibility" => "rev", "docs" => $docs], ["c" => (string) $cid]);
        $j = call_api("=comment", $this->u_mgbaker, $qreq, $paper6);
        xassert($j->ok);
        $paper6 = $this->u_mgbaker->checked_paper_by_id(6);
        $j = call_api("comments", $this->u_mgbaker, ["p" => "6"], $paper6);
        xassert($j->ok);
        $cj = null;
        foreach ($j->comments as $x) {
            if ((int) $x->cid === $cid) {
                $cj = $x;
            }
        }
        xassert($cj !== null);
        $docs = $cj ? $cj->docs : [];
        xassert_eqq(count($docs), 50);
        xassert_eqq($docs[0]->unique_filename ?? $docs[0]->filename ?? null, "same.txt");
        xassert_eqq($docs[49]->unique_filename ?? null, "same (49).txt");

        $j = call_api("=comment", $this->u_mgbaker, ["c" => (string) $cid, "delete" => 1], $paper6);
        xassert($j->ok);
        $this->conf->save_refresh_setting("rev_open", $orig_rev_open);
        MailChecker::clear();
    }

    // The comment object can be supplied in a `json` form field; a `content_file`
    // in `docs` then references an uploaded file field.
    function test_comment_json_form_field() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        $obj = ["text" => "form-json comment", "visibility" => "rev",
                "docs" => [["content_file" => "fig"]]];
        $qreq = new Qrequest("POST", ["json" => json_encode($obj)]);
        $qreq->approve_token();
        $qreq->set_file_content("fig", "FIGDATA", "fig.txt", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "form-json comment");
        $cid = (int) $j->comment->cid;

        $paper3->load_comments();
        $dset = $paper3->comment_by_id($cid)->attachments();
        xassert_eqq(count($dset), 1);
        xassert_eqq($dset->document_by_index(0)->content(), "FIGDATA");
        xassert_eqq($dset->document_by_index(0)->filename, "fig.txt");

        MailChecker::clear();
    }

    // A ZIP upload: `data.json` holds the comment object, and a `content_file`
    // in `docs` references another file in the archive.
    function test_comment_zip_upload() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $qreq = TestQreq::post_zip([
            "data.json" => ["text" => "zip comment", "visibility" => "rev",
                            "docs" => [["content_file" => "fig.txt"]]],
            "fig.txt" => "ZIPDATA"
        ]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "zip comment");
        $cid = (int) $j->comment->cid;

        $paper3->load_comments();
        $dset = $paper3->comment_by_id($cid)->attachments();
        xassert_eqq(count($dset), 1);
        xassert_eqq($dset->document_by_index(0)->content(), "ZIPDATA");
        xassert_eqq($dset->document_by_index(0)->filename, "fig.txt");

        MailChecker::clear();
    }

    // A `docs` entry whose `content_file` names a file absent from the ZIP is a
    // per-document error, folded into the item's messages (not a thrown
    // JsonCompletion that aborts the request).
    function test_comment_zip_missing_entry() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $qreq = TestQreq::post_zip([
            "data.json" => ["text" => "zip missing-entry probe", "visibility" => "rev",
                            "docs" => [["content_file" => "missing.txt"]]],
            "fig.txt" => "ZIPDATA"
        ]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        xassert(!$jr->content["ok"]);
        xassert_match($jr->message_item(0)->message, '/missing\.txt.*not found/i');
        // nothing was saved
        $paper3->load_comments();
        xassert(!$paper3->fetch_comments("comment like '%zip missing-entry probe%'"));

        MailChecker::clear();
    }

    // A `docs` entry whose declared `hash` disagrees with its content is a
    // per-document error, folded into the item's messages.
    function test_comment_json_hash_mismatch() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $qreq = TestQreq::post_json(["text" => "hash mismatch probe", "visibility" => "rev",
            "docs" => [["filename" => "x.txt", "mimetype" => "text/plain",
                        "content" => "GOODDATA", "hash" => str_repeat("0", 64)]]]);
        $jr = call_api_result("=comment", $this->u_chair, $qreq, $paper3);
        xassert_eqq($jr->status, 400);
        xassert(!$jr->content["ok"]);
        xassert_match($jr->message_item(0)->message, '/did not match the provided hash/i');
        // nothing was saved
        $paper3->load_comments();
        xassert(!$paper3->fetch_comments("comment like '%hash mismatch probe%'"));

        MailChecker::clear();
    }

    // An `upload` capability pointing at a previously-uploaded JSON file.
    function test_comment_upload_capability() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $old_docstore = $this->conf->opt("docstore");
        $tmpdir = tempdir();
        $this->conf->set_opt("docstore", "{$tmpdir}%h%x");
        $this->conf->refresh_settings();
        xassert(!!$this->conf->docstore());

        // upload a JSON comment object as a file, in one shot
        $json = json_encode(["text" => "capability comment", "visibility" => "rev"]);
        $qreq = (new Qrequest("POST", [
                "start" => 1, "temp" => 1, "size" => strlen($json),
                "filename" => "c.json", "mimetype" => "application/json",
                "offset" => 0, "finish" => 1
            ]))->approve_token()->set_file_content("blob", $json);
        $j = call_api("=upload", $this->u_chair, $qreq, null);
        xassert_eqq($j->ok, true);
        $token = $j->token;
        xassert(is_string($token));

        // POST /comment referencing the uploaded JSON via `upload`
        $qreq = new Qrequest("POST", ["upload" => $token]);
        $qreq->approve_token();
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        xassert_eqq($j->comment->text, "capability comment");

        $this->conf->set_opt("docstore", $old_docstore);
        $this->conf->refresh_settings();
        MailChecker::clear();
    }

    // Saving and deleting a comment while acting through a review token: the
    // comment is attributed to the (anonymous) review owner, and — because
    // anonymous actors are suppressed from the activity log — neither the save
    // nor the delete generates an ActionLog row. Pins the review_token branch
    // in Comment_API::finish_post.
    function test_review_token_acting_path() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // create a fresh anonymous review and grab *its* token
        xassert_assign($this->u_chair, "paper,action,user\n3,review,new-anonymous");
        $token = $this->conf->fetch_ivalue("select reviewToken from PaperReview where paperId=3 and reviewToken!=0 order by reviewId desc limit 1");
        xassert(!!$token);
        $paper3->load_reviews();
        $rrow = $paper3->review_by_token($token);
        xassert(!!$rrow);
        $anon = $this->conf->user_by_id($rrow->contactId);
        xassert($anon->is_anonymous_user());

        // count activity-log rows naming this specific comment, by paperId and
        // the "Comment NNN " prefix (NNN = the commentId)
        $cmt_log_count = function ($cid) use ($paper3) {
            return $this->conf->fetch_ivalue("select count(*) from ActionLog where paperId=? and action like ?",
                $paper3->paperId, "Comment {$cid} %");
        };

        // hold the token, then save a comment through it
        $this->u_chair->change_review_token($token, true);
        $enc = encode_token($token);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Via token", "visibility" => "rev", "review_token" => $enc], $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        // comment is owned by the anonymous review owner, not the token holder
        $cmt = $paper3->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt);
        xassert_eqq($cmt->contactId, $rrow->contactId);
        xassert_neqq($cmt->contactId, $this->u_chair->contactId);

        // anonymous actor => no log row naming this comment for the save
        xassert_eqq($cmt_log_count($cid), 0);

        // delete through the token; still no log row for this comment
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "delete" => 1, "review_token" => $enc], $paper3);
        xassert($j->ok);
        xassert(!$paper3->fetch_comments("commentId={$cid}"));
        xassert_eqq($cmt_log_count($cid), 0);

        $this->u_chair->change_review_token($token, false);
        MailChecker::clear();
    }

    // The review-token acting path through a JSON-body request. Pins the two
    // `review_token` sources unique to `run_post_single_json`: the token carried
    // *inside* the comment object (read by `req_from_json`), and the token on the
    // query string (the `$qreq->review_token` fallback). Both must attribute the
    // comment to the anonymous review owner, exactly as the form path does.
    function test_review_token_json_path() {
        $paper3 = $this->conf->checked_paper_by_id(3);

        // fresh anonymous review + its token
        xassert_assign($this->u_chair, "paper,action,user\n3,review,new-anonymous");
        $token = $this->conf->fetch_ivalue("select reviewToken from PaperReview where paperId=3 and reviewToken!=0 order by reviewId desc limit 1");
        xassert(!!$token);
        $paper3->load_reviews();
        $rrow = $paper3->review_by_token($token);
        xassert(!!$rrow);
        $enc = encode_token($token);

        $this->u_chair->change_review_token($token, true);

        // (1) token inside the JSON object
        $qreq = TestQreq::post_json(["text" => "JSON via in-object token",
            "visibility" => "rev", "review_token" => $enc]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cid1 = (int) $j->comment->cid;
        $cmt1 = $paper3->fetch_comments("commentId={$cid1}")[0];
        xassert(!!$cmt1);
        xassert_eqq($cmt1->contactId, $rrow->contactId);
        xassert_neqq($cmt1->contactId, $this->u_chair->contactId);

        // (2) token on the query string; the object omits it, so the
        // `$qreq->review_token` fallback supplies it
        $qreq = TestQreq::post_json(["text" => "JSON via query-string token",
            "visibility" => "rev"], ["review_token" => $enc]);
        $j = call_api("=comment", $this->u_chair, $qreq, $paper3);
        xassert($j->ok);
        $cid2 = (int) $j->comment->cid;
        xassert_neqq($cid2, $cid1);
        $cmt2 = $paper3->fetch_comments("commentId={$cid2}")[0];
        xassert(!!$cmt2);
        xassert_eqq($cmt2->contactId, $rrow->contactId);
        xassert_neqq($cmt2->contactId, $this->u_chair->contactId);

        $this->u_chair->change_review_token($token, false);
        MailChecker::clear();
    }

    // Creating, editing, and deleting a comment while acting through a
    // not-logged-in review-accept capability link. This is the
    // acting-user != commenter path: CommentStatus resolves the account-less
    // acting user (who carries the @ra capability) to the review owner, the
    // comment is attributed to that reviewer, and the
    // activity log records the link actor (contactId 0, trueContactId -1 "via
    // link") with that reviewer as destContactId.
    function test_review_capability_acting_path() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $orig_rev_open = $this->conf->setting("rev_open");
        $this->conf->save_refresh_setting("rev_open", 1);

        // a real reviewer with a submitted review (so they may comment)
        xassert_assign($this->u_chair, "paper,action,user\n3,review,external@_.com");
        $reviewer = $this->conf->checked_user_by_email("external@_.com");
        $tf = new ReviewValues($reviewer);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "S", "comaut" => "C"]));
        xassert($tf->check_and_save($paper3));

        // not-logged-in user holding the review-accept capability
        $ucap = Contact::make($this->conf);
        $ucap->set_capability("@ra{$paper3->paperId}", $reviewer->contactId);
        xassert(!$ucap->contactId);
        xassert(!$ucap->is_anonymous_user());

        $latest_log = function ($cid) use ($paper3) {
            return Dbl::fetch_first_object($this->conf->dblink,
                "select contactId, destContactId, trueContactId, action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
                $paper3->paperId, "Comment {$cid} %");
        };
        // the link actor logs as contactId 0, dest = resolved reviewer, true -1
        $check_actor = function ($row) use ($reviewer) {
            xassert(!!$row);
            xassert_eqq((int) $row->contactId, 0);                       // not logged in
            xassert_eqq((int) $row->destContactId, $reviewer->contactId); // resolved review owner
            xassert_eqq((int) $row->trueContactId, -1);                  // "via link"
        };

        // create a brand-new comment via the capability link
        $j = call_api("=comment", $ucap, ["c" => "new", "text" => "Created via link", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        // attributed to the resolved reviewer, not the account-less link actor
        $cmt = $paper3->fetch_comments("commentId={$cid}")[0];
        xassert(!!$cmt);
        xassert_eqq($cmt->contactId, $reviewer->contactId);
        $row = $latest_log($cid);
        $check_actor($row);
        xassert(str_starts_with($row->action, "Comment {$cid} "));

        // edit via the capability link
        $j = call_api("=comment", $ucap, ["c" => (string) $cid, "text" => "Edited via link", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        $row = $latest_log($cid);
        $check_actor($row);
        xassert(str_starts_with($row->action, "Comment {$cid} edited"));

        // delete via the capability link
        $j = call_api("=comment", $ucap, ["c" => (string) $cid, "delete" => 1], $paper3);
        xassert($j->ok);
        xassert(!$paper3->fetch_comments("commentId={$cid}"));
        $row = $latest_log($cid);
        $check_actor($row);
        xassert_eqq($row->action, "Comment {$cid} deleted");

        $this->conf->save_refresh_setting("rev_open", $orig_rev_open);
        MailChecker::clear();
    }

    // CommentStatus prepare → abort stages changes in memory but writes nothing
    // and rolls the comment back (the dry-run primitive).
    function test_commentstatus_abort() {
        $paper3 = $this->conf->checked_paper_by_id(3);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Abort original", "visibility" => "rev"], $paper3);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $crow = $paper3->fetch_comments("commentId={$cid}")[0];
        xassert_eqq($crow->raw_content(), "Abort original");

        $cs = new CommentStatus($this->u_chair);
        $req = ["visibility" => "rev", "topic" => "rev", "submit" => false,
                "blind" => false, "text" => "Abort edited", "tags" => null, "docs" => []];
        xassert($cs->prepare_save($crow, $req));
        // staged in memory, not yet committed
        xassert($crow->prop_changed());
        xassert_eqq($crow->raw_content(), "Abort edited");

        $cs->abort_save();
        // rolled back in memory
        xassert(!$crow->prop_changed());
        xassert_eqq($crow->raw_content(), "Abort original");

        // database untouched
        $fresh = $paper3->fetch_comments("commentId={$cid}")[0];
        xassert_eqq($fresh->raw_content(), "Abort original");

        MailChecker::clear();
    }

    // Attaching a file, dropping one, and deleting a comment that holds one
    // are all document writes, and a token scoped to comments alone does none
    // of them. Editing a comment's text carries its attachments through, which
    // is not a write.
    function test_comment_attachments_need_document_scope() {
        $fresh = function () {
            return $this->conf->checked_paper_by_id(1);
        };
        $post = function ($args, $file = null) use ($fresh) {
            $qreq = new Qrequest("POST", $args);
            $qreq->approve_token();
            if ($file) {
                $qreq->set_file_content("attachment:1:file", $file, "note.txt", "text/plain");
            }
            return call_api("=comment", $this->u_chair, $qreq, $fresh());
        };

        $j = $post(["c" => "new", "text" => "Holds a file", "attachment:1" => "new"], "Body");
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $docid = $fresh()->fetch_comments("commentId={$cid}")[0]
            ->attachments()->as_list()[0]->paperStorageId;

        $this->u_chair->set_scope("comment:write");

        // uploading needs document scope
        $j = $post(["c" => "new", "text" => "Another file", "attachment:1" => "new"], "More");
        xassert(!$j->ok);
        xassert_str_contains($j->message_list[0]->message ?? "", "document:write");

        // so does dropping one (a POST that says nothing about attachments
        // carries them, so the drop has to be explicit, as the form makes it)
        $j = $post(["c" => $cid, "text" => "Holds a file",
                    "attachment:1" => "{$docid}", "attachment:1:delete" => 1]);
        xassert(!$j->ok);
        xassert_str_contains($j->message_list[0]->message ?? "", "document:write");

        // and so does deleting the comment that holds it
        $j = $post(["c" => $cid, "delete" => 1]);
        xassert(!$j->ok);
        xassert_str_contains($j->message_list[0]->message ?? "", "document:write");

        // editing the text does not: the attachments come through unchanged
        $j = $post(["c" => $cid, "text" => "Still holds it",
                    "attachment:1" => "{$docid}"]);
        xassert($j->ok, $j->message_list[0]->message ?? "");
        $this->u_chair->set_scope();

        $crow = $fresh()->fetch_comments("commentId={$cid}")[0];
        xassert_eqq($crow->raw_content(), "Still holds it");
        xassert_eqq(count($crow->attachments()), 1);

        $this->conf->qe("delete from PaperComment where paperId=1");
        MailChecker::clear();
    }

    // Administrator privilege over comments -- editing or deleting someone
    // else's comment, writing the authors' response, commenting while
    // commenting is closed or on a withdrawn paper -- requires `comment:admin`
    // scope. A chair's `comment:write` or `write` token gets none of it, but
    // still writes the chair's own comments.
    function test_comment_admin_needs_admin_scope() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $orig_rev_open = $this->conf->setting("rev_open");
        $this->conf->save_refresh_setting("rev_open", 1);
        xassert(!$this->conf->setting("cmt_always"));
        xassert(!$paper1->has_author($this->u_chair));

        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Baker’s", "visibility" => "pc"], $paper1);
        xassert($j->ok);
        $cid = (string) $j->comment->cid;

        foreach (["comment:write", "write"] as $scope) {
            $this->u_chair->set_scope($scope);
            foreach ([["c" => $cid, "text" => "Chair’s"],
                      ["c" => $cid, "delete" => 1],
                      ["response" => "1", "text" => "Chair’s", "dry_run" => 1]] as $args) {
                $j = call_api("=comment", $this->u_chair, $args, $paper1);
                xassert(!$j->ok);
                xassert_str_contains($j->message_list[0]->message ?? "", "comment:admin");
            }
        }
        $crows = $paper1->fetch_comments("commentId={$cid}");
        xassert_eqq($crows ? $crows[0]->raw_content() : null, "Baker’s");

        // a user `comment:admin` wouldn’t help is not told to get it
        $user_estrin = $this->conf->checked_user_by_email("estrin@usc.edu");
        xassert(!$user_estrin->allow_admin($paper1));
        $user_estrin->set_scope("comment:write");
        $j = call_api("=comment", $user_estrin, ["c" => $cid, "text" => "Estrin’s"], $paper1);
        xassert(!$j->ok);
        xassert(strpos($j->message_list[0]->message ?? "", "comment:admin") === false);
        $user_estrin->set_scope();

        // the chair’s own comments need only `comment:write`...
        $this->u_chair->set_scope("comment:write");
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Mine"], $paper1);
        xassert($j->ok);
        $mycid = (string) $j->comment->cid;
        $j = call_api("=comment", $this->u_chair, ["c" => $mycid, "text" => "Still mine"], $paper1);
        xassert($j->ok);

        // ...on a submitted paper, while commenting is open
        xassert_assign($this->conf->root_user(), "paper,action,notify\n3,withdraw,no\n");
        $paper3 = $this->conf->checked_paper_by_id(3);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Withdrawn", "dry_run" => 1], $paper3);
        xassert(!$j->ok);
        xassert_str_contains($j->message_list[0]->message ?? "", "comment:admin");
        $this->conf->save_refresh_setting("rev_open", null);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Late", "dry_run" => 1], $paper1);
        xassert(!$j->ok);
        xassert_str_contains($j->message_list[0]->message ?? "", "comment:admin");

        // `comment:admin` allows all of it
        $this->u_chair->set_scope("comment:admin");
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Withdrawn", "dry_run" => 1], $paper3);
        xassert($j->ok);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Late", "dry_run" => 1], $paper1);
        xassert($j->ok);
        $j = call_api("=comment", $this->u_chair, ["response" => "1", "text" => "Chair’s", "dry_run" => 1], $paper1);
        xassert($j->ok);
        $j = call_api("=comment", $this->u_chair, ["c" => $cid, "text" => "Chair’s"], $paper1);
        xassert($j->ok);
        $crows = $paper1->fetch_comments("commentId={$cid}");
        xassert_eqq($crows ? $crows[0]->raw_content() : null, "Chair’s");
        xassert_eqq($crows ? $crows[0]->contactId : null, $this->u_mgbaker->contactId);
        $j = call_api("=comment", $this->u_chair, ["c" => $cid, "delete" => 1], $paper1);
        xassert($j->ok);
        xassert_eqq($paper1->fetch_comments("commentId={$cid}"), []);
        $this->u_chair->set_scope();

        xassert_assign($this->conf->root_user(), "paper,action\n3,revive\n");
        $this->conf->save_refresh_setting("rev_open", $orig_rev_open);
        $this->conf->qe("delete from PaperComment where paperId=1");
        MailChecker::clear();
    }

    // An author's attachment is how the paper itself reaches reviewers, so a
    // response or author comment answers to the submission PDF's permission as
    // well as to document scope. A reviewer's attachment does not: that file is
    // the reviewer's, and no policy about distributing the submission covers it.
    function test_response_attachments_follow_submission_pdf_permission() {
        $conf = $this->conf;
        $conf->qe("delete from PaperComment where paperId=1");

        // this test states its own preconditions rather than inheriting them
        // from class order: reviewing open, mgbaker's review submitted, and
        // comments visible to the PC at all
        $old_revopen = $conf->setting("rev_open");
        $old_viewrev = $conf->setting("viewrev");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("viewrev", Conf::VIEWREV_ALWAYS);
        $this->ensure_paper1_review($conf->checked_paper_by_id(1));
        $attach = function ($user, $args, $name) {
            $conf = $this->conf;
            $qreq = new Qrequest("POST", $args + ["attachment:1" => "new"]);
            $qreq->approve_token();
            $qreq->set_file_content("attachment:1:file", "Body", $name, "text/plain");
            $j = call_api("=comment", $user, $qreq, $conf->checked_paper_by_id(1));
            xassert($j->ok, $j->message_list[0]->message ?? "");
            return (int) $j->comment->cid;
        };
        // what the rule keys on is the comment's class, not who typed it
        $rrd = $conf->response_round_list()[0];
        $rcid = $attach($this->u_chair,
            ["response" => $rrd->name, "text" => "Our revision"], "resp.txt");
        $ccid = $attach($this->u_chair,
            ["c" => "new", "text" => "Reviewer notes", "visibility" => "au"], "rev.txt");

        $fetch = function ($user, $cid, $name) {
            $dr = new DocumentRequest(["p" => 1, "dt" => "comment-cx{$cid}",
                                       "attachment" => $name], $user);
            return $dr->document();
        };

        // an assigned reviewer may open the submission, so both come through,
        // and a track that withholds submission PDFs does not reach them: the
        // reviewer branch of `can_view_paper` answers before any track does
        $conf->save_refresh_setting("tracks", 1, ["_" => ["viewpdf" => "+none"]]);
        $prow = $conf->checked_paper_by_id(1);
        xassert($this->u_mgbaker->can_view_paper($prow, true));
        xassert_neqq($fetch($this->u_mgbaker, $rcid, "resp.txt"), null);
        xassert_neqq($fetch($this->u_mgbaker, $ccid, "rev.txt"), null);
        xassert_search($this->u_chair, "1 has:response-attachment", "1");
        xassert_search($this->u_mgbaker, "1 has:response-attachment", "1");

        // the population the rule binds is the PC member who may read the
        // discussion but not open the paper. Only a conference whose comments
        // are wider than its PDF permission has one.
        $prow = $conf->checked_paper_by_id(1);
        $u = null;
        foreach ($conf->pc_members() as $xu) {
            if ($xu->can_view_comment($prow, $prow->fetch_comments("commentId={$rcid}")[0])
                && !$xu->can_view_paper($prow, true)) {
                $u = $xu;
                break;
            }
        }
        xassert_neqq($u, null);
        if ($u) {
            // the author's attachment goes with the paper; the other stays
            xassert_eqq($fetch($u, $rcid, "resp.txt"), null);
            xassert_neqq($fetch($u, $ccid, "rev.txt"), null);
            // and it is not merely unfetchable: the comment does not say it is
            // there, so nothing offers a link that would refuse
            $rcj = $prow->fetch_comments("commentId={$rcid}")[0]->unparse_json($u);
            $ccj = $prow->fetch_comments("commentId={$ccid}")[0]->unparse_json($u);
            xassert_eqq($rcj->docs ?? null, null);
            xassert_eqq(count($ccj->docs ?? []), 1);
            xassert_search($u, "1 has:response-attachment", "");
            xassert_search($u, "1 NOT has:response-attachment", "1");
        }
        $conf->save_refresh_setting("tracks", null);
        $prow = $conf->checked_paper_by_id(1);
        if ($u) {
            // and with the track gone it comes through
            xassert($u->can_view_paper($prow, true));
            xassert_neqq($fetch($u, $rcid, "resp.txt"), null);
        }
        $conf->save_refresh_setting("viewrev", $old_viewrev);
        $conf->save_refresh_setting("rev_open", $old_revopen);

        // document scope covers both, whoever wrote them
        $this->u_mgbaker->set_scope("comment:read");
        xassert_search($this->u_mgbaker, "1 has:response-attachment", "");
        xassert_eqq($fetch($this->u_mgbaker, $rcid, "resp.txt"), null);
        xassert_eqq($fetch($this->u_mgbaker, $ccid, "rev.txt"), null);
        $this->u_mgbaker->set_scope();
        xassert_neqq($fetch($this->u_mgbaker, $ccid, "rev.txt"), null);

        $conf->qe("delete from PaperComment where paperId=1");
        MailChecker::clear();
    }

    // `unparse_text` is the mail rendering. A response longer than its round's
    function test_response_attachment_upload_control() {
        $conf = $this->conf;
        $old_active = $conf->setting("resp_active");
        $old_responses = $conf->setting_data("responses");
        $old_docstore = $conf->opt("docstore");
        $tmpdir = tempdir();
        $test_rounds = json_decode($old_responses ?: "[{}]", true);
        $round_index = count($test_rounds);
        $test_rounds[] = ["name" => "AttachmentTest", "open" => Conf::$now - 1];
        $test_rounds[] = ["name" => "AttachmentTest-Open", "open" => Conf::$now - 1];
        $test_cids = [];
        $conf->save_refresh_setting("resp_active", 1);
        $conf->set_opt("docstore", "{$tmpdir}%h%x");
        $conf->save_refresh_setting("responses", 1, json_encode($test_rounds));
        $conf->refresh_settings();
        try {
            $pid = 1;
            $author = $this->u_floyd;
            $chair = $this->u_chair;
            $paper = function () use ($conf, $pid) {
                return $conf->checked_paper_by_id($pid);
            };
            $post = function ($user, $qreq) use ($paper) {
                return call_api("=comment", $user, $qreq, $paper());
            };
            $upload = function ($content, $name, $mimetype) use ($chair) {
                $qreq = (new Qrequest("POST", [
                    "start" => 1, "temp" => 1, "size" => strlen($content),
                    "filename" => $name, "mimetype" => $mimetype,
                    "offset" => 0, "finish" => 1
                ]))->approve_token()->set_file_content("blob", $content);
                $j = call_api("=upload", $chair, $qreq, null);
                xassert($j->ok, $j->message_list[0]->message ?? "");
                return $j->token;
            };

            $j = $post($author, TestQreq::post_json([
                "response" => "AttachmentTest", "text" => "Original", "draft" => true,
                "docs" => [
                    ["filename" => "first.txt", "content" => "First"],
                    ["filename" => "second.txt", "content" => "Second"]
                ]
            ]));
            xassert($j->ok, $j->message_list[0]->message ?? "");
            $cid = $j->comment->cid;
            $test_cids[] = $cid;
            [$did1, $did2] = array_column($j->comment->docs, "docid");

            $test_rounds[$round_index]["allow_attachments"] = false;
            $conf->save_refresh_setting("responses", 1, json_encode($test_rounds));
            xassert_search($chair, "1 has:response-attachment", "1");
            xassert_search($chair, "1 has:attachmenttestattachment", "1");
            xassert_search($this->u_mgbaker, "1 has:attachmenttestattachment", "");
            xassert_search($this->u_mgbaker, "1 has:response-attachment", "");
            xassert_search($this->u_mgbaker, "1 NOT has:response-attachment", "1");
            $j = $post($author, TestQreq::post_json(["cid" => $cid, "text" => "Edited", "draft" => true]));
            xassert($j->ok);
            xassert_eqq(array_column($j->comment->docs, "docid"), [$did1, $did2]);

            $j = $post($chair, TestQreq::post_json([
                "text" => "Ordinary comment", "docs" => [["filename" => "other.txt", "content" => "Other"]]
            ]));
            xassert($j->ok);
            $test_cids[] = $j->comment->cid;
            $foreign = $j->comment->docs[0]->docid;

            $args = ["c" => (string) $cid, "text" => "Rejected", "attachment:1" => $did1];
            $form = (new Qrequest("POST", $args))->approve_token()
                ->set_file_content("attachment:1:file", "New content", "new.txt", "text/plain");
            $form_token = (new Qrequest("POST", $args + [
                "attachment:1:delete" => 1,
                "attachment:1:upload" => $upload("Token content", "new.txt", "text/plain")
            ]))->approve_token();
            $obj = ["cid" => $cid, "text" => "Rejected"];
            $foreign_hash = $paper()->comment_by_id($j->comment->cid)->attachments()->document_by_index(0)->text_hash();
            $form_json = (new Qrequest("POST", [
                "json" => json_encode($obj + ["docs" => [["docid" => $did1, "content_file" => "file"]]])
            ]))->approve_token()->set_file_content("file", "Form content", "new.txt", "text/plain");
            $zip = TestQreq::post_zip([
                "data.json" => $obj + ["docs" => [["content_file" => "new.txt"]]],
                "new.txt" => "ZIP content"
            ]);
            $json_token = (new Qrequest("POST", ["upload" => $upload(
                json_encode($obj + ["docs" => [["filename" => "new.txt", "content" => "Token JSON content"]]]),
                "comment.json", "application/json"
            )]))->approve_token();
            $zip_token = (new Qrequest("POST", ["upload" => $upload(
                $zip->body(), "comment.zip", "application/zip"
            )]))->approve_token();
            $nstore = $conf->fetch_ivalue("select count(*) from PaperStorage");
            foreach ([
                [$author, $form], [$chair, $form_token], [$chair, $form_json],
                [$chair, $zip], [$chair, $json_token], [$chair, $zip_token],
                [$author, TestQreq::post_json($obj + ["docs" => [["docid" => $did1, "content_base64" => base64_encode("New")]]])],
                [$chair, TestQreq::post_json($obj + ["docs" => [["docid" => $foreign]]])],
                [$chair, TestQreq::post_json($obj + ["docs" => [["hash" => $foreign_hash]]])],
                [$chair, TestQreq::post_json($obj + ["docs" => [["docid" => $did1], ["docid" => $did1]]])],
                [$chair, TestQreq::post_json($obj + ["delete" => true, "docs" => [["content" => "New"]]])]
            ] as [$user, $qreq]) {
                $jr = call_api_result("=comment", $user, $qreq, $paper());
                xassert_eqq($jr->status, 400);
                xassert_eqq($jr->message_item(0)->field, "docs");
                xassert_str_contains($jr->message_item(0)->message, "Attachments are disabled");
            }
            xassert_eqq($conf->fetch_ivalue("select count(*) from PaperStorage"), $nstore);
            $crow = $paper()->fetch_comments("commentId={$cid}")[0];
            xassert_eqq($crow->raw_content(), "Edited");
            xassert(($crow->commentType & CommentInfo::CT_DRAFT) !== 0);
            xassert_eqq($crow->attachment_ids(), [$did1, $did2]);

            $qreq = TestQreq::post_json([
                $obj + ["pid" => $pid, "docs" => [["filename" => "new.txt", "content" => "Batch content"]]],
                ["pid" => 3, "response" => "AttachmentTest-Open", "text" => "Open round",
                 "docs" => [["filename" => "open.txt", "content" => "Open round attachment"]]],
                ["pid" => 3, "response" => "AttachmentTest", "text" => "New response with a file",
                 "docs" => [["content" => "New response attachment"]]],
                ["pid" => 3, "response" => "AttachmentTest", "text" => "Text only"]
            ], ["notify" => "off"]);
            $j = call_api("=comments", $chair, $qreq);
            xassert($j->ok);
            xassert_eqq(array_column($j->status_list, "valid"), [false, true, false, true]);
            xassert_eqq($j->comments[0], null);
            xassert_eqq(count($j->comments[1]->docs), 1);
            xassert_eqq($j->comments[2], null);
            xassert_eqq($j->comments[3]->text, "Text only");
            $test_cids[] = $j->comments[1]->cid;
            $test_cids[] = $j->comments[3]->cid;
            $crow = $paper()->fetch_comments("commentId={$cid}")[0];
            xassert_eqq($crow->raw_content(), "Edited");
            xassert_eqq($crow->attachment_ids(), [$did1, $did2]);

            $j = $post($author, (new Qrequest("POST", [
                "c" => (string) $cid, "text" => "Removed one",
                "attachment:1" => $did1, "attachment:1:delete" => 1,
                "attachment:2" => $did2
            ]))->approve_token());
            xassert($j->ok, $j->message_list[0]->message ?? "");
            xassert_eqq(array_column($j->comment->docs, "docid"), [$did2]);
            $j = $post($chair, TestQreq::post_json(["cid" => $cid, "docs" => [$j->comment->docs[0]]]));
            xassert($j->ok);
            xassert_eqq(array_column($j->comment->docs, "docid"), [$did2]);
            $j = $post($chair, TestQreq::post_json(["cid" => $cid, "docs" => []]));
            xassert($j->ok);
            xassert_eqq($paper()->fetch_comments("commentId={$cid}")[0]->attachment_ids(), []);
            xassert_search($chair, "1 has:response-attachment", "");
            xassert_search($chair, "3 has:response-attachment", "3");
            xassert_search($chair, "3 has:attachmenttestattachment", "");
            xassert_search($chair, "3 has:attachmenttest-open-attachment", "3");
        } finally {
            foreach ($test_cids as $test_cid) {
                $conf->qe("delete from PaperComment where commentId=?", $test_cid);
                $conf->qe("delete from DocumentLink where linkType=? and linkId=?", DTYPE_COMMENT, $test_cid);
            }
            $conf->set_opt("docstore", $old_docstore);
            $conf->save_refresh_setting("responses", $old_responses === null ? null : 1, $old_responses);
            $conf->save_refresh_setting("resp_active", $old_active);
            $conf->refresh_settings();
            MailChecker::clear();
        }
    }

    // word limit is cut there with a marker saying whether the rest is on the
    // website; past the hard limit there is no rest, and the text is cut even
    // when the caller did not ask for truncation.
    function test_response_unparse_text_word_limits() {
        $conf = $this->conf;
        $conf->qe("delete from PaperComment where paperId=1");
        $rrd = $conf->response_round_list()[0];
        $old_wl = $rrd->wordlimit;
        $old_hwl = $rrd->hard_wordlimit;

        $words = [];
        for ($i = 1; $i <= 30; ++$i) {
            $words[] = "w{$i}";
        }
        $prow = $conf->checked_paper_by_id(1);
        $tmpl = CommentInfo::make_response_template($rrd, $prow);
        $cs = new CommentStatus($this->u_chair);
        xassert($cs->prepare_save($tmpl, ["text" => join(" ", $words), "submit" => true]),
                $cs->full_feedback_text());
        xassert($cs->execute_save(), $cs->full_feedback_text());
        $crow = ($conf->checked_paper_by_id(1)->all_comments())[0];

        $render = function ($wl, $hwl, $truncate) use ($crow, $rrd) {
            $rrd->wordlimit = $wl;
            $rrd->hard_wordlimit = $hwl;
            return $crow->unparse_text($this->u_chair,
                $truncate ? ReviewForm::UNPARSE_TRUNCATE : 0);
        };

        // the header counts the words the author wrote, not the words sent
        $t = $render(10, 0, true);
        xassert_str_contains($t, "(30 words)");
        xassert_str_contains($t, "w10");
        xassert(!str_contains($t, "w11"));
        xassert_str_contains($t, "more available on website");

        // when the limits coincide there is nothing on the website either
        $t = $render(10, 10, true);
        xassert_str_contains($t, "w10");
        xassert(!str_contains($t, "w11"));
        xassert_str_contains($t, "Truncated for length");
        xassert(!str_contains($t, "more available on website"));

        // without a truncation request the soft limit does not apply...
        $t = $render(10, 0, false);
        xassert_str_contains($t, "w30");
        xassert(!str_contains($t, "Truncated for length"));

        // ...but the hard limit still does, since nobody is shown past it
        $t = $render(10, 20, false);
        xassert_str_contains($t, "w20");
        xassert(!str_contains($t, "w21"));
        xassert_str_contains($t, "Truncated for length");
        xassert(!str_contains($t, "more available on website"));

        // a response under its limit is rendered whole and unmarked
        $t = $render(50, 0, true);
        xassert_str_contains($t, "w30");
        xassert(!str_contains($t, "Truncated for length"));
        xassert(!str_contains($t, "more available on website"));

        $rrd->wordlimit = $old_wl;
        $rrd->hard_wordlimit = $old_hwl;
        $conf->qe("delete from PaperComment where paperId=1");
        MailChecker::clear();
    }

    function test_comment_echo_respects_truncation() {
        // a comment object returned cut at a word limit, then saved back
        $conf = $this->conf;
        $conf->qe("delete from PaperComment where paperId=1");
        $rrd = $conf->response_round_list()[0];
        $old_wl = $rrd->wordlimit;
        $old_hwl = $rrd->hard_wordlimit;
        $rrd->wordlimit = 10;
        $rrd->hard_wordlimit = 20;

        $words = [];
        for ($i = 1; $i <= 30; ++$i) {
            $words[] = "w{$i}";
        }
        $prow = $conf->checked_paper_by_id(1);
        $cs = new CommentStatus($this->u_chair);
        xassert($cs->prepare_save(CommentInfo::make_response_template($rrd, $prow),
                                  ["text" => join(" ", $words), "submit" => true]),
                $cs->full_feedback_text());
        xassert($cs->execute_save(), $cs->full_feedback_text());
        $prow = $conf->checked_paper_by_id(1);
        $cid = $prow->all_comments()[0]->commentId;
        $msgs = function ($jr) {
            return array_map(function ($mi) { return [$mi->field ?? null, $mi->status]; }, $jr->message_list ?? []);
        };

        // text cut at the soft limit is refused
        $cj = call_api("comment", $this->u_chair, ["c" => $cid], $prow)->comment;
        xassert_eqq($cj->truncated ?? null, ["text" => "soft"]);
        $jr = call_api("=comment", $this->u_chair, TestQreq::post_json($cj, ["c" => $cid, "dry_run" => 1]), $prow);
        xassert_eqq($jr->valid, false);
        xassert_in_eqq(["text", 2], $msgs($jr));

        // text cut at the hard limit is saved with a warning
        $cj = call_api("comment", $this->u_chair, ["c" => $cid, "word_limit" => "hard"], $prow)->comment;
        xassert_eqq($cj->truncated ?? null, ["text" => "hard"]);
        $jr = call_api("=comment", $this->u_chair, TestQreq::post_json($cj, ["c" => $cid, "dry_run" => 1]), $prow);
        xassert_eqq($jr->valid, true);
        xassert_in_eqq(["text", 1], $msgs($jr));
        xassert_not_in_eqq(["truncated", 1], $msgs($jr));

        $rrd->wordlimit = $old_wl;
        $rrd->hard_wordlimit = $old_hwl;
        $conf->qe("delete from PaperComment where paperId=1");
        MailChecker::clear();
    }

    /** @return object */
    private function restored_edit_comment(PaperInfo $prow, $cid) {
        $qreq = TestQreq::get(["p" => $prow->paperId, "c" => $cid, "editcomment" => 1])
            ->set_user($this->u_chair);
        $pp = new Paper_Page($this->u_chair, $qreq);
        $pp->prow = $prow;
        Ht::unstash();
        (new ReflectionMethod($pp, "_stash_edit_comment"))->invoke($pp);
        xassert(preg_match('/hotcrp\.edit_comment\((.*)\)/s', Ht::unstash(), $m));
        return json_decode($m[1]);
    }

    function test_edit_comment_restore_ignores_soft_word_limit() {
        // restoring a response into the editor keeps text over the soft
        // limit, as the page's own comment display does
        $conf = $this->conf;
        $conf->qe("delete from PaperComment where paperId=1");
        $rrd = $conf->response_round_list()[0];
        $old_wl = $rrd->wordlimit;
        $old_hwl = $rrd->hard_wordlimit;
        $rrd->wordlimit = 10;
        $rrd->hard_wordlimit = 20;

        $words = [];
        for ($i = 1; $i <= 30; ++$i) {
            $words[] = "w{$i}";
        }
        foreach ([15 => 15, 30 => 20] as $n => $want) {
            $conf->qe("delete from PaperComment where paperId=1");
            $prow = $conf->checked_paper_by_id(1);
            $cs = new CommentStatus($this->u_chair);
            xassert($cs->prepare_save(CommentInfo::make_response_template($rrd, $prow),
                                      ["text" => join(" ", array_slice($words, 0, $n)), "submit" => true]),
                    $cs->full_feedback_text());
            xassert($cs->execute_save(), $cs->full_feedback_text());
            $prow = $conf->checked_paper_by_id(1);
            $cj = $this->restored_edit_comment($prow, $prow->all_comments()[0]->commentId);
            xassert_eqq(count_words($cj->text), $want);
        }

        $rrd->wordlimit = $old_wl;
        $rrd->hard_wordlimit = $old_hwl;
        $conf->qe("delete from PaperComment where paperId=1");
        MailChecker::clear();
    }

    // Comments keep no version history, so the type bits are the whole record
    // of who wrote what: `CT_BOT` describes the version you are reading,
    // `CT_BOT_PREVIOUS` remembers that an earlier one was a bot's.
    function test_comment_bot_provenance() {
        $conf = $this->conf;
        $conf->qe("delete from PaperComment where paperId=1");

        $conf->qe("insert into ContactInfo set email=?, firstName=?, lastName=?, password=?, cflags=?, roles=?",
                  "provenance@bot.invalid", "Provenance", "Bot", " unset",
                  Contact::CF_BOT, Contact::ROLE_PC);
        $conf->invalidate_caches("users", "pc");
        $bot = $conf->checked_user_by_email("provenance@bot.invalid");
        xassert($bot->is_bot());

        $save = function ($user, $crow, $text) {
            $cs = new CommentStatus($user);
            xassert($cs->prepare_save($crow, ["text" => $text, "visibility" => "pc",
                                              "docs" => $crow->attachments()->as_list()]),
                    $cs->full_feedback_text());
            xassert($cs->execute_save(), $cs->full_feedback_text());
            $cid = $crow->commentId;
            return $this->conf->checked_paper_by_id(1)->fetch_comments("commentId={$cid}")[0];
        };
        $bits = function ($crow) {
            return [($crow->commentType & CommentInfo::CT_BOT) !== 0,
                    ($crow->commentType & CommentInfo::CT_BOT_PREVIOUS) !== 0];
        };

        // a bot writes it: this version is a bot's, and there is no earlier one
        $prow = $conf->checked_paper_by_id(1);
        $crow = $save($bot, CommentInfo::make_new_template($bot, $prow), "Bot wrote this");
        xassert_eqq($bits($crow), [true, false]);

        // a person edits it: the version is theirs, the bot is remembered
        $crow = $save($this->u_chair, $crow, "Chair edited it");
        xassert_eqq($bits($crow), [false, true]);

        // the person edits again: the memory does not fade
        $crow = $save($this->u_chair, $crow, "Chair edited it twice");
        xassert_eqq($bits($crow), [false, true]);

        // the bot edits again: both, since a previous version was a bot's too
        $crow = $save($bot, $crow, "Bot edited it again");
        xassert_eqq($bits($crow), [true, true]);

        // and the bits survive the round trip through the database
        $fresh = $conf->checked_paper_by_id(1)->fetch_comments("commentId={$crow->commentId}")[0];
        xassert_eqq($bits($fresh), [true, true]);

        // `fix_type` rebuilds a response's type from scratch, so the bits have
        // to be named there or provenance is lost on the paths that matter
        // most: an agent writing on the authors' behalf
        $rrd = $conf->response_round_list()[0];
        $rcrow = $save($bot,
            CommentInfo::make_response_template($rrd, $conf->checked_paper_by_id(1)),
            "Bot drafted the response");
        xassert(($rcrow->commentType & CommentInfo::CT_RESPONSE) !== 0);
        xassert_eqq($bits($rcrow), [true, false]);
        $rcrow = $save($this->u_chair, $rcrow, "Chair revised the response");
        xassert_eqq($bits($rcrow), [false, true]);

        // and `fix_type` keeps them when it normalizes a type, so a caller that
        // writes back what `requested_type` returns does not drop provenance
        foreach ([$rcrow, $crow] as $xcrow) {
            $t = $xcrow->commentType | CommentInfo::CTM_BOT;
            xassert_eqq($xcrow->fix_type($t) & CommentInfo::CTM_BOT,
                        CommentInfo::CTM_BOT);
            xassert_eqq($xcrow->requested_type(["text" => "x"]) & CommentInfo::CT_BOT_PREVIOUS,
                        $xcrow->commentType & CommentInfo::CT_BOT_PREVIOUS);
        }

        // a comment a person wrote alone carries neither bit
        $crow2 = $save($this->u_chair,
            CommentInfo::make_new_template($this->u_chair, $conf->checked_paper_by_id(1)),
            "Person wrote this");
        xassert_eqq(($crow2->commentType & CommentInfo::CTM_BOT), 0);

        $conf->qe("delete from PaperComment where paperId=1");
        $conf->qe("delete from ContactInfo where email=?", "provenance@bot.invalid");
        $conf->invalidate_caches("users", "pc");
        MailChecker::clear();
    }

    // A staged attachment change is visible through has_attachments()/
    // attachments() before save (the comment reads as its unsaved version),
    // and abort_prop() reverts it.
    function test_set_attachments_reads_staged() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $qreq = new Qrequest("POST", ["c" => "new", "text" => "Doc holder", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "Body", "text/plain");
        $j = call_api("=comment", $this->u_chair, $qreq, $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;

        $crow = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert($crow->has_attachments());
        xassert_eqq(count($crow->attachments()), 1);
        xassert(($crow->commentType & CommentInfo::CT_HASDOC) !== 0);

        // stage removal of all attachments, without saving
        $crow->set_attachments([]);
        xassert($crow->docs_changed());
        xassert(!$crow->has_attachments());        // reads the staged version
        xassert_eqq(count($crow->attachments()), 0);
        // set_attachments also clears the CT_HASDOC bit
        xassert(($crow->commentType & CommentInfo::CT_HASDOC) === 0);

        // abort reverts to the saved version
        $crow->abort_prop();
        xassert(!$crow->docs_changed());
        xassert($crow->has_attachments());
        xassert_eqq(count($crow->attachments()), 1);
        xassert(($crow->commentType & CommentInfo::CT_HASDOC) !== 0);

        MailChecker::clear();
    }

    // set_prop tracks net change only: a no-op set records nothing, and a
    // property edited away from then back to its base value is not reported as
    // a diff (so change lists / saves stay accurate).
    function test_set_prop_net_change() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Net change", "visibility" => "rev"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        $crow = $paper1->fetch_comments("commentId={$cid}")[0];
        xassert(!$crow->prop_changed());

        $base = $crow->commentType;

        // setting to the current value is a no-op
        $crow->set_prop("commentType", $base);
        xassert(!$crow->prop_changed());
        xassert(!$crow->prop_changed("commentType"));

        // change, then change back to base => not dirty
        $crow->set_prop("commentType", $base | CommentInfo::CT_DRAFT);
        xassert($crow->prop_changed("commentType"));
        xassert_eqq($crow->base_prop("commentType"), $base);
        $crow->set_prop("commentType", $base);
        xassert(!$crow->prop_changed("commentType"));
        xassert(!$crow->prop_changed());
        xassert_eqq($crow->commentType, $base);

        // a genuine change is still tracked, with the original base recorded
        $crow->set_prop("commentType", $base | CommentInfo::CT_DRAFT);
        xassert($crow->prop_changed("commentType"));
        xassert_eqq($crow->base_prop("commentType"), $base);

        MailChecker::clear();
    }

    function test_comments_multi_permission() {
        // an admin-only comment is invisible to a non-admin via `comments`
        $paper1 = $this->conf->checked_paper_by_id(1);
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "Admin eyes", "visibility" => "admin"], $paper1);
        xassert($j->ok);
        $acid = $j->comment->cid;

        $lixia = $this->conf->checked_user_by_email("lixia@cs.ucla.edu");
        $j = call_api("comments", $lixia, ["q" => "1"]);
        xassert($j->ok);
        foreach ($j->comments as $c) {
            xassert_neqq($c->cid, $acid);
        }

        MailChecker::clear();
    }

    function test_comment_notify_off() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);

        // baseline: a chair's mention comment notifies (mentionee + follower)
        MailChecker::clear();
        $j = call_api("=comment", $this->u_chair, ["c" => "new", "text" => "@Christian Huitema notify baseline"], $paper1);
        xassert($j->ok);
        $cid = (int) $j->comment->cid;
        xassert_gt(count(MailChecker::$preps), 0);

        // a chair's `notify=off` suppresses all notifications for the edit
        MailChecker::clear();
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "@Christian Huitema notify off", "notify" => "off"], $paper1);
        xassert($j->ok);
        MailChecker::check0();

        // ... but a truthy/absent `notify` still notifies
        MailChecker::clear();
        $j = call_api("=comment", $this->u_chair, ["c" => (string) $cid, "text" => "@Christian Huitema notify on again"], $paper1);
        xassert($j->ok);
        xassert_gt(count(MailChecker::$preps), 0);

        // `notify=off` is chair-only: a non-chair reviewer's request still notifies
        MailChecker::clear();
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "@Christian Huitema reviewer notify off", "notify" => "off"], $paper1);
        xassert($j->ok);
        xassert_gt(count(MailChecker::$preps), 0);

        MailChecker::clear();
    }

    // POST /comments: a cross-paper batch, best-effort per item.
    function test_comments_multi_post() {
        // two new comments on different papers, in one request
        $qreq = TestQreq::post_json([
            ["pid" => 1, "text" => "multi A", "visibility" => "admin"],
            ["pid" => 3, "text" => "multi B", "visibility" => "admin"]
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);
        xassert_eqq(count($j->status_list), 2);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, true);
        xassert_eqq($j->status_list[0]->pid, 1);
        xassert_eqq($j->status_list[1]->pid, 3);
        xassert_eqq($j->comments[0]->text, "multi A");
        xassert_eqq($j->comments[1]->text, "multi B");
        xassert_eqq($j->comments[0]->pid, 1);
        xassert_eqq($j->comments[1]->pid, 3);
        // each item carries its own cid
        xassert_neqq($j->status_list[0]->cid, null);
        xassert_eqq($j->status_list[0]->cid, $j->comments[0]->cid);

        MailChecker::clear();
    }

    // best-effort: a bad item is reported in `status_list` (landmarked) without
    // aborting the batch.
    function test_comments_multi_post_errors() {
        // seed a comment on paper 3 to get a real cid
        $qreq = TestQreq::post_json([["pid" => 3, "text" => "seed", "visibility" => "admin"]], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);
        $cid3 = $j->comments[0]->cid;

        $qreq = TestQreq::post_json([
            ["pid" => 1, "text" => "ok item", "visibility" => "admin"],   // valid
            ["pid" => 3, "text" => "", "visibility" => "admin"],          // empty → refused
            ["pid" => 1, "object" => "review", "text" => "x"],            // wrong object type
            ["pid" => 1, "cid" => $cid3, "text" => "y"]                   // cid belongs to paper 3
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);   // item 0 succeeded
        xassert_eqq(count($j->status_list), 4);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, false);
        xassert_eqq($j->status_list[2]->valid, false);
        xassert_eqq($j->status_list[3]->valid, false);
        xassert_neqq($j->comments[0], null);
        xassert_eqq($j->comments[1], null);
        xassert_eqq($j->comments[2], null);
        // a target-resolution failure (item 2: wrong object type; item 3: a cid
        // that names another paper's comment) is recorded via `execute_fail` — no
        // save is attempted, so its status entry carries no `pid`. Contrast item
        // 1, an empty-text *save* refusal, which did resolve its paper.
        xassert_eqq($j->status_list[1]->pid, 3);
        xassert(!isset($j->status_list[2]->pid));
        xassert(!isset($j->status_list[3]->pid));
        // failure messages are landmarked to their item index
        $lm = [];
        foreach ($j->message_list as $mi) {
            if (($mi->status ?? 0) >= 2 && isset($mi->landmark)) {
                $lm[$mi->landmark] = true;
            }
        }
        xassert(isset($lm[1]) && isset($lm[2]) && isset($lm[3]));

        MailChecker::clear();
    }

    // `dry_run` validates every item but commits nothing and omits `comments`.
    function test_comments_multi_post_dry_run() {
        $b1 = $this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=1");
        $b3 = $this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=3");
        $qreq = TestQreq::post_json([
            ["pid" => 1, "text" => "dry A", "visibility" => "admin"],
            ["pid" => 3, "text" => "dry B", "visibility" => "admin"]
        ], ["notify" => "off", "dry_run" => 1]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);
        xassert(!isset($j->comments));
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[0]->dry_run ?? false, true);
        xassert_eqq($j->status_list[1]->valid, true);
        xassert_eqq($j->status_list[1]->dry_run ?? false, true);
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=1"), $b1);
        xassert_eqq($this->conf->fetch_ivalue("select count(*) from PaperComment where paperId=3"), $b3);

        MailChecker::clear();
    }

    // `dry_run=if_warning` applies per item: a warned item is withheld while its
    // neighbors in the same batch still commit.
    function test_comments_multi_post_if_warning() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($this->conf->setting("viewrev"), null);
        $this->conf->save_refresh_setting("viewrev", 1);
        MailChecker::clear();
        $before = $this->ncomments(1);

        $qreq = TestQreq::post_json([
            ["pid" => 1, "text" => "Batch warn @Mark Handley", "visibility" => "rev"],
            ["pid" => 1, "text" => "Batch clean", "visibility" => "rev"]
        ], ["dry_run" => "if_warning"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);
        // the request as a whole is not a dry run
        xassert(!($j->dry_run ?? false));

        // item 0 warned, so it was validated but not stored
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[0]->dry_run ?? false, true);
        xassert_eqq($j->status_list[0]->change_list, ["new", "text", "visibility"]);
        xassert(!isset($j->status_list[0]->cid));

        // item 1 was clean, so it committed
        xassert_eqq($j->status_list[1]->valid, true);
        xassert(!($j->status_list[1]->dry_run ?? false));
        xassert(isset($j->status_list[1]->cid));

        // `comments` is present, with `null` for the withheld item
        xassert_eqq(count($j->comments), 2);
        xassert_eqq($j->comments[0], null);
        xassert_eqq($j->comments[1]->text, "Batch clean");

        xassert_eqq($this->ncomments(1), $before + 1);

        $j = call_api("=comment", $this->u_chair,
            ["c" => (string) $j->comments[1]->cid, "delete" => 1], $paper1);
        xassert($j->ok);
        xassert_eqq($this->ncomments(1), $before);

        $this->conf->save_refresh_setting("viewrev", null);
        MailChecker::clear();
    }

    // a per-item `if_unmodified_since` guards each edit independently.
    function test_comments_multi_post_ius() {
        $qreq = TestQreq::post_json([["pid" => 3, "text" => "ius seed", "visibility" => "admin"]], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        $cid = $j->comments[0]->cid;
        $mod = $j->comments[0]->modified_at;

        // item 0 edits the seed with a stale precondition (conflict); item 1 is new
        $qreq = TestQreq::post_json([
            ["pid" => 3, "cid" => $cid, "text" => "ius stale", "visibility" => "admin", "if_unmodified_since" => $mod - 1],
            ["pid" => 1, "text" => "ius fresh", "visibility" => "admin"]
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);   // item 1 valid
        xassert_eqq($j->status_list[0]->valid, false);
        xassert_eqq($j->status_list[0]->conflict, true);
        xassert_eqq($j->status_list[0]->change_list, ["text"]);   // attempted diff
        xassert_eqq($j->status_list[1]->valid, true);
        // the seed comment was not modified
        xassert_eqq(($this->conf->checked_paper_by_id(3)->fetch_comments("commentId={$cid}"))[0]->content(), "ius seed");

        MailChecker::clear();
    }

    // one shared ZIP archive serves attachments referenced across items.
    function test_comments_multi_post_zip() {
        $qreq = TestQreq::post_zip([
            "data.json" => [
                ["pid" => 1, "text" => "zip A", "visibility" => "admin", "docs" => [["content_file" => "a.txt"]]],
                ["pid" => 3, "text" => "zip B", "visibility" => "admin", "docs" => [["content_file" => "a.txt"]]]
            ],
            "a.txt" => "shared attachment"
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, true);
        xassert_eqq(count($j->comments[0]->docs), 1);
        xassert_eqq(count($j->comments[1]->docs), 1);
        // both items resolved the same shared file
        $cid0 = $j->comments[0]->cid;
        $att = ($this->conf->checked_paper_by_id(1)->fetch_comments("commentId={$cid0}"))[0]->attachments()->as_list();
        xassert_eqq($att[0]->content(), "shared attachment");

        MailChecker::clear();
    }

    // best-effort: a document error (a `content_file` missing from the shared
    // ZIP) is that item's failure, folded into its messages without aborting the
    // batch — the valid item still commits.
    function test_comments_multi_post_zip_missing_entry() {
        $qreq = TestQreq::post_zip([
            "data.json" => [
                ["pid" => 1, "text" => "zip good", "visibility" => "admin", "docs" => [["content_file" => "a.txt"]]],
                ["pid" => 3, "text" => "zip bad", "visibility" => "admin", "docs" => [["content_file" => "missing.txt"]]]
            ],
            "a.txt" => "shared attachment"
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);   // item 0 succeeded
        xassert_eqq(count($j->status_list), 2);
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, false);
        xassert_neqq($j->comments[0], null);
        xassert_eqq($j->comments[1], null);
        // the failure message is landmarked to item 1
        $lm = [];
        foreach ($j->message_list as $mi) {
            if (($mi->status ?? 0) >= 2 && isset($mi->landmark)) {
                $lm[$mi->landmark] = $mi->message;
            }
        }
        xassert(isset($lm[1]));
        xassert_match($lm[1], '/missing\.txt.*not found/i');

        MailChecker::clear();
    }

    // best-effort: a document hash mismatch is that item's failure, folded into
    // its messages without aborting the batch.
    function test_comments_multi_post_hash_mismatch() {
        $qreq = TestQreq::post_json([
            ["pid" => 1, "text" => "hash good", "visibility" => "admin",
             "docs" => [["filename" => "ok.txt", "content" => "OKDATA"]]],
            ["pid" => 3, "text" => "hash bad", "visibility" => "admin",
             "docs" => [["filename" => "bad.txt", "content" => "BADDATA", "hash" => str_repeat("0", 64)]]]
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_chair, $qreq);
        xassert($j->ok);   // item 0 succeeded
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, false);
        xassert_neqq($j->comments[0], null);
        xassert_eqq($j->comments[1], null);
        // the failure message is landmarked to item 1
        $lm = [];
        foreach ($j->message_list as $mi) {
            if (($mi->status ?? 0) >= 2 && isset($mi->landmark)) {
                $lm[$mi->landmark] = $mi->message;
            }
        }
        xassert(isset($lm[1]));
        xassert_match($lm[1], '/did not match the provided hash/i');

        MailChecker::clear();
    }

    // no site-chair gate: a reviewer (non-chair) may batch comments; an
    // unresolvable paper is that item's failure, not the batch's.
    function test_comments_multi_post_permission() {
        $paper1 = $this->conf->checked_paper_by_id(1);
        $this->ensure_paper1_review($paper1);

        $qreq = TestQreq::post_json([
            ["pid" => 1, "text" => "reviewer here", "visibility" => "admin"],
            ["pid" => 99999, "text" => "no such paper", "visibility" => "admin"]
        ], ["notify" => "off"]);
        $j = call_api("=comments", $this->u_mgbaker, $qreq);
        xassert($j->ok);   // the resolvable item succeeded (no chair gate)
        xassert_eqq($j->status_list[0]->valid, true);
        xassert_eqq($j->status_list[1]->valid, false);
        xassert_neqq($j->comments[0], null);
        xassert_eqq($j->comments[1], null);

        MailChecker::clear();
    }

    // ---- existence oracles on GET/POST /comment -------------------------
    //
    // A caller who may not view a comment shouldn’t be able to tell that it
    // exists, unless they can manage the corresponding paper.

    /** Install a draft response (author-visible only) on $pid and return its id.
     * @param int $pid
     * @return int */
    private function add_draft_response($pid) {
        $this->conf->qe("delete from PaperComment where paperId=? and (commentType&?)!=0",
            $pid, CommentInfo::CT_RESPONSE);
        $this->conf->qe("insert into PaperComment set paperId=?, contactId=?, timeModified=?, comment=?, commentType=?, commentRound=1, replyTo=0",
            $pid, $this->u_chair->contactId, Conf::$now, "draft response text",
            CommentInfo::CT_RESPONSE | CommentInfo::CT_DRAFT | CommentInfo::CT_BYAUTHOR | CommentInfo::CTVIS_AUTHOR);
        return (int) $this->conf->fetch_ivalue("select commentId from PaperComment where paperId=? and (commentType&?)!=0",
            $pid, CommentInfo::CT_RESPONSE);
    }

    /** Install an administrators-only comment on $pid and return its id.
     * @param int $pid
     * @return int */
    private function add_hidden_comment($pid) {
        $this->conf->qe("insert into PaperComment set paperId=?, contactId=?, timeModified=?, comment=?, commentType=?, commentRound=0, replyTo=0",
            $pid, $this->u_chair->contactId, Conf::$now, "administrators only",
            CommentInfo::CTVIS_ADMINONLY | CommentInfo::CT_BYADMINISTRATOR);
        $cid = (int) $this->conf->dblink->insert_id;
        return $cid;
    }

    /** @param array<string,mixed> $args
     * @return string */
    private function cmt_observable($fn, Contact $user, $args, PaperInfo $prow) {
        $jr = call_api_result($fn, $user, $args, $prow);
        $t = [];
        foreach ($jr->content["message_list"] ?? [] as $mi) {
            if (is_object($mi) && ($mi->message ?? "") !== "") {
                $t[] = $mi->message;
            }
        }
        return ($jr->status ?? 200) . " " . join(" ~ ", $t);
    }

    function test_comment_api_get_hides_response_existence() {
        $conf = $this->conf;
        $u = $this->u_mgbaker;
        $p2 = $conf->checked_paper_by_id(2);
        $p3 = $conf->checked_paper_by_id(3);
        xassert($u->can_view_paper($p2) && $u->can_view_paper($p3));
        xassert(!$u->can_manage($p2) && !$u->can_manage($p3));

        // #2 has a draft response the prober may not read; #3 has none
        $this->add_draft_response(2);
        $conf->qe("delete from PaperComment where paperId=3 and (commentType&?)!=0",
            CommentInfo::CT_RESPONSE);
        $p2 = $conf->checked_paper_by_id(2);
        $p3 = $conf->checked_paper_by_id(3);
        // the chair can read it; the prober cannot
        xassert_str_contains($this->cmt_observable("comment", $this->u_chair, ["response" => "1"], $p2), "200 ");

        $exists = $this->cmt_observable("comment", $u, ["response" => "1"], $p2);
        $absent = $this->cmt_observable("comment", $u, ["response" => "1"], $p3);
        xassert_not_str_contains($exists, "200 ");
        $conf->qe("delete from PaperComment where paperId=2 and (commentType&?)!=0",
            CommentInfo::CT_RESPONSE);
        xassert_eqq($exists, $absent);
    }

    function test_comment_api_post_hides_response_existence() {
        // posting to a response round says nothing about whether a response
        // the poster can't see exists
        $conf = $this->conf;
        $u = $this->u_mgbaker;
        $p2 = $conf->checked_paper_by_id(2);
        xassert(!$u->can_manage($p2));
        $nresponses = function () use ($conf) {
            return $conf->fetch_ivalue("select count(*) from PaperComment where paperId=2 and (commentType&?)!=0",
                CommentInfo::CT_RESPONSE);
        };

        $this->add_draft_response(2);
        $p2 = $conf->checked_paper_by_id(2);
        $exists = $this->cmt_observable("=comment", $u, ["response" => "1", "text" => "x"], $p2);
        xassert_eqq($nresponses(), 1);

        $conf->qe("delete from PaperComment where paperId=2 and (commentType&?)!=0",
            CommentInfo::CT_RESPONSE);
        $p2 = $conf->checked_paper_by_id(2);
        $absent = $this->cmt_observable("=comment", $u, ["response" => "1", "text" => "x"], $p2);
        xassert_eqq($nresponses(), 0);

        xassert_str_contains($exists, "allowed to respond");
        xassert_eqq($exists, $absent);
    }

    function test_comment_api_get_hides_comment_existence() {
        // the plain-comment branch already collapses both cases for a
        // non-administrator; this pins that it stays that way
        $conf = $this->conf;
        $u = $this->u_mgbaker;
        $p2 = $conf->checked_paper_by_id(2);
        xassert(!$u->can_manage($p2));
        $cid = $this->add_hidden_comment(2);
        $p2 = $conf->checked_paper_by_id(2);

        $exists = $this->cmt_observable("comment", $u, ["c" => (string) $cid], $p2);
        $absent = $this->cmt_observable("comment", $u, ["c" => "99999"], $p2);
        $conf->qe("delete from PaperComment where commentId=?", $cid);
        xassert_eqq($exists, $absent);
        xassert_str_contains($exists, "404");
    }

    function test_comment_api_post_hides_comment_existence() {
        // `post_target` guards the disclosing 403 with can_manage()
        $conf = $this->conf;
        $u = $this->u_mgbaker;
        $p2 = $conf->checked_paper_by_id(2);
        $cid = $this->add_hidden_comment(2);
        $p2 = $conf->checked_paper_by_id(2);

        $exists = $this->cmt_observable("=comment", $u, ["c" => (string) $cid, "text" => "x"], $p2);
        $absent = $this->cmt_observable("=comment", $u, ["c" => "99999", "text" => "x"], $p2);
        $conf->qe("delete from PaperComment where commentId=?", $cid);
        xassert_eqq($exists, $absent);
    }

    function test_comment_api_manager_still_distinguishes() {
        // an administrator legitimately learns which it was
        $conf = $this->conf;
        $p2 = $conf->checked_paper_by_id(2);
        $cid = $this->add_hidden_comment(2);
        $p2 = $conf->checked_paper_by_id(2);
        $exists = $this->cmt_observable("comment", $this->u_chair, ["c" => (string) $cid], $p2);
        $absent = $this->cmt_observable("comment", $this->u_chair, ["c" => "99999"], $p2);
        $conf->qe("delete from PaperComment where commentId=?", $cid);
        xassert_neqq($exists, $absent);
        xassert_str_contains($exists, "200 ");
    }

    function test_comment_attachment_not_persisted_when_rejected() {
        // The permission check must run before attachments are imported/stored,
        // so a comment the user may not post persists no document.
        $conf = $this->conf;
        $u = $this->u_mgbaker; // reviewer, not an author of paper 1
        $p1 = $conf->checked_paper_by_id(1);
        xassert(!$p1->has_author($u));
        $before = (int) $conf->fetch_ivalue("select count(*) from PaperStorage");
        // a non-author cannot post a response; the attachment must not be stored
        $qreq = new Qrequest("POST", ["response" => "1", "text" => "hi", "attachment:1" => "new"]);
        $qreq->approve_token();
        $qreq->set_file_content("attachment:1:file", "reject-attach-probe-content", "text/plain");
        $jr = call_api_result("=comment", $u, $qreq, $p1);
        xassert(!($jr->content["ok"] ?? false));
        xassert_eqq((int) $conf->fetch_ivalue("select count(*) from PaperStorage"), $before);
    }
}
