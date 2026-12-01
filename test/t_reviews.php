<?php
// t_reviews.php -- HotCRP tests
// Copyright (c) 2006-2024 Eddie Kohler; see LICENSE.

#[RequireDb("fresh")]
class Reviews_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_mgbaker;
    /** @var Contact
     * @readonly */
    public $u_lixia;
    /** @var Contact
     * @readonly */
    public $u_mjh;
    /** @var Contact
     * @readonly */
    public $u_floyd;
    /** @var string */
    private $review1A;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_mgbaker = $conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        $this->u_lixia = $conf->checked_user_by_email("lixia@cs.ucla.edu");
        $this->u_mjh = $conf->checked_user_by_email("mjh@isi.edu");
        $this->u_floyd = $conf->checked_user_by_email("floyd@ee.lbl.gov");
    }

    function save_round_settings($map) {
        $settings = [];
        foreach ($this->conf->round_list() as $rname) {
            $settings[] = isset($map[$rname]) ? $map[$rname] : null;
        }
        $this->conf->save_refresh_setting("round_settings", 1, json_encode_db($settings));
    }

    function test_initial_state() {
        // 1-18 have 3 assignments, rest have 0
        xassert_search($this->u_chair, "re:3", "1-18");
        xassert_search($this->u_chair, "-re:3", "19-30");
        xassert_search($this->u_chair, "ire:3", "1-18");
        xassert_search($this->u_chair, "-ire:3", "19-30");
        xassert_search($this->u_chair, "pre:3", "");
        xassert_search($this->u_chair, "-pre:3", "1-30");
        xassert_search($this->u_chair, "cre:3", "");
        xassert_search($this->u_chair, "-cre:3", "1-30");
        xassert_search($this->u_chair, "re<4", "1-30");
        xassert_search($this->u_chair, "-re<4", "");
        xassert_search($this->u_chair, "re≤3", "1-30");
        xassert_search($this->u_chair, "-re≤3", "");
        xassert_search($this->u_chair, "re<=3", "1-30");
        xassert_search($this->u_chair, "-re<=3", "");
        xassert_search($this->u_chair, "re!=3", "19-30");
        xassert_search($this->u_chair, "-re!=3", "1-18");
        xassert_search($this->u_chair, "re≠3", "19-30");
        xassert_search($this->u_chair, "-re≠3", "1-18");
        xassert_search($this->u_chair, "-re>4", "1-30");
        xassert_search($this->u_chair, "re>4", "");
        xassert_search($this->u_chair, "-re≥3", "19-30");
        xassert_search($this->u_chair, "re≥3", "1-18");
        xassert_search($this->u_chair, "-re>=3", "19-30");
        xassert_search($this->u_chair, "re>=3", "1-18");

        xassert_search($this->u_chair, "re:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "-re:mgbaker", "2-12 14-16 18-30");
        xassert_search($this->u_chair, "ire:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "-ire:mgbaker", "2-12 14-16 18-30");
        xassert_search($this->u_chair, "pre:mgbaker", "");
        xassert_search($this->u_chair, "-pre:mgbaker", "1-30");
        xassert_search($this->u_chair, "cre:mgbaker", "");
        xassert_search($this->u_chair, "-cre:mgbaker", "1-30");

        $this->conf->save_refresh_setting("rev_open", 1);
    }

    function test_add_incomplete_review() {
        save_review(1, $this->u_mgbaker, ["s01" => 5, "ready" => false], null, ["quiet" => true]);

        xassert_search($this->u_chair, "re:3", "1-18");
        xassert_search($this->u_chair, "-re:3", "19-30");
        xassert_search($this->u_chair, "ire:3", "1-18");
        xassert_search($this->u_chair, "-ire:3", "19-30");
        xassert_search($this->u_chair, "pre:3", "");
        xassert_search($this->u_chair, "-pre:3", "1-30");
        xassert_search($this->u_chair, "cre:3", "");
        xassert_search($this->u_chair, "-cre:3", "1-30");
        xassert_search($this->u_chair, "pre:any", "1");
        xassert_search($this->u_chair, "-pre:any", "2-30");
        xassert_search($this->u_chair, "cre:any", "");
        xassert_search($this->u_chair, "-cre:any", "1-30");

        xassert_search($this->u_chair, "re:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "-re:mgbaker", "2-12 14-16 18-30");
        xassert_search($this->u_chair, "ire:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "-ire:mgbaker", "2-12 14-16 18-30");
        xassert_search($this->u_chair, "pre:mgbaker", "1");
        xassert_search($this->u_chair, "-pre:mgbaker", "2-30");
        xassert_search($this->u_chair, "cre:mgbaker", "");
        xassert_search($this->u_chair, "-cre:mgbaker", "1-30");

        xassert_search($this->u_chair, "ovemer:5", "");
    }

    function test_complete_incomplete_review() {
        save_review(1, $this->u_mgbaker, ["s01" => 5, "s02" => 1, "ready" => true]);

        xassert_search($this->u_chair, "re:3", "1-18");
        xassert_search($this->u_chair, "-re:3", "19-30");
        xassert_search($this->u_chair, "ire:3", "2-18");
        xassert_search($this->u_chair, "-ire:3", "1 19-30");
        xassert_search($this->u_chair, "pre:3", "");
        xassert_search($this->u_chair, "-pre:3", "1-30");
        xassert_search($this->u_chair, "cre:3", "");
        xassert_search($this->u_chair, "-cre:3", "1-30");
        xassert_search($this->u_chair, "pre:any", "");
        xassert_search($this->u_chair, "-pre:any", "1-30");
        xassert_search($this->u_chair, "cre:any", "1");
        xassert_search($this->u_chair, "-cre:any", "2-30");

        xassert_search($this->u_chair, "re:mgbaker", "1 13 17");
        xassert_search($this->u_chair, "-re:mgbaker", "2-12 14-16 18-30");
        xassert_search($this->u_chair, "ire:mgbaker", "13 17");
        xassert_search($this->u_chair, "-ire:mgbaker", "1-12 14-16 18-30");
        xassert_search($this->u_chair, "pre:mgbaker", "");
        xassert_search($this->u_chair, "-pre:mgbaker", "1-30");
        xassert_search($this->u_chair, "cre:mgbaker", "1");
        xassert_search($this->u_chair, "-cre:mgbaker", "2-30");

        xassert_search($this->u_chair, "ovemer:5", "1");
    }

    private function print_review_history(ReviewInfo $rrow) {
        $result = $rrow->conf->qe("select * from PaperReviewHistory where paperId=? and reviewId=? order by reviewTime asc", $rrow->paperId, $rrow->reviewId);
        while (($rhrow = ReviewHistoryInfo::fetch($result))) {
            error_log(json_encode($rhrow));
        }
        $result->close();
    }

    function test_offline_review_update() {
        $paper1 = $this->conf->checked_paper_by_id(1, $this->u_chair);
        fresh_review($paper1, $this->u_mgbaker);
        $this->review1A = file_get_contents(SiteLoader::resolve("test/review1A.txt"));

        // correct update
        $tf = (new ReviewValues($this->u_mgbaker))->set_text($this->review1A, "review1A.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));

        xassert_search($this->u_chair, "ovemer:4", "1");
        $rrow = fresh_review($paper1, $this->u_mgbaker);
        xassert_eqq($rrow->fidval("t03"), "  This is a test of leading whitespace\n\n  It should be preserved\nAnd defended\n");

        // different-conference form fails
        $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/Testconf I/', 'Testconf IIII', $this->review1A), "review1A-1.txt");
        xassert(!$tf->parse_text());
        xassert($tf->has_error_at("confid"));

        // invalid value fails
        $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/^4/m', 'Mumps', $this->review1A), "review1A-2.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert_eqq(join(" ", $tf->unchanged), "#1A");
        xassert($tf->has_problem_at("s01"));

        // invalid “No entry” fails
        //$this->print_review_history($rrow);
        $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/^4/m', 'No entry', $this->review1A), "review1A-3.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert_eqq(join(" ", $tf->unchanged ?? []), "#1A");
        xassert($tf->has_problem_at("s01"));
        xassert_str_contains($tf->feedback_text_at("s01"), "Entry required");
        //error_log(var_export($tf->message_list(), true));
        //error_log(json_encode($tf->json_report()));
    }

    function test_offline_review_different_reviewer() {
        // a non-administrator naming another reviewer is refused the same
        // way whether or not that reviewer has an account
        $refusal = function ($reviewer) {
            $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/Reviewer: .*/m', "Reviewer: {$reviewer}", $this->review1A), "review1A-4.txt");
            xassert($tf->parse_text());
            xassert(!$tf->check_and_save(null));
            return $tf->full_feedback_text();
        };
        $nobody = $refusal("butt@butt.com");
        xassert_str_contains($nobody, "permission to edit this review");
        xassert_eqq($nobody, $refusal($this->u_chair->email));

        $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/Reviewer: .*/m', 'Reviewer: Mary Baaaker <mgbaker193r8219@butt.com>', preg_replace('/^4/m', "5", $this->review1A)), "review1A-5.txt");
        xassert($tf->parse_text());
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert(!$tf->check_and_save($paper1, fresh_review($paper1, $this->u_mgbaker)));
        xassert($tf->has_problem_at("reviewerEmail"));
        xassert_search($this->u_chair, "ovemer:4", "1");
        xassert_search($this->u_chair, "ovemer:5", "");

        // it IS ok to save a form that's meant for a different EMAIL but same name
        // Also add a description of the field
        $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/Reviewer: .*/m', 'Reviewer: Mary Baker <mgbaker193r8219@butt.com>', preg_replace('/^4/m', "5. Strong accept", $this->review1A)), "review1A-5.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save($paper1, fresh_review($paper1, $this->u_mgbaker)));
        xassert(!$tf->has_problem_at("reviewerEmail"));
        xassert_search($this->u_chair, "ovemer:4", "");
        xassert_search($this->u_chair, "ovemer:5", "1");
        xassert_search($this->u_chair, "ovemer:>4", "1");
        //error_log(var_export($tf->message_list(), true));
    }

    function test_change_review_choices() {
        $rfield = $this->conf->checked_review_field("s01");
        xassert($rfield->required);

        // add “no entry” to overall merit choices
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Overall merit",
            "rf/1/id" => "s01",
            "rf/1/values_text" => "1. Reject\n2. Weak reject\n3. Weak accept\n4. Accept\n5. Strong accept\nNo entry\n"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);
        $rfield = $this->conf->checked_review_field("s01");
        xassert(!$rfield->required);

        // now it's OK to save “no entry”
        $tf = (new ReviewValues($this->u_mgbaker))->set_text(preg_replace('/^4/m', 'No entry', $this->review1A), "review1A-6.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert_eqq(join(" ", $tf->updated ?? []), "#1A");
        xassert(!$tf->has_problem_at("s01"));

        xassert_search($this->u_chair, "has:ovemer", "");

        // Restore review
        $tf = (new ReviewValues($this->u_mgbaker))->set_text($this->review1A, "review1A-7.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert_eqq(join(" ", $tf->updated), "#1A");
        xassert(!$tf->has_problem_at("s01"));

        xassert_search($this->u_chair, "ovemer:4", "1");

        // remove “4” choice from overall merit
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Overall merit",
            "rf/1/id" => "s01",
            "rf/1/values_text" => "1. Reject\n2. Weak reject\n3. Weak accept\nNo entry\n"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        // overall-merit 4 has been removed, revexp has not
        xassert_search_ignore_warnings($this->u_chair, "ovemer:4", "");
        xassert_search($this->u_chair, "revexp:2", "1");
        xassert_search($this->u_chair, "has:revexp", "1");

        // restore “4” and “5” choices
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Overall merit",
            "rf/1/id" => "s01",
            "rf/1/values_text" => "1. Reject\n2. Weak reject\n3. Weak accept\n4. Accept\n5. Strong accept\n"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);
    }

    function test_remove_review_field() {
        xassert_search($this->u_chair, "has:revexp AND 1", "1");

        // Stop displaying reviewer expertise
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Reviewer expertise",
            "rf/1/id" => "s02",
            "rf/1/order" => 0
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        // Add reviewer expertise back
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Reviewer expertise",
            "rf/1/id" => "s02",
            "rf/1/values_text" => "1. No familiarity\n2. Some familiarity\n3. Knowledgeable\n4. Expert",
            "rf/1/required" => "1",
            "rf/1/order" => 1.5
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        // It has been removed from the review
        xassert_search($this->u_chair, "has:revexp", "");
    }

    function test_review_text_fields() {
        xassert_search($this->u_chair, "has:papsum", "");
        xassert_search($this->u_chair, "has:comaut", "");

        save_review(1, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "This is the summary",
            "comaut" => "Comments for äuthor", "compc" => "Comments for PC",
            "ready" => true
        ]);
        $rrow = fresh_review(1, $this->u_mgbaker);
        xassert_eqq((string) $rrow->fidval("s01"), "2");
        xassert_eqq((string) $rrow->fidval("s02"), "1");
        xassert_eqq((string) $rrow->fidval("t01"), "This is the summary\n");
        xassert_eqq((string) $rrow->fidval("t02"), "Comments for äuthor\n");
        xassert_eqq((string) $rrow->fidval("t03"), "Comments for PC\n");

        xassert_search($this->u_chair, "has:papsum", "1");
        xassert_search($this->u_chair, "has:comaut", "1");
        xassert_search($this->u_chair, "has:compc", "1");
        xassert_search($this->u_chair, "papsum:this", "1");
        xassert_search($this->u_chair, "comaut:author", "1");
        xassert_search($this->u_chair, "comaut:äuthor", "1");
        xassert_search($this->u_chair, "papsum:author", "");
        xassert_search($this->u_chair, "comaut:pc", "");
        xassert_search($this->u_chair, "compc:author", "");

        $f = $this->conf->checked_review_field("t01");
        xassert_eqq($f->parse("Hi"), "Hi\n");
        xassert_eqq($f->parse_json("Hi"), "Hi\n");
        xassert_eqq($f->parse("Hi\n\n\n"), "Hi\n");
        xassert_eqq($f->parse("\n\n\n"), null);
        xassert_eqq($f->parse("\xA1\xC2ll\xF8!"), "¡Âllø!\n"); // ISO 8859-1 -> UTF-8
    }

    function test_many_fields() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Score 3", "rf/1/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/1/order" => 2.03, "rf/1/id" => "s03",
            "rf/2/name" => "Score 4", "rf/2/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/2/order" => 2.04, "rf/2/id" => "s04",
            "rf/3/name" => "Score 5", "rf/3/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/3/order" => 2.05, "rf/3/id" => "s05",
            "rf/4/name" => "Score 6", "rf/4/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/4/order" => 2.06, "rf/4/id" => "s06",
            "rf/5/name" => "Score 7", "rf/5/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/5/order" => 2.07, "rf/5/id" => "s07",
            "rf/6/name" => "Score 8", "rf/6/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/6/order" => 2.08, "rf/6/id" => "s08",
            "rf/7/name" => "Score 9", "rf/7/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/7/order" => 2.09, "rf/7/id" => "s09",
            "rf/8/name" => "Score 10", "rf/8/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/8/order" => 2.10, "rf/8/id" => "s10",
            "rf/9/name" => "Score 11", "rf/9/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/9/order" => 2.11, "rf/9/id" => "s11",
            "rf/10/name" => "Score 12", "rf/10/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/10/order" => 2.12, "rf/10/id" => "s12",
            "rf/11/name" => "Score 13", "rf/11/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/11/order" => 2.13, "rf/11/id" => "s13",
            "rf/12/name" => "Score 14", "rf/12/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/12/order" => 2.14, "rf/12/id" => "s14",
            "rf/13/name" => "Score 15", "rf/13/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/13/order" => 2.15, "rf/13/id" => "s15",
            "rf/14/name" => "Score 16", "rf/14/values_text" => "1. Yes\n2. No\n3. Maybe\nNo entry\n", "rf/14/order" => 2.16, "rf/14/id" => "s16",
            "rf/15/name" => "Text 4", "rf/15/order" => 5.04, "rf/15/id" => "t04",
            "rf/16/name" => "Text 5", "rf/16/order" => 5.05, "rf/16/id" => "t05",
            "rf/17/name" => "Text 6", "rf/17/order" => 5.06, "rf/17/id" => "t06",
            "rf/18/name" => "Text 7", "rf/18/order" => 5.07, "rf/18/id" => "t07",
            "rf/19/name" => "Text 8", "rf/19/order" => 5.08, "rf/19/id" => "t08",
            "rf/20/name" => "Text 9", "rf/20/order" => 5.09, "rf/20/id" => "t09",
            "rf/21/name" => "Text 10", "rf/21/order" => 5.10, "rf/21/id" => "t10",
            "rf/22/name" => "Text 11", "rf/22/order" => 5.11, "rf/22/id" => "t11"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        save_review(1, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "This is the summary",
            "comaut" => "Comments for äuthor", "compc" => "Comments for PC",
            "sco3" => 1, "sco4" => 2, "sco5" => 3, "sco6" => 0,
            "sco7" => 1, "sco8" => 2, "sco9" => 3, "sco10" => 0,
            "sco11" => 1, "sco12" => 2, "sco13" => 3, "sco14" => 0,
            "sco15" => 1, "sco16" => 3,
            "tex4" => "bobcat", "tex5" => "", "tex6" => "fishercat",
            "tex7" => "tiger", "tex8" => "leopard", "tex9" => "tremolo",
            "tex10" => "underwear", "tex11" => "",
            "ready" => true
        ]);

        xassert_search($this->u_chair, "has:sco3", "1");
        xassert_search($this->u_chair, "has:sco4", "1");
        xassert_search($this->u_chair, "has:sco5", "1");
        xassert_search($this->u_chair, "has:sco6", "");
        xassert_search($this->u_chair, "has:sco7", "1");
        xassert_search($this->u_chair, "has:sco8", "1");
        xassert_search($this->u_chair, "has:sco9", "1");
        xassert_search($this->u_chair, "has:sco10", "");
        xassert_search($this->u_chair, "has:sco11", "1");
        xassert_search($this->u_chair, "has:sco12", "1");
        xassert_search($this->u_chair, "has:sco13", "1");
        xassert_search($this->u_chair, "has:sco14", "");
        xassert_search($this->u_chair, "has:sco15", "1");
        xassert_search($this->u_chair, "has:sco16", "1");
        xassert_search($this->u_chair, "has:tex4", "1");
        xassert_search($this->u_chair, "has:tex5", "");
        xassert_search($this->u_chair, "has:tex6", "1");
        xassert_search($this->u_chair, "has:tex7", "1");
        xassert_search($this->u_chair, "has:tex8", "1");
        xassert_search($this->u_chair, "has:tex9", "1");
        xassert_search($this->u_chair, "has:tex10", "1");
        xassert_search($this->u_chair, "has:tex11", "");

        $rrow = fresh_review(1, $this->u_mgbaker);
        xassert_eqq((string) $rrow->fidval("s16"), "3");

        // Remove some fields and truncate their options
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Score 15", "rf/1/order" => 0, "rf/1/id" => "s15",
            "rf/2/name" => "Score 16", "rf/2/values_text" => "1. Yes\n2. No\nNo entry\n", "rf/2/id" => "s16",
            "rf/3/name" => "Text 10", "rf/3/order" => 0, "rf/3/id" => "t10"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Score 15", "rf/1/values_text" => "1. Yes\n2. No\nNo entry\n", "rf/1/order" => 100, "rf/1/id" => "s15",
            "rf/2/name" => "Text 10", "rf/2/order" => 101, "rf/2/id" => "t10"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        $rrow = fresh_review(1, $this->u_mgbaker);
        xassert($rrow->fidval("s15") === null || (string) $rrow->fidval("s15") === "0");
        xassert($rrow->fidval("s16") === null || (string) $rrow->fidval("s16") === "0");
        xassert($rrow->fidval("t10") === null || (string) $rrow->fidval("t10") === "");

        xassert_search($this->u_chair, "has:sco3", "1");
        xassert_search($this->u_chair, "has:sco4", "1");
        xassert_search($this->u_chair, "has:sco5", "1");
        xassert_search($this->u_chair, "has:sco6", "");
        xassert_search($this->u_chair, "has:sco7", "1");
        xassert_search($this->u_chair, "has:sco8", "1");
        xassert_search($this->u_chair, "has:sco9", "1");
        xassert_search($this->u_chair, "has:sco10", "");
        xassert_search($this->u_chair, "has:sco11", "1");
        xassert_search($this->u_chair, "has:sco12", "1");
        xassert_search($this->u_chair, "has:sco13", "1");
        xassert_search($this->u_chair, "has:sco14", "");
        xassert_search($this->u_chair, "has:sco15", "");
        xassert_search($this->u_chair, "has:sco16", "");
        xassert_search($this->u_chair, "has:tex4", "1");
        xassert_search($this->u_chair, "has:tex5", "");
        xassert_search($this->u_chair, "has:tex6", "1");
        xassert_search($this->u_chair, "has:tex7", "1");
        xassert_search($this->u_chair, "has:tex8", "1");
        xassert_search($this->u_chair, "has:tex9", "1");
        xassert_search($this->u_chair, "has:tex10", "");
        xassert_search($this->u_chair, "has:tex11", "");

        xassert_search($this->u_chair, "sco3:1", "1");
        xassert_search($this->u_chair, "sco4:2", "1");
        xassert_search($this->u_chair, "sco5:3", "1");
        xassert_search($this->u_chair, "sco6:0", "1");
        xassert_search($this->u_chair, "sco7:1", "1");
        xassert_search($this->u_chair, "sco8:2", "1");
        xassert_search($this->u_chair, "sco9:3", "1");
        xassert_search($this->u_chair, "sco10:0", "1");
        xassert_search($this->u_chair, "sco11:1", "1");
        xassert_search($this->u_chair, "sco12:2", "1");
        xassert_search($this->u_chair, "sco13:3", "1");
        xassert_search($this->u_chair, "sco14:0", "1");
        xassert_search($this->u_chair, "sco15:0", "1");
        xassert_search($this->u_chair, "sco16:0", "1");
        xassert_search($this->u_chair, "tex4:bobcat", "1");
        xassert_search($this->u_chair, "tex6:fisher*", "1");
        xassert_search($this->u_chair, "tex7:tiger", "1");
        xassert_search($this->u_chair, "tex8:leopard", "1");
        xassert_search($this->u_chair, "tex9:tremolo", "1");

        // check handling of sfields and tfields: don't lose unchanged fields
        save_review(1, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "This is the summary",
            "comaut" => "Comments for äuthor", "compc" => "Comments for PC",
            "sco11" => 2, "sco16" => 1, "tex11" => "butt",
            "ready" => true
        ]);

        xassert_search($this->u_chair, "sco3:1", "1");
        xassert_search($this->u_chair, "sco4:2", "1");
        xassert_search($this->u_chair, "sco5:3", "1");
        xassert_search($this->u_chair, "sco6:0", "1");
        xassert_search($this->u_chair, "sco7:1", "1");
        xassert_search($this->u_chair, "sco8:2", "1");
        xassert_search($this->u_chair, "sco9:3", "1");
        xassert_search($this->u_chair, "sco10:0", "1");
        xassert_search($this->u_chair, "sco11:2", "1");
        xassert_search($this->u_chair, "sco12:2", "1");
        xassert_search($this->u_chair, "sco13:3", "1");
        xassert_search($this->u_chair, "sco14:0", "1");
        xassert_search($this->u_chair, "sco15:0", "1");
        xassert_search($this->u_chair, "sco16:1", "1");
        xassert_search($this->u_chair, "comaut:author", "1");
        xassert_search($this->u_chair, "comaut:äuthor", "1");
        xassert_search($this->u_chair, "comaut:áuthor", "");
        xassert_search($this->u_chair, "tex4:bobcat", "1");
        xassert_search($this->u_chair, "tex6:fisher*", "1");
        xassert_search($this->u_chair, "tex7:tiger", "1");
        xassert_search($this->u_chair, "tex8:leopard", "1");
        xassert_search($this->u_chair, "tex9:tremolo", "1");
        xassert_search($this->u_chair, "tex11:butt", "1");

        // check handling of sfields and tfields: no changes at all
        save_review(1, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "This is the summary",
            "comaut" => "Comments for äuthor", "compc" => "Comments for PC",
            "sco13" => 3, "sco14" => 0, "sco15" => 0, "sco16" => 1,
            "tex4" => "bobcat", "tex5" => "", "tex6" => "fishercat", "tex7" => "tiger",
            "tex8" => "leopard", "tex9" => "tremolo", "tex10" => "", "tex11" => "butt",
            "ready" => true
        ]);

        xassert_search($this->u_chair, "sco3:1", "1");
        xassert_search($this->u_chair, "sco4:2", "1");
        xassert_search($this->u_chair, "sco5:3", "1");
        xassert_search($this->u_chair, "sco6:0", "1");
        xassert_search($this->u_chair, "sco7:1", "1");
        xassert_search($this->u_chair, "sco8:2", "1");
        xassert_search($this->u_chair, "sco9:3", "1");
        xassert_search($this->u_chair, "sco10:0", "1");
        xassert_search($this->u_chair, "sco11:2", "1");
        xassert_search($this->u_chair, "sco12:2", "1");
        xassert_search($this->u_chair, "sco13:3", "1");
        xassert_search($this->u_chair, "sco14:0", "1");
        xassert_search($this->u_chair, "sco15:0", "1");
        xassert_search($this->u_chair, "sco16:1", "1");
        xassert_search($this->u_chair, "tex4:bobcat", "1");
        xassert_search($this->u_chair, "tex6:fisher*", "1");
        xassert_search($this->u_chair, "tex7:tiger", "1");
        xassert_search($this->u_chair, "tex8:leopard", "1");
        xassert_search($this->u_chair, "tex9:tremolo", "1");
        xassert_search($this->u_chair, "tex11:butt", "1");

        // check handling of sfields and tfields: clear extension fields
        save_review(1, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "",
            "comaut" => "", "compc" => "", "sco12" => "",
            "sco13" => "", "sco14" => "", "sco15" => "", "sco16" => "",
            "tex4" => "", "tex5" => "", "tex6" => "", "tex7" => "",
            "tex8" => "", "tex9" => "", "tex10" => "", "tex11" => "",
            "ready" => true
        ]);

        $rrow = $this->conf->fetch_first_object("select * from PaperReview where paperId=1 and contactId=?", $this->u_mgbaker->contactId);
        xassert(!!$rrow);
        xassert($rrow->sfields === null);
        xassert($rrow->tfields === null);

        save_review(1, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "This is the summary",
            "comaut" => "Comments for äuthor", "compc" => "Comments for PC",
            "sco3" => 1, "sco4" => 2, "sco5" => 3, "sco6" => "", "sco7" => 1,
            "sco8" => 2, "sco9" => 3, "sco10" => "", "sco11" => 2,
            "sco12" => 2, "sco13" => 3, "sco14" => "", "sco15" => "", "sco16" => 1,
            "tex4" => "bobcat", "tex5" => "", "tex6" => "fishercat", "tex7" => "tiger",
            "tex8" => "leopard", "tex9" => "tremolo", "tex10" => "", "tex11" => "butt",
            "ready" => true
        ]);

        xassert_search($this->u_chair, "sco3:1", "1");
        xassert_search($this->u_chair, "sco4:2", "1");
        xassert_search($this->u_chair, "sco5:3", "1");
        xassert_search($this->u_chair, "sco6:0", "1");
        xassert_search($this->u_chair, "sco7:1", "1");
        xassert_search($this->u_chair, "sco8:2", "1");
        xassert_search($this->u_chair, "sco9:3", "1");
        xassert_search($this->u_chair, "sco10:0", "1");
        xassert_search($this->u_chair, "sco11:2", "1");
        xassert_search($this->u_chair, "sco12:2", "1");
        xassert_search($this->u_chair, "sco13:3", "1");
        xassert_search($this->u_chair, "sco14:0", "1");
        xassert_search($this->u_chair, "sco15:0", "1");
        xassert_search($this->u_chair, "sco16:1", "1");
        xassert_search($this->u_chair, "tex4:bobcat", "1");
        xassert_search($this->u_chair, "tex6:fisher*", "1");
        xassert_search($this->u_chair, "tex7:tiger", "1");
        xassert_search($this->u_chair, "tex8:leopard", "1");
        xassert_search($this->u_chair, "tex9:tremolo", "1");
        xassert_search($this->u_chair, "tex11:butt", "1");

        save_review(1, $this->u_mgbaker, [
            "ovemer" => 3, "sco15" => 2,
            "tex8" => "leopardino", "ready" => true
        ]);

        xassert_search($this->u_chair, "sco3:1", "1");
        xassert_search($this->u_chair, "sco4:2", "1");
        xassert_search($this->u_chair, "sco5:3", "1");
        xassert_search($this->u_chair, "sco6:0", "1");
        xassert_search($this->u_chair, "sco7:1", "1");
        xassert_search($this->u_chair, "sco8:2", "1");
        xassert_search($this->u_chair, "sco9:3", "1");
        xassert_search($this->u_chair, "sco10:0", "1");
        xassert_search($this->u_chair, "sco11:2", "1");
        xassert_search($this->u_chair, "sco12:2", "1");
        xassert_search($this->u_chair, "sco13:3", "1");
        xassert_search($this->u_chair, "sco14:0", "1");
        xassert_search($this->u_chair, "sco15:2", "1");
        xassert_search($this->u_chair, "sco16:1", "1");
        xassert_search($this->u_chair, "tex4:bobcat", "1");
        xassert_search($this->u_chair, "tex6:fisher*", "1");
        xassert_search($this->u_chair, "tex7:tiger", "1");
        xassert_search($this->u_chair, "tex8:leopard", "");
        xassert_search($this->u_chair, "tex8:leopardino", "1");
        xassert_search($this->u_chair, "tex9:tremolo", "1");
        xassert_search($this->u_chair, "tex11:butt", "1");

        // simplify review form
        $sx = ["has_rf" => 1];
        for ($i = 3, $ctr = 1; $i <= 16; ++$i) {
            $sx["rf/{$ctr}/id"] = sprintf("s%02d", $i);
            $sx["rf/{$ctr}/delete"] = true;
            ++$ctr;
            $sx["rf/{$ctr}/id"] = sprintf("t%02d", $i);
            $sx["rf/{$ctr}/delete"] = true;
            ++$ctr;
        }
        $sv = SettingValues::make_request($this->u_chair, $sx);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);
    }

    static function add_questions_for_response(Conf $conf) {
        $sv = SettingValues::make_request($conf->root_user(), [
            "has_rf" => 1,
            "rf/1/name" => "Questions for authors’ response",
            "rf/1/description" => "Specific questions that could affect your accept/reject decision. Remember that the authors have limited space and must respond to all reviewers.",
            "rf/1/visibility" => "au",
            "rf/1/order" => 5,
            "rf/1/id" => "t04"
        ]);
        xassert($sv->execute());
    }

    function test_body() {
        $conf = $this->conf;
        $user_chair = $this->u_chair;
        $user_mgbaker = $this->u_mgbaker;
        $user_diot = $conf->checked_user_by_email("christophe.diot@sophia.inria.fr"); // pc, red
        $user_pdruschel = $conf->checked_user_by_email("pdruschel@cs.rice.edu"); // pc

        // saving a JSON review defaults to ready
        xassert_assign($user_chair, "paper,lead\n17,pdruschel\n");
        $paper17 = $user_mgbaker->checked_paper_by_id(17);

        xassert_eqq($paper17->review_type($user_mgbaker), REVIEW_PRIMARY);
        xassert_eqq($paper17->review_type($user_diot), 0);
        xassert(!$user_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        xassert(!$user_pdruschel->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_NEVER);
        Contact::update_rights();
        xassert($user_mgbaker->can_view_authors($paper17));
        xassert($user_diot->can_view_authors($paper17));
        xassert($user_pdruschel->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_OPTIONAL);
        Contact::update_rights();
        xassert(!$user_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        xassert(!$user_pdruschel->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_UNTILREVIEW);
        Contact::update_rights();
        xassert(!$user_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        xassert(!$user_pdruschel->can_view_authors($paper17));
        $conf->save_refresh_setting("sub_blind", null);
        xassert_eqq($conf->settings["sub_blind"], Conf::BLIND_ALWAYS);

        $rrow17m = fresh_review($paper17, $user_mgbaker);
        xassert(!$rrow17m->reviewModified);

        $tf = new ReviewValues($user_mgbaker);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "No summary", "comaut" => "No comments"]));
        xassert($tf->check_and_save($paper17));

        $rrow17m = fresh_review($paper17, $user_mgbaker);
        xassert_eq($rrow17m->fidval("s01"), 2);
        xassert_eq($rrow17m->fidval("s02"), 1);
        xassert_eqq($rrow17m->fidval("t01"), "No summary\n");
        xassert_eqq($rrow17m->fidval("t02"), "No comments\n");
        xassert_eqq($rrow17m->reviewOrdinal, 1);
        xassert($rrow17m->reviewSubmitted > 0);

        xassert(!$user_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_NEVER);
        Contact::update_rights();
        xassert($user_mgbaker->can_view_authors($paper17));
        xassert($user_diot->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_OPTIONAL);
        Contact::update_rights();
        xassert(!$user_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_UNTILREVIEW);
        Contact::update_rights();
        xassert($user_mgbaker->can_view_authors($paper17));
        xassert(!$user_diot->can_view_authors($paper17));
        $conf->save_setting("sub_blind", Conf::BLIND_ALWAYS);

        // Check review diffs
        $paper18 = $user_diot->checked_paper_by_id(18);
        $tf = new ReviewValues($user_diot);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "No summary", "comaut" => "No comments"]));
        xassert($tf->check_and_save($paper18));

        $rrow18d = fresh_review($paper18, $user_diot);
        $rrow18d->set_fval_prop($conf->find_review_field("ovemer"), 3);
        $rrow18d->set_fval_prop($conf->find_review_field("papsum"), "There definitely is a summary in this position.");
        $rd = $rrow18d->prop_diff();
        xassert_eqq(ReviewDiffInfo::unparse_patch($rd->make_patch(0)),
                    '{"s01":2,"t01":"No summary\\n"}');
        xassert_eqq(ReviewDiffInfo::unparse_patch($rd->make_patch(1)),
                    '{"s01":3,"t01":"There definitely is a summary in this position."}');

        $rrow18d2 = fresh_review($paper18, $user_diot);
        xassert_eq($rrow18d2->fidval("s01"), 2);
        xassert_eq($rrow18d2->fidval("s02"), 1);
        xassert_eqq($rrow18d2->fidval("t01"), "No summary\n");
        ReviewDiffInfo::apply_patch($rrow18d2, $rd->make_patch(1));
        xassert_eq($rrow18d2->fidval("s01"), 3);
        xassert_eq($rrow18d2->fidval("s02"), 1);
        xassert_eqq($rrow18d2->fidval("t01"), "There definitely is a summary in this position.");
        ReviewDiffInfo::apply_patch($rrow18d2, $rd->make_patch(0));
        xassert_eq($rrow18d2->fidval("s01"), 2);
        xassert_eq($rrow18d2->fidval("s02"), 1);
        xassert_eqq($rrow18d2->fidval("t01"), "No summary\n");

        $tf = new ReviewValues($user_diot);
        xassert($tf->parse_json(["papsum" =>
            "Four score and seven years ago our fathers brought forth on this continent, a new nation, conceived in Liberty, and dedicated to the proposition that all men are created equal.\n\
\n\
Now we are engaged in a great civil war, testing whether that nation, or any nation so conceived and so dedicated, can long endure. We are met on a great battle-field of that war. We have come to dedicate a portion of that field, as a final resting place for those who here gave their lives that that nation might live. It is altogether fitting and proper that we should do this.\n\
\n\
But, in a larger sense, we can not dedicate -- we can not consecrate -- we can not hallow -- this ground. The brave men, living and dead, who struggled here, have consecrated it, far above our poor power to add or detract. The world will little note, nor long remember what we say here, but it can never forget what they did here. It is for us the living, rather, to be dedicated here to the unfinished work which they who fought here have thus far so nobly advanced. It is rather for us to be here dedicated to the great task remaining before us -- that from these honored dead we take increased devotion to that cause for which they gave the last full measure of devotion -- that we here highly resolve that these dead shall not have died in vain -- that this nation, under God, shall have a new birth of freedom -- and that government of the people, by the people, for the people, shall not perish from the earth.\n"]));
        xassert($tf->check_and_save($paper18));

        $rrow18d = fresh_review($paper18, $user_diot);
        $gettysburg = $rrow18d->fidval("t01");
        $rrow18d2 = clone $rrow18d;

        $gettysburg2 = str_replace("by the people", "near the people", $gettysburg);
        $rrow18d->set_fval_prop($conf->find_review_field("papsum"), $gettysburg2);
        $rd = $rrow18d->prop_diff();

        xassert_eqq($rrow18d2->fidval("t01"), $gettysburg);
        ReviewDiffInfo::apply_patch($rrow18d2, $rd->make_patch(1));
        xassert_eqq($rrow18d2->fidval("t01"), $gettysburg2);
        ReviewDiffInfo::apply_patch($rrow18d2, $rd->make_patch(0));
        xassert_eqq($rrow18d2->fidval("t01"), $gettysburg);

        // offline review parsing for UTF-8 review questions
        self::add_questions_for_response($this->conf);

        $review18A = file_get_contents(SiteLoader::resolve("test/review18A.txt"));
        $tf = (new ReviewValues($user_diot))->set_text($review18A, "review18A.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert_eqq($tf->summary_status(), MessageSet::SUCCESS);
        xassert_eqq($tf->full_feedback_text(), "Updated review #18A\n");

        $tf = (new ReviewValues($user_diot))->set_text($review18A, "review18A.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert_eqq($tf->summary_status(), MessageSet::WARNING);
        xassert_eqq($tf->full_feedback_text(), "No changes to review #18A\n");

        $rrow = fresh_review($paper18, $user_diot);
        xassert_eqq($rrow->fidval("t04"), "This is the stuff I want to add for the authors’ response.\n");

        $review18A2 = str_replace("This is the stuff", "That was the stuff",
            str_replace("authors’ response\n", "authors' response\n", $review18A));
        $tf = (new ReviewValues($user_diot))->set_text($review18A2, "review18A2.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));

        $rrow = fresh_review($paper18, $user_diot);
        xassert_eqq($rrow->fidval("t04"), "That was the stuff I want to add for the authors’ response.\n");

        $sv = SettingValues::make_request($user_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Questions for authors’ response (hidden from authors)",
            "rf/1/name_force" => 1,
            "rf/1/id" => "t04"
        ]);
        xassert($sv->execute());

        $review18A3 = str_replace("That was the stuff", "Whence the stuff",
            str_replace("authors' response\n", "authors' response (hidden from authors)\n", $review18A2));
        $tf = (new ReviewValues($user_diot))->set_text($review18A3, "review18A3.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));

        $rrow = fresh_review($paper18, $user_diot);
        xassert_eqq($rrow->fidval("t04"), "Whence the stuff I want to add for the authors’ response.\n");

        $review18A4 = file_get_contents(SiteLoader::resolve("test/review18A-4.txt"));
        $tf = (new ReviewValues($user_diot))->set_text($review18A4, "review18A-4.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));

        $rrow = fresh_review($paper18, $user_diot);
        xassert_str_ends_with($rrow->fidval("t01"), "\n==+== Want to make sure this works\n");
        xassert_eqq($rrow->fidval("t04"), "Whitherto the stuff I want to add for the authors’ response.\n");
    }

    function test_review_history() {
        $conf = $this->conf;
        $paper17 = $conf->checked_paper_by_id(17);
        $rrow17a = fresh_review($paper17, $this->u_mgbaker);
        xassert_eqq($rrow17a->fidval("s01"), 2);
        xassert_eqq($rrow17a->fidval("s02"), 1);
        xassert_eqq($rrow17a->fidval("t01"), "No summary\n");
        xassert_eqq($rrow17a->fidval("t02"), "No comments\n");

        $tf = new ReviewValues($this->u_mgbaker);
        xassert($tf->parse_json(["ovemer" => 3, "revexp" => 2, "papsum" => "This institution, perhaps one should say enterprise out of respect for which one says one need not change one's mind about a thing one has believed in, requiring public promises of one's intention to fulfill a private obligation;\n", "comaut" => "Now there are comments\n"]));
        xassert($tf->check_and_save($paper17));
        $rrow17b = fresh_review($paper17, $this->u_mgbaker);
        xassert_eqq($rrow17b->fidval("s01"), 3);
        xassert_eqq($rrow17b->fidval("s02"), 2);
        xassert_eqq($rrow17b->fidval("t01"), "This institution, perhaps one should say enterprise out of respect for which one says one need not change one's mind about a thing one has believed in, requiring public promises of one's intention to fulfill a private obligation;\n");
        xassert_eqq($rrow17b->fidval("t02"), "Now there are comments\n");
        xassert_eqq($rrow17a->fidval("s01"), 2); // no change to old version
        xassert($rrow17b->reviewModified > $rrow17a->reviewModified);
        xassert($rrow17b->reviewTime > $rrow17a->reviewTime);

        $tf = new ReviewValues($this->u_mgbaker);
        xassert($tf->parse_json(["ovemer" => 4, "revexp" => 3, "papsum" => "This institution, perhaps one should say Starship Enterprise out of respect for which one says one need not change one's mind about a thing one has believed in, requiring public promises of one's intention to fulfill a private obligation;\n", "comaut" => "Now there are comments\n"]));
        xassert($tf->check_and_save($paper17));
        $rrow17c = fresh_review($paper17, $this->u_mgbaker);
        xassert_eqq($rrow17c->fidval("s01"), 4);
        xassert_eqq($rrow17c->fidval("s02"), 3);
        xassert_eqq($rrow17c->fidval("t01"), "This institution, perhaps one should say Starship Enterprise out of respect for which one says one need not change one's mind about a thing one has believed in, requiring public promises of one's intention to fulfill a private obligation;\n");
        xassert_eqq($rrow17c->fidval("t02"), "Now there are comments\n");
        xassert($rrow17c->reviewModified > $rrow17b->reviewModified);
        xassert($rrow17c->reviewTime > $rrow17b->reviewTime);

        //$x = $conf->fetch_first_object("select * from PaperReviewHistory where paperId=17 and reviewId=? and reviewNextTime=?", $rrow17c->reviewId, $rrow17c->reviewTime);
        //error_log(json_encode($x));

        $rrow17b2 = $rrow17c->version_at($rrow17c->reviewModified - 1);
        xassert(!!$rrow17b2);
        xassert_eqq($rrow17b->fidval("s01"), $rrow17b2->fidval("s01"));
        xassert_eqq($rrow17b->fidval("s02"), $rrow17b2->fidval("s02"));
        xassert_eqq($rrow17b->fidval("t01"), $rrow17b2->fidval("t01"));
        xassert_eqq($rrow17b->fidval("t02"), $rrow17b2->fidval("t02"));

        $rrow17a2 = $rrow17c->version_at($rrow17b->reviewModified - 1);
        xassert(!!$rrow17a2);
        xassert_eqq($rrow17a->fidval("s01"), $rrow17a2->fidval("s01"));
        xassert_eqq($rrow17a->fidval("s02"), $rrow17a2->fidval("s02"));
        xassert_eqq($rrow17a->fidval("t01"), $rrow17a2->fidval("t01"));
        xassert_eqq($rrow17a->fidval("t02"), $rrow17a2->fidval("t02"));

        // restore original scores
        $tf = new ReviewValues($this->u_mgbaker);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1]));
        xassert($tf->check_and_save($paper17));
    }

    function test_load_reviews_reapplies_pending_score_diff() {
        // `load_reviews` must re-apply an uncommitted prop diff that touches a
        // `main_storage` score field without tripping over private properties.
        $conf = $this->conf;
        $paper17 = $conf->checked_paper_by_id(17, $this->u_mgbaker);
        $rrow = $paper17->review_by_user($this->u_mgbaker);
        xassert(!!$rrow);
        $s01 = $rrow->fidval("s01");

        // create a pending, uncommitted change to a score field
        $rrow->set_fval_prop($conf->find_review_field("ovemer"), $s01 + 1);
        xassert($rrow->prop_changed());

        // reloading the paper's reviews re-applies the pending change
        $paper17->load_reviews(true);
        $rrow2 = $paper17->review_by_user($this->u_mgbaker);
        xassert(!!$rrow2);
        xassert_eqq($rrow2->fidval("s01"), $s01 + 1);
        xassert($rrow2->prop_changed());
    }

    function test_failed_save_aborts_staged_props() {
        // A save that fails after review fields have been staged must revert
        // the staged changes. `Review_Page::handle_update` reloads the paper's
        // reviews after a failed save (`reload_prow`), and `load_reviews`
        // re-applies any uncommitted diff it finds; leftover staged props
        // would resurface there (and once crashed on private score columns).
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        // establish a known score while reviewing is open
        save_review(17, $this->u_mgbaker, ["ovemer" => 2, "revexp" => 1, "ready" => false], null, ["quiet" => true]);

        $paper17 = $conf->checked_paper_by_id(17, $this->u_mgbaker);
        $paper17->ensure_full_reviews();
        $rrow = $paper17->review_by_user($this->u_mgbaker);
        xassert(!!$rrow);
        xassert(!$rrow->prop_changed());
        $s01 = $rrow->fidval("s01");
        xassert_eqq($s01, 2);

        // close the reviewing deadline so the save fails after staging.
        // NB `refresh_round_settings` derives in-memory `extrev_*` deadlines
        // from `pcrev_*` ones, so save and restore all four names
        $dls = [];
        foreach (["pcrev", "extrev"] as $pfx) {
            foreach (["soft", "hard"] as $kind) {
                $dln = $pfx . "_" . $kind . ($rrow->reviewRound ? "_{$rrow->reviewRound}" : "");
                $dls[$dln] = $conf->setting($dln);
            }
        }
        $sdl = $conf->review_deadline_name($rrow->reviewRound, $rrow->reviewType, false);
        $hdl = $conf->review_deadline_name($rrow->reviewRound, $rrow->reviewType, true);
        $conf->save_refresh_setting($sdl, Conf::$now - 100);
        $conf->save_refresh_setting($hdl, Conf::$now - 100);
        xassert(!$conf->time_review($rrow->reviewRound, $rrow->reviewType, true));

        // review page equivalent: save a changed score onto the paper's rrow
        $tf = new ReviewValues($this->u_mgbaker);
        $tf->parse_qreq(new Qrequest("POST", ["ovemer" => $s01 + 1, "ready" => false]));
        xassert(!$tf->check_and_save($paper17, $rrow));
        xassert($tf->has_error());

        // the failed save must not leave uncommitted props behind
        xassert_eqq($rrow->fidval("s01"), $s01);
        xassert(!$rrow->prop_changed());

        // review page reload: reloaded reviews are clean and match the database
        $paper17->load_reviews(true);
        $rrow2 = $paper17->review_by_user($this->u_mgbaker);
        xassert(!!$rrow2);
        xassert_eqq($rrow2->fidval("s01"), $s01);
        xassert(!$rrow2->prop_changed());

        foreach ($dls as $dln => $dlv) {
            $conf->save_refresh_setting($dln, $dlv);
        }
        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    function test_review_acceptance_via_review_page() {
        // The review-request email links to the review page (with a review
        // acceptance capability); saving the review form there is how many
        // requested reviewers accept. Exercise that flow like the page does:
        // `check_and_save` on the paper's own rrow, then `load_reviews(true)`.
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        ++MailChecker::$disabled;

        $ext = Contact::make_keyed($conf, ["email" => "pageacceptor@_.com", "name" => "Page Acceptor"])->store();
        xassert(!!$ext);
        $rrid = $this->u_chair->assign_review(30, $ext, REVIEW_EXTERNAL);
        xassert(is_int($rrid) && $rrid > 0);

        $prow = $conf->checked_paper_by_id(30);
        $rrow = $prow->review_by_user($ext);
        xassert(!!$rrow);
        xassert_eqq($rrow->reviewStatus, ReviewInfo::RS_EMPTY);

        // the emailed link signs in a capability-only user
        $tok = ReviewAccept_Capability::make($rrow, true);
        xassert(!!$tok);
        $capu = Contact::make($conf);
        $capu->apply_capability_text($tok->salt);
        xassert_eqq($capu->reviewer_capability($prow), $ext->contactId);

        // saving the form with no entries accepts the request
        $tf = new ReviewValues($capu);
        $tf->parse_qreq(new Qrequest("POST", ["ready" => false]));
        xassert($tf->check_and_save($prow, $rrow));
        xassert(!$tf->has_error());
        xassert(!$rrow->prop_changed());
        $prow->load_reviews(true);
        $rrow = $prow->review_by_user($ext);
        xassert_eqq($rrow->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);

        // now the external reviewing deadline passes (`refresh_round_settings`
        // derives in-memory `extrev_*` deadlines from `pcrev_*` ones, so save
        // and restore all four names)
        $dls = [];
        foreach (["pcrev", "extrev"] as $pfx) {
            foreach (["soft", "hard"] as $kind) {
                $dln = $pfx . "_" . $kind . ($rrow->reviewRound ? "_{$rrow->reviewRound}" : "");
                $dls[$dln] = $conf->setting($dln);
            }
        }
        $sdl = $conf->review_deadline_name($rrow->reviewRound, $rrow->reviewType, false);
        $hdl = $conf->review_deadline_name($rrow->reviewRound, $rrow->reviewType, true);
        $conf->save_refresh_setting($sdl, Conf::$now - 100);
        $conf->save_refresh_setting($hdl, Conf::$now - 100);

        // `api/acceptreview` deliberately still works after the deadline...
        $xqreq = new Qrequest("POST", ["r" => (string) $rrow->reviewId]);
        $result = RequestReview_API::acceptreview($capu, $xqreq, $prow);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);

        // ...but a review form save, entered scores and all, is rejected;
        // the rejection must leave the in-memory reviews clean, because the
        // page reloads them to print the response (this is the acceptance
        // scenario that crashed in production)
        $tf = new ReviewValues($capu);
        $tf->parse_qreq(new Qrequest("POST", ["ovemer" => 2, "revexp" => 2, "ready" => false]));
        $rrow = $prow->review_by_user($ext);
        xassert(!$tf->check_and_save($prow, $rrow));
        xassert($tf->has_error());
        xassert(!$rrow->prop_changed());
        $prow->load_reviews(true);
        $rrow = $prow->review_by_user($ext);
        xassert_eqq($rrow->fidval("s01"), null);
        xassert(!$rrow->prop_changed());
        xassert_eqq($rrow->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);

        // clean up
        --MailChecker::$disabled;
        foreach ($dls as $dln => $dlv) {
            $conf->save_refresh_setting($dln, $dlv);
        }
        $this->u_chair->assign_review(30, $ext, 0);
        xassert(!$prow->fresh_review_by_user($ext));
        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    function test_review_capability_conflict() {
        // A review-accept capability for an external reviewer lends that
        // reviewer's role and is NOT confined (confinement is PC-only): the
        // holder sees exactly what the signed-in external account sees on the
        // paper. Unconflicted that includes other reviews; conflicted the
        // conflict -- not the token -- walls off other reviews, identities,
        // and reviewer comments, for the link just as for the account.
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        ++MailChecker::$disabled;

        // paper 17 has a submitted PC review and a reviewer-only comment
        $rrow17m = save_review(17, $this->u_mgbaker, ["ovemer" => 2, "revexp" => 1, "ready" => true], null, ["quiet" => true]);
        xassert($rrow17m && $rrow17m->reviewStatus >= ReviewInfo::RS_COMPLETED);
        $prow = $conf->checked_paper_by_id(17);
        $j = call_api("=comment", $this->u_mgbaker, ["c" => "new", "text" => "Reviewers only", "visibility" => "rev"], $prow);
        xassert($j->ok);
        $cid = $j->comment->cid;

        // an external reviewer submits a review using the emailed link
        $ext = Contact::make_keyed($conf, ["email" => "capconflict@_.com", "name" => "Cap Conflict"])->store();
        xassert(!!$ext);
        $rrid = $this->u_chair->assign_review(17, $ext, REVIEW_EXTERNAL);
        xassert(is_int($rrid) && $rrid > 0);
        $prow = $conf->checked_paper_by_id(17);
        $rrow = $prow->review_by_user($ext);
        xassert(!!$rrow);
        $tok = ReviewAccept_Capability::make($rrow, true);
        xassert(!!$tok);
        $capu = Contact::make($conf);
        $capu->apply_capability_text($tok->salt);
        xassert_eqq($capu->reviewer_capability($prow), $ext->contactId);
        $tf = new ReviewValues($capu);
        $tf->parse_qreq(new Qrequest("POST", ["ovemer" => 2, "revexp" => 2, "ready" => true]));
        xassert($tf->check_and_save($prow, $rrow));

        // unconflicted: the external link is not confined, so account and
        // link alike see the paper, their own review, and -- since the
        // external reviewer may -- the other review, its identity, and the
        // reviewer comment
        $prow = $conf->checked_paper_by_id(17);
        $rrow = $prow->review_by_user($ext);
        $rrow17m = $prow->review_by_user($this->u_mgbaker);
        $crow = $prow->comment_by_id($cid);
        xassert($rrow->reviewStatus >= ReviewInfo::RS_COMPLETED);
        foreach ([$ext, $capu] as $u) {
            xassert($u->can_view_paper($prow));
            xassert($u->can_view_review($prow, $rrow));
            xassert($u->can_view_review($prow, $rrow17m));
            xassert($u->can_view_review_identity($prow, $rrow17m));
            xassert($u->can_view_comment($prow, $crow));
        }

        // the chair records a conflict for the external reviewer
        xassert_assign($this->u_chair, "paper,action,email,conflict\n17,conflict,capconflict@_.com,pinned conflicted\n");
        xassert($conf->checked_paper_by_id(17)->has_conflict($ext));
        $capu = Contact::make($conf);
        $capu->apply_capability_text($tok->salt);
        xassert_eqq($capu->reviewer_capability(17), $ext->contactId);

        // conflicted, signed in: the reviewer keeps the paper and their own
        // review, but not other reviews or comments -- however loaded
        foreach ([$conf->checked_paper_by_id(17), $ext->checked_paper_by_id(17)] as $xprow) {
            $rrow = $xprow->review_by_user($ext);
            xassert(!!$rrow);
            $rrow17m = $xprow->review_by_user($this->u_mgbaker);
            $crow = $xprow->comment_by_id($cid);
            xassert($ext->can_view_paper($xprow));
            xassert($ext->is_my_review($rrow));
            xassert($ext->can_view_review($xprow, $rrow));
            xassert(!$ext->can_view_review($xprow, $rrow17m));
            xassert(!$ext->can_view_comment($xprow, $crow));
            $whynot = $ext->perm_view_review($xprow, $rrow17m);
            xassert($whynot && isset($whynot["conflict"]));
        }
        $j = call_api("review", $ext, ["p" => 17, "r" => $rrow17m->reviewId]);
        xassert(!$j->ok);
        $j = call_api("review", $ext, ["p" => 17, "r" => $rrow->reviewId]);
        xassert($j->ok);
        xassert_eqq($j->review->rid, $rrow->reviewId);
        $j = call_api("comments", $ext, ["p" => 17]);
        xassert($j->ok);
        xassert_eqq($j->comments, []);

        // conflicted, via the review-accept link: the capability confers no
        // more than the signed-in conflicted account -- crucially not the
        // other reviews, their identities, or the reviewer-only comment --
        // however the paper is loaded
        foreach ([$conf->checked_paper_by_id(17), $capu->checked_paper_by_id(17)] as $xprow) {
            $rrow17m = $xprow->review_by_user($this->u_mgbaker);
            $crow = $xprow->comment_by_id($cid);
            xassert(!$capu->can_view_review($xprow, $rrow17m));
            xassert(!$capu->can_view_review_identity($xprow, $rrow17m));
            xassert(!$capu->can_view_comment($xprow, $crow));
        }
        $j = call_api("review", $capu, ["p" => 17, "r" => $rrow17m->reviewId]);
        xassert(!$j->ok);
        xassert(!isset($j->review));
        $j = call_api("comments", $capu, ["p" => 17]);
        xassert(!$j->ok || $j->comments === []);

        // clean up
        --MailChecker::$disabled;
        xassert_assign($this->u_chair, "paper,action,email\n17,clearconflict,capconflict@_.com\n");
        $prow = $conf->checked_paper_by_id(17);
        xassert(!$prow->has_conflict($ext));
        $j = call_api("=comment", $this->u_mgbaker, ["c" => (string) $cid, "delete" => 1], $prow);
        xassert($j->ok);
        $prow->fresh_review_by_user($ext)->delete($this->u_chair, ["no_rights" => true]);
        xassert(!$prow->fresh_review_by_user($ext));
        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    function test_review_rating_via_link() {
        // Ratings made through a review-accept link, without signing in,
        // belong to the link's reviewer: two link holders must not share
        // (and overwrite) one rating.
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $rev_ratings = $conf->setting("rev_ratings");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("rev_ratings", 1);
        Contact::update_rights();
        ++MailChecker::$disabled;
        $rreq = ["ovemer" => 2, "revexp" => 1, "ready" => true];

        // paper 17 has a submitted PC review
        $rrow17m = save_review(17, $this->u_mgbaker, $rreq, null, ["quiet" => true]);
        xassert($rrow17m && $rrow17m->reviewStatus >= ReviewInfo::RS_COMPLETED);
        $rid = $rrow17m->reviewId;

        // two external reviewers submit reviews through their emailed links
        $ext = $capu = [];
        foreach (["ratelink1@_.com", "ratelink2@_.com"] as $i => $email) {
            $ext[$i] = Contact::make_keyed($conf, ["email" => $email])->store();
            xassert(!!$ext[$i]);
            $this->u_chair->assign_review(17, $ext[$i], REVIEW_EXTERNAL);
            $prow = $conf->checked_paper_by_id(17);
            $rrow = $prow->checked_review_by_user($ext[$i]);
            $tok = ReviewAccept_Capability::make($rrow, true);
            $capu[$i] = Contact::make($conf);
            $capu[$i]->apply_capability_text($tok->salt);
            xassert_eqq($capu[$i]->contactId, 0);
            $rrow = save_review($prow, $capu[$i], $rreq, $rrow, ["quiet" => true]);
            xassert($rrow->reviewStatus >= ReviewInfo::RS_COMPLETED);
        }

        // the first link holder rates the PC review
        $j = call_api("=reviewrating", $capu[0], ["p" => 17, "r" => $rid, "user_rating" => "good"]);
        xassert($j->ok);
        xassert_eqq($j->user_rating, "good");

        // the second sees no rating of their own, and rating adds a rating
        $j = call_api("reviewrating", $capu[1], ["p" => 17, "r" => $rid]);
        xassert($j->ok);
        xassert_eqq($j->user_rating, "none");
        $j = call_api("=reviewrating", $capu[1], ["p" => 17, "r" => $rid, "user_rating" => "wrong"]);
        xassert($j->ok);
        xassert_eqq($j->user_rating, "wrong");
        xassert_eqq($j->ratings, ["good", "wrong"]);

        // the first link holder's rating survives, and is the reviewer's
        $j = call_api("reviewrating", $capu[0], ["p" => 17, "r" => $rid]);
        xassert_eqq($j->user_rating, "good");
        $j = call_api("review", $capu[0], ["p" => 17, "r" => $rid]);
        xassert_eqq($j->review->user_rating, "good");
        $j = call_api("reviewrating", $ext[1], ["p" => 17, "r" => $rid]);
        xassert_eqq($j->user_rating, "wrong");
        $ratings = function () use ($conf, $rid) {
            $r = $conf->checked_paper_by_id(17)->fresh_review_by_id($rid)->ratings();
            ksort($r);
            return $r;
        };
        xassert_eqq($ratings(), [$ext[0]->contactId => 1, $ext[1]->contactId => 64]);

        // another account presenting the second link changes the second
        // reviewer's rating rather than adding its own
        $other = Contact::make_keyed($conf, ["email" => "ratelink4@_.com"])->store();
        xassert(!!$other);
        $j = call_api("reviewrating", $other, ["p" => 17, "r" => $rid]);
        xassert(!$j->ok);
        $other->apply_capability_text($tok->salt);
        xassert_eqq($other->reviewer_capability(17), $ext[1]->contactId);
        $j = call_api("reviewrating", $other, ["p" => 17, "r" => $rid]);
        xassert($j->ok);
        xassert_eqq($j->user_rating, "wrong");
        $j = call_api("=reviewrating", $other, ["p" => 17, "r" => $rid, "user_rating" => "vague"]);
        xassert($j->ok);
        xassert_eqq($j->user_rating, "vague");
        xassert_eqq($ratings(), [$ext[0]->contactId => 1, $ext[1]->contactId => 8]);
        $other->clear_capabilities();

        // ...but a PC member presenting the link rates as themselves
        $pc = $conf->fresh_user_by_email("floyd@ee.lbl.gov");
        $pc->apply_capability_text($tok->salt);
        $j = call_api("=reviewrating", $pc, ["p" => 17, "r" => $rid, "user_rating" => "short"]);
        xassert($j->ok);
        xassert_eqq($j->user_rating, "short");
        xassert_eqq($ratings(), [$pc->contactId => 4, $ext[0]->contactId => 1, $ext[1]->contactId => 8]);

        // clean up
        --MailChecker::$disabled;
        $conf->qe("delete from ReviewRating where paperId=17");
        foreach ($ext as $u) {
            $prow->fresh_review_by_user($u)->delete($this->u_chair, ["no_rights" => true]);
            xassert(!$prow->fresh_review_by_user($u));
        }
        $conf->save_refresh_setting("rev_open", $rev_open);
        $conf->save_refresh_setting("rev_ratings", $rev_ratings);
        Contact::update_rights();
    }

    function test_review_rating_via_token() {
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $rev_ratings = $conf->setting("rev_ratings");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("rev_ratings", 1);
        Contact::update_rights();
        ++MailChecker::$disabled;
        $rreq = ["ovemer" => 2, "revexp" => 1, "ready" => true];

        $rrowm = save_review(17, $this->u_mgbaker, $rreq, null, ["quiet" => true]);
        $ext = Contact::make_keyed($conf, ["email" => "ratetoken1@_.com"])->store();
        xassert(!!$ext);
        $this->u_chair->assign_review(17, $ext, REVIEW_EXTERNAL, ["token" => true]);
        $token = $conf->checked_paper_by_id(17)->checked_review_by_user($ext)->reviewToken;
        xassert($token > 0);

        // a user without an account here submits the review using its token
        $u = Contact::make_keyed($conf, ["email" => "ratetoken2@_.com"]);
        xassert_eqq($u->contactId, 0);
        $u->change_review_token($token, true);
        $prow = $conf->paper_by_id(17, $u);
        $rrow = save_review($prow, $u, $rreq, $prow->review_by_token($token), ["quiet" => true]);
        xassert($rrow->reviewStatus >= ReviewInfo::RS_COMPLETED);

        // their rating of another review belongs to the token's reviewer
        $j = call_api("=reviewrating", $u, ["p" => 17, "r" => $rrowm->reviewId, "user_rating" => "good"]);
        xassert($j->ok);
        xassert_eqq($j->user_rating ?? null, "good");
        $j = call_api("reviewrating", $ext, ["p" => 17, "r" => $rrowm->reviewId]);
        xassert_eqq($j->user_rating ?? null, "good");
        xassert_eqq($conf->checked_paper_by_id(17)->fresh_review_by_id($rrowm->reviewId)->ratings(),
                    [$ext->contactId => 1]);

        // clean up
        --MailChecker::$disabled;
        $conf->qe("delete from ReviewRating where paperId=17");
        $conf->checked_paper_by_id(17)->fresh_review_by_user($ext)->delete($this->u_chair, ["no_rights" => true]);
        $conf->save_refresh_setting("rev_open", $rev_open);
        $conf->save_refresh_setting("rev_ratings", $rev_ratings);
        Contact::update_rights();
    }

    function test_reassign_preserves_review_history() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        $paper17 = $conf->checked_paper_by_id(17);

        // give the review some content history
        save_review($paper17, $this->u_mgbaker, ["ovemer" => 4], null, ["quiet" => true]);
        save_review($paper17, $this->u_mgbaker, ["ovemer" => 2], null, ["quiet" => true]);

        $rrow = fresh_review($paper17, $this->u_mgbaker);
        $rid = $rrow->reviewId;
        $orig_type = $rrow->reviewType;
        $orig_time = $rrow->reviewTime;
        $nhist = $conf->fetch_ivalue("select count(*) from PaperReviewHistory where paperId=17 and reviewId=?", $rid);
        xassert($nhist > 0);
        xassert_eqq($orig_time, $conf->fetch_ivalue("select max(reviewNextTime) from PaperReviewHistory where paperId=17 and reviewId=?", $rid));

        // changing the review type goes through assign_review's UPDATE path, but
        // must not bump reviewTime or record history, so the content-history
        // chain stays navigable
        $newtype = $orig_type === REVIEW_PC ? REVIEW_PRIMARY : REVIEW_PC;
        $this->u_chair->assign_review(17, $this->u_mgbaker, $newtype);
        $rrow2 = fresh_review($paper17, $this->u_mgbaker);
        xassert_eqq($rrow2->reviewType, $newtype);
        xassert_eqq($rrow2->reviewTime, $orig_time);
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperReviewHistory where paperId=17 and reviewId=?", $rid), $nhist);
        $earlier = $rrow2->version_at($rrow2->reviewModified - 1);
        xassert(!!$earlier);

        // restore the original assignment
        $this->u_chair->assign_review(17, $this->u_mgbaker, $orig_type);
        $rrow3 = fresh_review($paper17, $this->u_mgbaker);
        xassert_eqq($rrow3->reviewType, $orig_type);
        xassert_eqq($rrow3->reviewTime, $orig_time);
    }

    function test_delete_delegate_updates_secondary_delegation() {
        $conf = $this->conf;
        $paper3 = $conf->checked_paper_by_id(3);
        xassert(!$paper3->review_by_user($this->u_floyd));

        // chair assigns floyd a secondary review; floyd must submit it
        $this->u_chair->assign_review(3, $this->u_floyd, REVIEW_SECONDARY);
        $sec = fresh_review($paper3, $this->u_floyd);
        xassert_eqq($sec->reviewType, REVIEW_SECONDARY);
        xassert_eqq($sec->reviewNeedsSubmit, 1);

        // floyd delegates by requesting an external review; the secondary is now
        // covered by the delegate and needn't be submitted
        $ext_user = Contact::make_keyed($conf, ["email" => "delegate3@_.com", "name" => "Del Egate"])->store();
        $this->u_floyd->assign_review(3, $ext_user, REVIEW_EXTERNAL);
        $ext = fresh_review($paper3, $ext_user);
        xassert_eqq($ext->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($ext->requestedBy, $this->u_floyd->contactId);
        $sec = fresh_review($paper3, $this->u_floyd);
        xassert_eqq($sec->reviewNeedsSubmit, -1);

        // deleting the delegate review must recompute the delegator's status:
        // with no delegate left, the secondary needs submitting again
        $this->u_chair->assign_review(3, $ext_user, 0);
        xassert(!$paper3->fresh_review_by_id($ext->reviewId));
        $sec = fresh_review($paper3, $this->u_floyd);
        xassert_eqq($sec->reviewNeedsSubmit, 1);

        // clean up: remove the secondary review
        $this->u_chair->assign_review(3, $this->u_floyd, 0);
        xassert(!fresh_review($paper3, $this->u_floyd));
    }

    // The activity-log messages emitted by `Contact::assign_review()` are a
    // stable, user-visible format. Pin them for new assignments, self
    // assignments, review-type changes, and named rounds.
    function test_assign_review_log_message() {
        $conf = $this->conf;
        $r1 = $conf->round_number("R1");
        xassert($r1 > 0);
        // return the most recent log line for a given review
        $last_log = function ($pid, $rid) use ($conf) {
            return $conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
                $pid, "Review {$rid} %");
        };

        // new external assignment in a named round
        $ext1 = Contact::make_keyed($conf, ["email" => "logext1@_.com", "name" => "Log Ext One"])->store();
        $rid1 = $this->u_chair->assign_review(26, $ext1, REVIEW_EXTERNAL, ["round_number" => $r1]);
        xassert($rid1 > 0);
        xassert_eqq($last_log(26, $rid1), "Review {$rid1} assigned: external, round R1");

        // new external assignment in the unnamed round -> no round suffix
        $ext2 = Contact::make_keyed($conf, ["email" => "logext2@_.com", "name" => "Log Ext Two"])->store();
        $rid2 = $this->u_chair->assign_review(26, $ext2, REVIEW_EXTERNAL, ["round_number" => 0]);
        xassert($rid2 > 0);
        xassert_eqq($last_log(26, $rid2), "Review {$rid2} assigned: external");

        // PC self-assignment (unnamed round)
        $rid3 = $this->u_mgbaker->assign_review(27, $this->u_mgbaker, REVIEW_PC,
            ["selfassign" => true, "round_number" => 0]);
        xassert($rid3 > 0);
        xassert_eqq($last_log(27, $rid3), "Review {$rid3} self-assigned: PC");

        // changing a review's type (unnamed round) reports old and new type
        $this->u_chair->assign_review(27, $this->u_mgbaker, REVIEW_PRIMARY);
        xassert_eqq($last_log(27, $rid3), "Review {$rid3} changed: PC to primary");

        // changing a review's type within a named round keeps the round on both
        // sides when the round is passed along with the retype
        $rid4 = $this->u_chair->assign_review(28, $this->u_mgbaker, REVIEW_PRIMARY,
            ["round_number" => $r1]);
        xassert($rid4 > 0);
        xassert_eqq($last_log(28, $rid4), "Review {$rid4} assigned: primary, round R1");
        $this->u_chair->assign_review(28, $this->u_mgbaker, REVIEW_SECONDARY,
            ["round_number" => $r1]);
        xassert_eqq($last_log(28, $rid4), "Review {$rid4} changed: primary, round R1 to secondary, round R1");

        // changing only the round reports the old round on the "from" side and
        // the new round on the "to" side
        $r2 = $conf->round_number("R2");
        $this->u_chair->assign_review(28, $this->u_mgbaker, REVIEW_SECONDARY,
            ["round_number" => $r2]);
        xassert_eqq($last_log(28, $rid4), "Review {$rid4} changed: secondary, round R1 to secondary, round R2");

        // clean up so later tests see papers 26-28 unreviewed
        $this->u_chair->assign_review(26, $ext1, 0);
        $this->u_chair->assign_review(26, $ext2, 0);
        $this->u_chair->assign_review(27, $this->u_mgbaker, 0);
        $this->u_chair->assign_review(28, $this->u_mgbaker, 0);
        xassert(ConfInvariants::test_all($conf));
    }

    function test_assign_review_random_id() {
        $conf = $this->conf;
        $conf->save_refresh_setting("random_pids", 1);

        // assigning reviews now routes through save_prop's DatabaseIDRandomizer
        // path; each review must still be created correctly, and at least one
        // gets a non-sequential (random) reviewId
        $prev_max = $conf->fetch_ivalue("select max(reviewId) from PaperReview");
        $created = [];
        $random = false;
        for ($i = 0; $i !== 20 && !$random; ++$i) {
            $u = Contact::make_keyed($conf, ["email" => "randrev{$i}@_.com", "name" => "Rand Rev {$i}"])->store();
            $rid = $this->u_chair->assign_review(15, $u, REVIEW_EXTERNAL);
            xassert($rid > 0);
            $rrow = $conf->checked_paper_by_id(15)->fresh_review_by_id($rid);
            xassert(!!$rrow);
            if ($rrow) {
                xassert_eqq($rrow->contactId, $u->contactId);
                xassert_eqq($rrow->reviewType, REVIEW_EXTERNAL);
            }
            $created[] = [$u, $rid];
            $random = $random || $rid !== $prev_max + 1;
            $prev_max = max($prev_max, $rid);
        }
        xassert($random);

        // clean up
        foreach ($created as [$u, $rid]) {
            $this->u_chair->assign_review(15, $u, 0);
        }
        $conf->save_refresh_setting("random_pids", null);
        $conf->id_randomizer()->cleanup();
    }

    function test_review_visibility() {
        $conf = $this->conf;
        $paper17 = $conf->checked_paper_by_id(17);
        $rrow17m = fresh_review($paper17, $this->u_mgbaker);

        // check some review visibility policies
        $user_external = Contact::make_keyed($conf, ["email" => "external@_.com", "name" => "External Reviewer"])->store();
        assert(!!$user_external);
        $this->u_mgbaker->assign_review(17, $user_external, REVIEW_EXTERNAL,
            ["round_number" => $conf->round_number("R2")]);
        xassert(!$user_external->can_view_review($paper17, $rrow17m));
        xassert(!$user_external->can_view_review_identity($paper17, $rrow17m));
        xassert(!$this->u_mjh->can_view_review($paper17, $rrow17m));
        $conf->save_setting("viewrev_ext", -1);
        $conf->save_setting("viewrevid_ext", -1);
        save_review(17, $user_external, [
            "ovemer" => 2, "revexp" => 1, "papsum" => "Hi", "comaut" => "Bye", "ready" => true
        ]);
        MailChecker::check_db("test06-17external");
        xassert(!$user_external->can_view_review($paper17, $rrow17m));
        xassert(!$user_external->can_view_review_identity($paper17, $rrow17m));
        $conf->save_setting("viewrev_ext", null);
        xassert($user_external->can_view_review($paper17, $rrow17m));
        xassert(!$user_external->can_view_review_identity($paper17, $rrow17m));
        $conf->save_setting("viewrevid_ext", null);
        xassert($user_external->can_view_review($paper17, $rrow17m));
        xassert($user_external->can_view_review_identity($paper17, $rrow17m));

        // per-round review visibility
        $tf = new ReviewValues($this->u_lixia);
        xassert($tf->parse_json(["ovemer" => 2, "revexp" => 1, "papsum" => "Radical", "comaut" => "Nonradical"]));
        xassert($tf->check_and_save($paper17));
        MailChecker::check_db("test06-17lixia");
        $rrow17h = fresh_review($paper17, $this->u_lixia);
        $rrow17x = fresh_review($paper17, $user_external);
        xassert_eqq($rrow17m->reviewRound, $conf->round_number("R2"));
        xassert_eqq($rrow17h->reviewRound, $conf->round_number("R1"));
        xassert_eqq($rrow17x->reviewRound, $conf->round_number("R2"));
        Contact::update_rights();

        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17x));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17h));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17x));
        xassert($user_external->can_view_review($paper17, $rrow17m));
        xassert($user_external->can_view_review($paper17, $rrow17h));
        xassert($user_external->can_view_review($paper17, $rrow17x));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17x));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17x));
        xassert($user_external->can_view_review_identity($paper17, $rrow17m));
        xassert($user_external->can_view_review_identity($paper17, $rrow17h));
        xassert($user_external->can_view_review_identity($paper17, $rrow17x));

        // check the settings page works for round tags
        xassert_eqq($conf->assignment_round(false), 0);
        xassert_eqq($conf->assignment_round(true), 0);
        xassert_eqq($conf->setting_data("rev_roundtag"), null);
        xassert_eqq($conf->setting_data("extrev_roundtag"), null);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_default_round" => "R1"
        ]);
        xassert($sv->execute());
        xassert_eqq($conf->assignment_round(false), 1);
        xassert_eqq($conf->assignment_round(true), 1);
        xassert_eqq($conf->setting_data("rev_roundtag"), "R1");
        xassert_eqq($conf->setting_data("extrev_roundtag"), null);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_default_round" => "R3",
            "review_default_external_round" => "unnamed"
        ]);
        xassert($sv->execute());
        xassert_eqq($conf->assignment_round(false), 3);
        xassert_eqq($conf->assignment_round(true), 0);
        xassert_eqq($conf->setting_data("tag_rounds"), "R1 R2 R3");
        xassert_eqq($conf->setting_data("rev_roundtag"), "R3");
        xassert_eqq($conf->setting_data("extrev_roundtag"), "unnamed");
        $sv = SettingValues::make_request($this->u_chair, [
            "review_default_external_round" => "default"
        ]);
        xassert($sv->execute());
        xassert_eqq($conf->assignment_round(false), 3);
        xassert_eqq($conf->assignment_round(true), 3);
        xassert_eqq($conf->setting_data("rev_roundtag"), "R3");
        xassert_eqq($conf->setting_data("extrev_roundtag"), null);
        $sv = SettingValues::make_request($this->u_chair, [
            "review_default_round" => "unnamed"
        ]);
        xassert($sv->execute());
        xassert_eqq($conf->assignment_round(false), 0);
        xassert_eqq($conf->assignment_round(true), 0);
        xassert_eqq($conf->setting_data("rev_roundtag"), null);
        xassert_eqq($conf->setting_data("extrev_roundtag"), null);

        $this->save_round_settings(["R1" => ["viewrev_ext" => -1, "viewrevid_ext" => -1]]);
        Contact::update_rights();

        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17x));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17h));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17x));
        xassert($user_external->can_view_review($paper17, $rrow17m));
        xassert(!$user_external->can_view_review($paper17, $rrow17h));
        xassert($user_external->can_view_review($paper17, $rrow17x));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17x));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17x));
        xassert($user_external->can_view_review_identity($paper17, $rrow17m));
        xassert(!$user_external->can_view_review_identity($paper17, $rrow17h));
        xassert($user_external->can_view_review_identity($paper17, $rrow17x));
        xassert_search($this->u_chair, "re:mgbaker", "1 13 17");
        xassert_search($this->u_lixia, "re:mgbaker", "1 13 17");

        // Extrev cannot view R1; PC cannot view R2
        $this->save_round_settings(["R1" => ["viewrev_ext" => -1, "viewrevid_ext" => -1], "R2" => ["viewrev" => -1]]);
        Contact::update_rights();

        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17h));
        xassert(!$this->u_mgbaker->can_view_review($paper17, $rrow17x));
        xassert(!$this->u_lixia->can_view_review($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17h));
        xassert(!$this->u_lixia->can_view_review($paper17, $rrow17x));
        xassert($user_external->can_view_review($paper17, $rrow17m));
        xassert(!$user_external->can_view_review($paper17, $rrow17h));
        xassert($user_external->can_view_review($paper17, $rrow17x));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17x));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17x));
        xassert($user_external->can_view_review_identity($paper17, $rrow17m));
        xassert(!$user_external->can_view_review_identity($paper17, $rrow17h));
        xassert($user_external->can_view_review_identity($paper17, $rrow17x));
        xassert_search($this->u_chair, "re:mgbaker", "1 13 17");
        xassert_search($this->u_lixia, "re:mgbaker", "1 13 17");

        // Extrev cannot view R1; PC cannot view R2 identity
        $this->save_round_settings(["R1" => ["viewrev_ext" => -1, "viewrevid_ext" => -1], "R2" => ["viewrevid" => -1]]);
        Contact::update_rights();

        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review($paper17, $rrow17x));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17h));
        xassert($this->u_lixia->can_view_review($paper17, $rrow17x));
        xassert($user_external->can_view_review($paper17, $rrow17m));
        xassert(!$user_external->can_view_review($paper17, $rrow17h));
        xassert($user_external->can_view_review($paper17, $rrow17x));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17h));
        xassert($this->u_mgbaker->can_view_review_identity($paper17, $rrow17x));
        xassert(!$this->u_lixia->can_view_review_identity($paper17, $rrow17m));
        xassert($this->u_lixia->can_view_review_identity($paper17, $rrow17h));
        xassert(!$this->u_lixia->can_view_review_identity($paper17, $rrow17x));
        xassert($user_external->can_view_review_identity($paper17, $rrow17m));
        xassert(!$user_external->can_view_review_identity($paper17, $rrow17h));
        xassert($user_external->can_view_review_identity($paper17, $rrow17x));
        xassert_search($this->u_chair, "re:mgbaker", "1 13 17");
        xassert_search($this->u_lixia, "re:mgbaker", "1");

        $this->conf->save_refresh_setting("round_settings", null);
        Contact::update_rights();
    }

    function print_scores() {
        $result = $this->conf->qe("select paperId, group_concat(s01), group_concat(s02) from PaperReview where reviewSubmitted>0 group by paperId");
        while (($row = $result->fetch_row())) {
            fwrite(STDOUT, sprintf("%-5s %-12s %s\n", ...$row));
        }
        Dbl::free($result);
    }

    function test_search_ranges() {
        $user_external = $this->conf->checked_user_by_email("external@_.com");
        $user_pdruschel = $this->conf->checked_user_by_email("pdruschel@cs.rice.edu");
        $user_danzig = $this->conf->checked_user_by_email("peter.danzig@usc.edu");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01", "rf/1/values_text" => "1. Reject\n2. Weak reject\n3. Weak accept\n4. Accept\n5. Strong accept\n", "rf/1/required" => 0
        ]);
        xassert($sv->execute());
        xassert_eqq($this->conf->checked_review_field("s01")->required, false);

        save_review(17, $user_external, [
            "ovemer" => 1
        ]);
        xassert_search($this->u_chair, "17 ovemer:2<=1", "");
        xassert_search($this->u_chair, "17 ovemer:=1<=1", "17");
        xassert_search($this->u_chair, "17 ovemer=1<=1", "17");

        save_review(17, $user_pdruschel, [
            "ready" => true, "ovemer" => 1, "revexp" => 1
        ]);
        xassert_search($this->u_chair, "17 ovemer:2<=1", "17");
        xassert_search($this->u_chair, "17 ovemer:=2<=1", "17");
        xassert_search($this->u_chair, "17 ovemer:1<=1", "17");
        xassert_search($this->u_chair, "17 ovemer:=1<=1", "");
        xassert_search($this->u_chair, "17 ovemer=1<=1", "");

        save_review(19, $this->u_lixia, ["ready" => true, "ovemer" => 2, "revexp" => 2]);
        save_review(19, $user_danzig, ["ready" => true, "ovemer" => 3, "revexp" => 2]);
        save_review(19, $user_pdruschel, ["ready" => true, "ovemer" => 4, "revexp" => 3]);
        save_review(20, $this->u_lixia, ["ready" => true, "ovemer" => 1, "revexp" => 1]);
        save_review(20, $user_danzig, ["ready" => true, "ovemer" => 4, "revexp" => 1]);
        save_review(20, $user_pdruschel, ["ready" => true, "ovemer" => 5, "revexp" => 1]);
        save_review(21, $this->u_lixia, ["ready" => true, "ovemer" => 0, "revexp" => 3]);
        save_review(21, $user_danzig, ["ready" => true, "ovemer" => 4, "revexp" => 3]);
        save_review(21, $user_pdruschel, ["ready" => true, "ovemer" => 5, "revexp" => 3]);

        // Submitted reviews:
        // pid   ovemer       revexp
        // 1     3            1
        // 17    2,2,1,1      1,1,1,1
        // 18    2            1
        // 19    2,3,4        2,2,3
        // 20    1,4,5        1,1,1
        // 21    none,4,5     3,3,3

        xassert_search($this->u_chair, "ovemer:1", "17 20");
        xassert_search($this->u_chair, "ovemer:2", "17 18 19");
        xassert_search($this->u_chair, "ovemer:3", "1 19");
        xassert_search($this->u_chair, "ovemer:4", "19 20 21");
        xassert_search($this->u_chair, "ovemer:5", "20 21");
        xassert_search($this->u_chair, "ovemer:empty", "21");

        xassert_search($this->u_chair, "ovemer:any ovemer:none:1", "1 18 19 21");
        xassert_search($this->u_chair, "ovemer:any ovemer:=0:1", "1 18 19 21");
        xassert_search($this->u_chair, "ovemer:>1:1", "17");
        xassert_search($this->u_chair, "ovemer:>2:1", "");
        xassert_search($this->u_chair, "ovemer:any ovemer:<2:1", "1 18 19 20 21");
        xassert_search($this->u_chair, "ovemer:any ovemer:≤2:1", "1 17 18 19 20 21");

        xassert_search($this->u_chair, "ovemer:any:1..2", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:all:1..2", "17 18");
        xassert_search($this->u_chair, "ovemer:1..2", "17 18");
        xassert_search($this->u_chair, "ovemer:span:1..2", "17");
        xassert_search($this->u_chair, "ovemer:any:1…2", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:1-2", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:1—2", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any ovemer:none:2-3", "20 21");

        xassert_search($this->u_chair, "ovemer:any:1-5", "1 17 18 19 20 21");
        xassert_search($this->u_chair, "ovemer:all:1-5", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:1-5", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:span:1-5", "20");

        xassert_search($this->u_chair, "ovemer:any:1..3", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:1-3", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:all:1..3", "1 17 18");
        xassert_search($this->u_chair, "ovemer:all:1—3", "1 17 18");
        xassert_search($this->u_chair, "ovemer:1—3", "1 17 18");
        xassert_search($this->u_chair, "ovemer:span:1..3", "");
        xassert_search($this->u_chair, "ovemer:any:1–2", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:all:1-2", "17 18");
        xassert_search($this->u_chair, "ovemer:span:1–2", "17");

        $this->conf->set_opt("allowObsoleteScoreSearch", 1);
        xassert_search($this->u_chair, "ovemer:1..2", "17 18");
        xassert_search($this->u_chair, "ovemer:1..3", "1 17 18");
        xassert_search($this->u_chair, "ovemer:1-3", "");
        $this->conf->set_opt("allowObsoleteScoreSearch", null);
    }

    function test_search_alpha_ranges() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01", "rf/1/values_text" => "E. Reject\nD. Weak reject\nC. Weak accept\nB. Accept\nA. Strong accept\n"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        xassert_search($this->u_chair, "ovemer:E", "17 20");
        xassert_search($this->u_chair, "ovemer:D", "17 18 19");
        xassert_search($this->u_chair, "ovemer:C", "1 19");
        xassert_search($this->u_chair, "ovemer:B", "19 20 21");
        xassert_search($this->u_chair, "ovemer:A", "20 21");
        xassert_search($this->u_chair, "ovemer:empty", "21");

        xassert_search($this->u_chair, "ovemer:any ovemer:none:E", "1 18 19 21");
        xassert_search($this->u_chair, "ovemer:any ovemer:=0:E", "1 18 19 21");
        //xassert_search($this->u_chair, "ovemer:>1:1", "17");
        //xassert_search($this->u_chair, "ovemer:>2:1", "");
        xassert_search($this->u_chair, "ovemer:any ovemer:<2:E", "1 18 19 20 21");
        xassert_search($this->u_chair, "ovemer:any ovemer:≤2:E", "1 17 18 19 20 21");

        xassert_search($this->u_chair, "ovemer:any:DE", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:all:DE", "17 18");
        xassert_search($this->u_chair, "ovemer:span:DE", "17");
        xassert_search($this->u_chair, "ovemer:any:D..E", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:D…E", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:D-E", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:D-E", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any ovemer:none:C-D", "20 21");

        xassert_search($this->u_chair, "ovemer:any:A-E", "1 17 18 19 20 21");
        xassert_search($this->u_chair, "ovemer:all:A-E", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:span:A-E", "20");

        xassert_search($this->u_chair, "ovemer:any:C..E", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:any:C-E", "1 17 18 19 20");
        xassert_search($this->u_chair, "ovemer:all:C..E", "1 17 18");
        xassert_search($this->u_chair, "ovemer:C..E", "1 17 18");
        xassert_search($this->u_chair, "ovemer:all:C—E", "1 17 18");
        xassert_search($this->u_chair, "ovemer:C—E", "1 17 18");
        xassert_search($this->u_chair, "ovemer:span:C..E", "");
        xassert_search($this->u_chair, "ovemer:any:D–E", "17 18 19 20");
        xassert_search($this->u_chair, "ovemer:all:D-E", "17 18");
        xassert_search($this->u_chair, "ovemer:span:D–E", "17");

        $this->conf->set_opt("allowObsoleteScoreSearch", 1);
        xassert_search($this->u_chair, "ovemer:D..E", "17 18");
        xassert_search($this->u_chair, "ovemer:C..E", "1 17 18");
        xassert_search($this->u_chair, "ovemer:C-E", "");
        $this->conf->set_opt("allowObsoleteScoreSearch", null);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01", "rf/1/values_text" => "1. Reject\n2. Weak reject\n3. Weak accept\n4. Accept\n5. Strong accept\n"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);
    }

    function test_new_external_reviewer() {
        // new external reviewer does not get combined email
        $this->conf->save_refresh_setting("viewrev_ext", null);
        $this->conf->save_refresh_setting("viewrevid_ext", -1);
        $this->conf->save_refresh_setting("pcrev_editdelegate", 2);
        Contact::update_rights();
        MailChecker::clear();

        $user_external2 = $this->conf->user_by_email("external2@_.com");
        xassert(!$user_external2);

        $xqreq = new Qrequest("POST", ["email" => "external2@_.com", "name" => "Jo March", "affiliation" => "Concord"]);
        $paper17 = $this->conf->checked_paper_by_id(17);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        MailChecker::check_db("t_review-external2-request17");
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        $user_external2 = $this->conf->checked_user_by_email("external2@_.com");
        xassert(!$user_external2->is_placeholder());
        $this->conf->invalidate_user($user_external2);
        $user_external2 = $this->conf->user_by_email("external2@_.com"); // ensure cached user
        assert($user_external2 !== null);
        $paper17->load_reviews(true);

        // check for review accept capability
        $rrow = $paper17->fresh_review_by_user($user_external2);
        xassert_eqq($rrow->reviewStatus, ReviewInfo::RS_EMPTY);
        xassert_eqq($rrow->timeRequestNotified, Conf::$now);
        $tok = ReviewAccept_Capability::make($rrow, false);
        xassert(!!$tok);
        xassert(str_starts_with($tok->salt, "hcra"));

        // check that review accept capability works
        Conf::advance_current_time();
        $emptyuser = Contact::make($this->conf);
        assert(!$emptyuser->can_view_paper($paper17));
        $emptyuser->apply_capability_text($tok->salt); // had an infinite loop here
        assert(!!$emptyuser->can_view_paper($paper17));
        xassert_eqq($emptyuser->reviewer_capability_user(17)->contactId, $user_external2->contactId);

        // enable clickthrough
        assert($emptyuser->can_clickthrough("review", $paper17));
        $this->conf->set_opt("clickthrough_review", 1);
        $this->conf->fmt()->define_override("clickthrough_review", "fart");
        assert(!$emptyuser->can_clickthrough("review", $paper17));

        // confirm review; this does not require clickthrough
        $xqreq = new Qrequest("POST", ["r" => $rrow->reviewId]);
        $result = RequestReview_API::acceptreview($emptyuser, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::check_db("t_review-external2-accept17");
        $rrow = $paper17->fresh_review_by_user($user_external2);
        xassert_eqq($rrow->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);
        xassert_eqq($rrow->reviewSubmitted, 0);
        xassert_eqq($rrow->reviewModified, 1);
        xassert_eqq($rrow->timeRequestNotified, Conf::$now);
        xassert_eqq($rrow->view_score(), VIEWSCORE_EMPTY);

        // check clickthrough
        assert(!$user_external2->can_clickthrough("review", $paper17));
        xassert_eqq($user_external2->reviewer_capability_user(17), null);
        $user_external2->apply_capability_text($tok->salt);
        xassert_neqq($user_external2->reviewer_capability_user(17), null);
        assert(!$user_external2->can_clickthrough("review", $paper17));

        $user_external2->merge_and_save_data(["clickthrough" => ["de1027d6806d42584748f76733d55a9ca1c41f3a" => true]]); // sha1("fart")
        $this->conf->invalidate_user($user_external2);

        assert($user_external2->can_clickthrough("review", $paper17));
        $user_external2->clear_capabilities();
        assert($user_external2->can_clickthrough("review", $paper17));
        assert($emptyuser->can_clickthrough("review", $paper17));
        $emptyuser->clear_capabilities();
        assert(!$emptyuser->can_clickthrough("review", $paper17));

        // no longer want clickthrough
        $this->conf->set_opt("clickthrough_review", null);
        Conf::advance_current_time(Conf::$now + 5);

        // save review, check mail
        save_review(17, $user_external2, [
            "ready" => true, "ovemer" => 3, "revexp" => 3
        ]);
        MailChecker::check_db("t_review-external2-approval17");

        save_review(17, $this->u_lixia, ["approvesubmit" => true], fresh_review(17, $user_external2));
        MailChecker::check_db("t_review-external2-submit17");
    }

    function test_accept_after_decline_reconstructs_review() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // request a new external reviewer
        $paper18 = $conf->checked_paper_by_id(18);
        $xqreq = new Qrequest("POST", ["email" => "reconstructor@_.com", "name" => "Rea Construct", "affiliation" => "Rebuild University"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper18);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $reviewer = $conf->checked_user_by_email("reconstructor@_.com");
        $paper18 = $conf->checked_paper_by_id(18);
        $rrow = $paper18->review_by_user($reviewer);
        xassert(!!$rrow);
        $rid = $rrow->reviewId;
        xassert_eqq($rrow->reviewType, REVIEW_EXTERNAL);
        $rround = $rrow->reviewRound;

        // reviewer drafts the review in two steps, building history
        save_review($paper18, $reviewer, ["ovemer" => 2, "revexp" => 1, "papsum" => "First reconstructable summary\n"]);
        MailChecker::clear();

        save_review($paper18, $reviewer, ["ovemer" => 3, "revexp" => 2, "papsum" => "Second reconstructable summary\n"]);
        MailChecker::clear();
        $rrow_v2 = fresh_review($paper18, $reviewer);
        xassert_eqq($rrow_v2->fidval("s01"), 3);
        xassert_eqq($rrow_v2->fidval("t01"), "Second reconstructable summary\n");

        // reviewer declines: the review is snapshotted to history and removed.
        // Reload the paper first so decline sees the current review (as a real
        // request would), rather than a stale optimistic-concurrency reviewTime.
        $paper18 = $conf->checked_paper_by_id(18);
        $xqreq = new Qrequest("POST", ["r" => $rid, "reason" => "Too busy this cycle"]);
        $result = RequestReview_API::declinereview($reviewer, $xqreq, $paper18);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $paper18 = $conf->checked_paper_by_id(18);
        xassert(!$paper18->fresh_review_by_id($rid));
        $refrow = $paper18->review_refusal_by_id($rid);
        xassert(!!$refrow);
        xassert_eqq($refrow->refusedReviewId, $rid);

        // accepting reconstructs the review from history, without adding to it
        $nhist = $conf->fetch_ivalue("select count(*) from PaperReviewHistory where paperId=? and reviewId=?", $paper18->paperId, $rid);
        $max_next = $conf->fetch_ivalue("select max(reviewNextTime) from PaperReviewHistory where paperId=? and reviewId=?", $paper18->paperId, $rid);

        // chair accepts on the reviewer's behalf
        $xqreq = new Qrequest("POST", ["r" => $rid]);
        $result = RequestReview_API::acceptreview($this->u_chair, $xqreq, $paper18);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        // the refusal is gone and the review is restored
        $paper18 = $conf->checked_paper_by_id(18);
        xassert(!$paper18->review_refusal_by_id($rid));
        $rrow2 = $paper18->fresh_review_by_id($rid);
        xassert(!!$rrow2);
        xassert_eqq($rrow2->reviewId, $rid);
        xassert_eqq($rrow2->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($rrow2->reviewRound, $rround);
        xassert_eqq($rrow2->requestedBy, $this->u_chair->contactId);
        xassert_neqq($rrow2->rflags & ReviewInfo::RF_LIVE, 0);

        // reconstruction restores the reviewer's last saved content: the decline
        // writes a full snapshot of the live review into history before deleting it
        xassert_eqq($rrow2->fidval("s01"), 3);
        xassert_eqq($rrow2->fidval("s02"), 2);
        xassert_eqq($rrow2->fidval("t01"), "Second reconstructable summary\n");
        xassert_eqq($rrow2->reviewStatus, ReviewInfo::RS_DRAFTED);

        // columns not carried by history fall back to their defaults
        xassert_eqq($rrow2->reviewToken, 0);
        xassert_eqq($rrow2->reviewSubmitted, 0);
        xassert_eqq($rrow2->reviewOrdinal, 0);
        xassert_eqq($rrow2->reviewNeedsSubmit, 1);

        // the reconstructed row re-attaches to the existing history chain: its
        // reviewTime matches the latest recorded transition, and no new history
        // row was written
        xassert_eqq($rrow2->reviewTime, $max_next);
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperReviewHistory where paperId=? and reviewId=?", $paper18->paperId, $rid), $nhist);

        // clean up: remove the reconstructed review and its history
        $rrow2->delete($this->u_chair, ["no_rights" => true]);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper18->paperId, $rid);
    }

    function test_accept_after_decline_reconstructs_empty_review() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // request a new external reviewer, but never draft a review
        $paper19 = $conf->checked_paper_by_id(19);
        $xqreq = new Qrequest("POST", ["email" => "reconstructor2@_.com", "name" => "Emmy Ty", "affiliation" => "Void Institute"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper19);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $reviewer = $conf->checked_user_by_email("reconstructor2@_.com");
        $paper19 = $conf->checked_paper_by_id(19);
        $rrow = $paper19->review_by_user($reviewer);
        xassert(!!$rrow);
        $rid = $rrow->reviewId;
        $rround = $rrow->reviewRound;

        // reviewer declines the undrafted review
        $xqreq = new Qrequest("POST", ["r" => $rid, "reason" => "No thanks"]);
        $result = RequestReview_API::declinereview($reviewer, $xqreq, $paper19);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $paper19 = $conf->checked_paper_by_id(19);
        xassert(!$paper19->fresh_review_by_id($rid));
        xassert(!!$paper19->review_refusal_by_id($rid));

        // the reviewer changes their mind and accepts
        $xqreq = new Qrequest("POST", ["r" => $rid]);
        $result = RequestReview_API::acceptreview($reviewer, $xqreq, $paper19);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        // the review is restored with no field content, acknowledged, and with
        // sensible default column values
        $paper19 = $conf->checked_paper_by_id(19);
        xassert(!$paper19->review_refusal_by_id($rid));
        $rrow2 = $paper19->fresh_review_by_id($rid);
        xassert(!!$rrow2);
        xassert_eqq($rrow2->reviewId, $rid);
        xassert_eqq($rrow2->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($rrow2->reviewRound, $rround);
        xassert_neqq($rrow2->rflags & ReviewInfo::RF_LIVE, 0);
        xassert_eqq($rrow2->fidval("s01"), null);
        xassert_eqq($rrow2->fidval("t01"), null);
        xassert_eqq($rrow2->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);
        xassert_eqq($rrow2->reviewToken, 0);
        xassert_eqq($rrow2->reviewSubmitted, 0);
        xassert_eqq($rrow2->reviewOrdinal, 0);

        // clean up
        $rrow2->delete($this->u_chair, ["no_rights" => true]);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper19->paperId, $rid);
    }

    // Review-request and decline reasons are truncated to fit the database
    function test_review_request_reason_truncated() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();
        $long = str_repeat("é", 20000);
        $trunc = substr($long, 0, 32766);

        $paper19 = $conf->checked_paper_by_id(19);
        $xqreq = new Qrequest("POST", ["email" => "longreason@_.com", "name" => "Lon Greason", "reason" => $long]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper19);
        xassert($result->content["ok"]);
        xassert_eqq(count(MailChecker::$preps), 1);
        xassert_str_contains(MailChecker::$preps[0]->body, "ééé");
        MailChecker::clear();

        $reviewer = $conf->checked_user_by_email("longreason@_.com");
        $paper19 = $conf->checked_paper_by_id(19);
        $rid = $paper19->review_by_user($reviewer)->reviewId;

        $xqreq = new Qrequest("POST", ["r" => $rid, "reason" => $long]);
        $result = RequestReview_API::declinereview($reviewer, $xqreq, $paper19);
        xassert($result->content["ok"]);
        MailChecker::clear();
        $paper19 = $conf->checked_paper_by_id(19);
        xassert(!$paper19->fresh_review_by_id($rid));
        xassert_eqq($paper19->review_refusal_by_id($rid)->reason, $trunc);

        // clean up
        $conf->qe("delete from PaperReviewRefused where paperId=? and refusedReviewId=?", $paper19->paperId, $rid);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper19->paperId, $rid);
    }

    // An anonymous user holding a review-accept capability can decline a
    // review, and can later use the same capability to accept it after all.
    function test_capability_decline_then_accept() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // request a new external reviewer
        $paper22 = $conf->checked_paper_by_id(22);
        $xqreq = new Qrequest("POST", ["email" => "capdecliner@_.com", "name" => "Cap Decliner", "affiliation" => "Token University"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper22);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $reviewer = $conf->checked_user_by_email("capdecliner@_.com");
        $paper22 = $conf->checked_paper_by_id(22);
        $rrow = $paper22->review_by_user($reviewer);
        xassert(!!$rrow);
        $rid = $rrow->reviewId;
        $tok = ReviewAccept_Capability::make($rrow, true);
        xassert(!!$tok);

        // an anonymous capability user declines the review
        $capuser = Contact::make($conf);
        $capuser->apply_capability_text($tok->salt);
        xassert_eqq($capuser->reviewer_capability($paper22->paperId), $reviewer->contactId);
        $xqreq = new Qrequest("POST", ["r" => $rid, "reason" => "Cannot review this cycle"]);
        $result = RequestReview_API::declinereview($capuser, $xqreq, $paper22);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $paper22 = $conf->checked_paper_by_id(22);
        xassert(!$paper22->fresh_review_by_id($rid));
        xassert(!!$paper22->review_refusal_by_id($rid));

        // the capability token survives the decline
        $tok2 = ReviewAccept_Capability::find_by_review_id($conf, $rid);
        xassert(!!$tok2);
        xassert($tok2->is_active());

        // a fresh anonymous session with the same capability accepts after all
        Conf::advance_current_time();
        $capuser2 = Contact::make($conf);
        $capuser2->apply_capability_text($tok2->salt);
        $xqreq = new Qrequest("POST", ["r" => $rid]);
        $result = RequestReview_API::acceptreview($capuser2, $xqreq, $paper22);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        // the refusal is gone and the review is acknowledged
        $paper22 = $conf->checked_paper_by_id(22);
        xassert(!$paper22->review_refusal_by_id($rid));
        $rrow2 = $paper22->fresh_review_by_id($rid);
        xassert(!!$rrow2);
        xassert_eqq($rrow2->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($rrow2->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);

        // an invalidated token is still found, but `make` with $create
        // replaces it with a fresh active token rather than returning it
        $conf->qe("update Capability set timeInvalid=? where salt>=? and salt<?",
            Conf::$now - 10, "hcra{$rid}@", "hcra{$rid}~");
        $xtok = ReviewAccept_Capability::find_by_review_id($conf, $rid);
        xassert(!!$xtok);
        xassert(!$xtok->is_active());
        $tok3 = ReviewAccept_Capability::make($rrow2, true);
        xassert(!!$tok3);
        xassert($tok3->is_active());
        xassert_neqq($tok3->salt, $tok2->salt);
        // and the fresh active token is now the one found
        xassert_eqq(ReviewAccept_Capability::find_by_review_id($conf, $rid)->salt, $tok3->salt);

        // clean up
        $rrow2->delete($this->u_chair, ["no_rights" => true]);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper22->paperId, $rid);
    }

    // A reviewer who declined and was then marked conflicted cannot re-create
    // the assignment through api/acceptreview (HC-240). An administrator still
    // can.
    function test_acceptreview_refuses_conflicted_reviewer() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // request an external reviewer on paper 23, who then declines
        $paper = $conf->checked_paper_by_id(23);
        $xqreq = new Qrequest("POST", ["email" => "conflaccept@extrev.org", "name" => "Connie Flict", "affiliation" => "Conflict U"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $reviewer = $conf->checked_user_by_email("conflaccept@extrev.org");
        $paper = $conf->checked_paper_by_id(23);
        $rid = $paper->review_by_user($reviewer)->reviewId;

        $xqreq = new Qrequest("POST", ["r" => (string) $rid, "reason" => "conflict of interest"]);
        $result = RequestReview_API::declinereview($reviewer, $xqreq, $paper);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();
        $paper = $conf->checked_paper_by_id(23);
        xassert(!$paper->fresh_review_by_id($rid));
        xassert(!!$paper->review_refusal_by_id($rid));

        // the chair pins a conflict for the reviewer
        xassert_assign($this->u_chair, "paper,action,email,conflict\n23,conflict,conflaccept@extrev.org,pinned conflicted\n");
        $paper = $conf->checked_paper_by_id(23);
        xassert($paper->has_conflict($reviewer));

        // the reviewer can no longer re-accept the review into the conflict
        $xqreq = new Qrequest("POST", ["r" => (string) $rid]);
        $result = RequestReview_API::acceptreview($reviewer, $xqreq, $paper);
        xassert($result instanceof JsonResult);
        xassert_eqq($result->content["ok"] ?? null, false);
        xassert_str_contains(json_encode($result->content), "conflict");

        // and no live review was created; the refusal remains
        $paper = $conf->checked_paper_by_id(23);
        xassert(!$paper->fresh_review_by_id($rid));
        xassert(!!$paper->review_refusal_by_id($rid));

        // an administrator may still reinstate it
        $xqreq = new Qrequest("POST", ["r" => (string) $rid]);
        $result = RequestReview_API::acceptreview($this->u_chair, $xqreq, $paper);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"] ?? false);
        $paper = $conf->checked_paper_by_id(23);
        xassert(!!$paper->fresh_review_by_id($rid));

        // clean up
        $paper->fresh_review_by_id($rid)->delete($this->u_chair, ["no_rights" => true]);
        xassert_assign($this->u_chair, "paper,action,email\n23,clearconflict,conflaccept@extrev.org\n");
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper->paperId, $rid);
        $conf->qe("delete from PaperReviewRefused where paperId=? and refusedReviewId=?", $paper->paperId, $rid);
        $conf->qe("delete from ContactInfo where email=?", "conflaccept@extrev.org");
    }

    // api/claimreview may not move a review onto an account conflicted with the
    // submission (HC-240). An administrator still can.
    function test_claimreview_refuses_conflicted_destination() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // a source reviewer holds an unsubmitted review on paper 23
        $paper = $conf->checked_paper_by_id(23);
        $xqreq = new Qrequest("POST", ["email" => "claimsrc@extrev.org", "name" => "Claim Source", "affiliation" => "Src U"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();
        $src = $conf->checked_user_by_email("claimsrc@extrev.org");
        $paper = $conf->checked_paper_by_id(23);
        $rid = $paper->review_by_user($src)->reviewId;

        // a destination account is pinned conflicted with paper 23
        $dest = Contact::make_keyed($conf, ["email" => "claimdest@_.com", "name" => "Claim Dest"])->store(0, $this->u_chair);
        xassert(!!$dest);
        xassert_assign($this->u_chair, "paper,action,email,conflict\n23,conflict,claimdest@_.com,pinned conflicted\n");
        $paper = $conf->checked_paper_by_id(23);
        xassert($paper->has_conflict($dest));

        // signed in as both accounts, the source tries to reassign to the
        // conflicted destination
        $qreq = (new Qrequest("POST", ["p" => "23", "r" => (string) $rid, "email" => "claimdest@_.com"]))
            ->set_qsession(MemoryQsession::make("claimtest", ["us" => ["claimsrc@extrev.org", "claimdest@_.com"]]));
        $result = RequestReview_API::claimreview($src, $qreq, $paper);
        xassert($result instanceof JsonResult);
        xassert_eqq($result->content["ok"] ?? null, false);
        xassert_str_contains(json_encode($result->content), "conflict");

        // the review stays with the source reviewer
        $paper = $conf->checked_paper_by_id(23);
        xassert_eqq($paper->fresh_review_by_id($rid)->contactId, $src->contactId);

        // an administrator may reassign it despite the conflict
        $qreq = (new Qrequest("POST", ["p" => "23", "r" => (string) $rid, "email" => "claimdest@_.com"]))
            ->set_qsession(MemoryQsession::make("claimtest2", ["us" => ["chair@_.com", "claimdest@_.com"]]));
        $result = RequestReview_API::claimreview($this->u_chair, $qreq, $paper);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"] ?? false);
        $paper = $conf->checked_paper_by_id(23);
        xassert_eqq($paper->fresh_review_by_id($rid)->contactId, $dest->contactId);

        // clean up
        $paper->fresh_review_by_id($rid)->delete($this->u_chair, ["no_rights" => true]);
        xassert_assign($this->u_chair, "paper,action,email\n23,clearconflict,claimdest@_.com\n");
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper->paperId, $rid);
        $conf->qe("delete from ContactInfo where email in (?, ?)", "claimsrc@extrev.org", "claimdest@_.com");
    }

    // Bulk assignment with notification expands mail keywords, including
    // {{REVIEWACCEPTOR}}, in the notification body
    function test_bulk_assign_request_notify() {
        $conf = $this->conf;
        MailChecker::clear();
        $null_mailer = new HotCRPMailer($this->u_chair, null, [
            "requester_contact" => $this->u_chair,
            "reason" => "",
            "width" => 0
        ]);
        $tmpl = $null_mailer->expand_template("requestreview");
        xassert(!!$tmpl);
        xassert_str_contains($tmpl["body"], "cap={{REVIEWACCEPTOR}}");
        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("paper,action,email,name\n23,review,bulknotify@_.com,Bulk Notify\n", "", [
            "extrev_notify" => ["subject" => $tmpl["subject"], "body" => $tmpl["body"]]
        ]);
        xassert($aset->execute());
        xassert_eqq(count(MailChecker::$preps), 1);
        foreach (MailChecker::$preps as $prep) {
            xassert(!str_contains($prep->body, "{{"));
            xassert_str_contains($prep->body, "cap=hcra");
        }
        MailChecker::clear();
    }

    // A new external reviewer assigned to several papers in one bulk
    // assignment is notified about every paper
    function test_bulk_assign_new_user_multiple_papers_notify() {
        $conf = $this->conf;
        MailChecker::clear();
        $null_mailer = new HotCRPMailer($this->u_chair, null, [
            "requester_contact" => $this->u_chair,
            "reason" => "",
            "width" => 0
        ]);
        $tmpl = $null_mailer->expand_template("requestreview");
        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("paper,action,email,name\n24,review,bulknotify2@_.com,Bulk Notify2\n25,review,bulknotify2@_.com,Bulk Notify2\n", "", [
            "extrev_notify" => ["subject" => $tmpl["subject"], "body" => $tmpl["body"]]
        ]);
        xassert($aset->execute());
        $u = $conf->checked_user_by_email("bulknotify2@_.com");
        xassert(!!$conf->checked_paper_by_id(24)->review_by_user($u));
        xassert(!!$conf->checked_paper_by_id(25)->review_by_user($u));
        xassert_eqq(count(MailChecker::$preps), 2);
        foreach (MailChecker::$preps as $prep) {
            xassert(!str_contains($prep->body, "{{"));
            xassert_str_contains($prep->body, "cap=hcra");
        }
        MailChecker::clear();
    }

    // Assigners that write contactIds directly must use the stored account,
    // not the negative placeholder id the new user had before storage
    function test_bulk_assign_new_user_multiple_papers_contact() {
        $conf = $this->conf;
        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("paper,action,email,name\n24,contact,bulkcontact@_.com,Bulk Contact\n25,contact,bulkcontact@_.com,Bulk Contact\n");
        xassert_eqq($aset->full_feedback_text(), "");
        xassert($aset->execute());
        $u = $conf->checked_user_by_email("bulkcontact@_.com");
        xassert($u->contactId > 0);
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperConflict where contactId=? and paperId in (24,25)", $u->contactId), 2);
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperConflict where contactId<=0"), 0);
    }

    // An email too long to store is rejected when the assignment is parsed
    function test_bulk_assign_overlong_email() {
        $conf = $this->conf;
        $email = str_repeat("x", 130) . "@_.com";
        $aset = new AssignmentSet($this->u_chair);
        $aset->parse("paper,action,email\n24,contact,{$email}\n", "over.csv");
        xassert_eqq($aset->full_feedback_text(), "over.csv:2: Email address ‘{$email}’ invalid\n");
        xassert(!$aset->execute());
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperConflict pc left join ContactInfo c using (contactId) where c.contactId is null"), 0);
    }

    // Pin the observable decline (`declinereview`) contract and its inverse,
    // undecline (`acceptreview`), independent of how a refused review is stored
    // internally: declining removes the live review, records a refusal carrying
    // the original review type/round/requester/reason, and logs the event as a
    // decline; undeclining restores the review with its drafted content intact.
    function test_decline_and_undecline_review() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // chair requests a fresh external reviewer on paper 20
        $paper20 = $conf->checked_paper_by_id(20);
        $xqreq = new Qrequest("POST", ["email" => "decliner@_.com", "name" => "Dee Kline", "affiliation" => "Refusal University"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper20);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $reviewer = $conf->checked_user_by_email("decliner@_.com");
        $paper20 = $conf->checked_paper_by_id(20);
        $rrow = $paper20->review_by_user($reviewer);
        xassert(!!$rrow);
        $rid = $rrow->reviewId;
        $rround = $rrow->reviewRound;
        $requester = $rrow->requestedBy;
        xassert_eqq($rrow->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($requester, $this->u_chair->contactId);

        // reviewer drafts content so the decline must snapshot it for recovery
        save_review($paper20, $reviewer, ["ovemer" => 2, "revexp" => 1, "papsum" => "Draft before declining\n"]);
        MailChecker::clear();

        // reviewer declines with a reason
        $paper20 = $conf->checked_paper_by_id(20);
        $xqreq = new Qrequest("POST", ["r" => $rid, "reason" => "Conflict of interest surfaced"]);
        $result = RequestReview_API::declinereview($reviewer, $xqreq, $paper20);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        // the redirect carries an accept capability, so the reviewer can
        // still reach the declined review
        xassert_str_contains($result->content["review_site_relative"], "cap=hcra{$rid}");

        // the live review is gone
        $paper20 = $conf->checked_paper_by_id(20);
        xassert(!$paper20->fresh_review_by_id($rid));

        // a refusal row records the original assignment
        $refrow = $paper20->review_refusal_by_id($rid);
        xassert(!!$refrow);
        xassert_eqq($refrow->refusedReviewId, $rid);
        xassert_eqq($refrow->refusedReviewType, REVIEW_EXTERNAL);
        xassert_eqq($refrow->reviewRound, $rround);
        xassert_eqq($refrow->contactId, $reviewer->contactId);
        xassert_eqq($refrow->requestedBy, $requester);
        xassert_eqq($refrow->refusedBy, $reviewer->contactId);
        xassert_eqq($refrow->reason, "Conflict of interest surfaced");

        // ...and the decline is logged as a decline
        $action = $conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            $paper20->paperId, "Review {$rid} %");
        xassert_eqq($action, "Review {$rid} declined");

        // undecline: accepting restores the review with its content intact
        $xqreq = new Qrequest("POST", ["r" => $rid]);
        $result = RequestReview_API::acceptreview($reviewer, $xqreq, $paper20);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::clear();

        $paper20 = $conf->checked_paper_by_id(20);
        xassert(!$paper20->review_refusal_by_id($rid));
        $rrow2 = $paper20->fresh_review_by_id($rid);
        xassert(!!$rrow2);
        xassert_eqq($rrow2->reviewId, $rid);
        xassert_eqq($rrow2->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($rrow2->reviewRound, $rround);
        xassert_neqq($rrow2->rflags & ReviewInfo::RF_LIVE, 0);
        xassert_eqq($rrow2->fidval("s01"), 2);
        xassert_eqq($rrow2->fidval("t01"), "Draft before declining\n");
        xassert_eqq($rrow2->reviewStatus, ReviewInfo::RS_DRAFTED);

        // ...and the undecline is logged as such
        $action = $conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            $paper20->paperId, "Review {$rid} %");
        xassert_str_starts_with($action, "Review {$rid} undeclined");

        // clean up
        $rrow2->delete($this->u_chair, ["no_rights" => true]);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $paper20->paperId, $rid);
    }

    function test_external_review_becomes_pc_review_when_reviewer_joins_pc() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        $editdelegate = $conf->setting("pcrev_editdelegate");
        $conf->save_refresh_setting("pcrev_editdelegate", 2);

        // chair requests an external review from a new reviewer
        $paper20 = $conf->checked_paper_by_id(20);
        $xqreq = new Qrequest("POST", ["email" => "joinspc@_.com", "name" => "Joan Spc"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $paper20);
        xassert($result->content["ok"]);
        MailChecker::clear();
        $reviewer = $conf->checked_user_by_email("joinspc@_.com");
        $rrow = $conf->checked_paper_by_id(20)->review_by_user($reviewer);
        xassert_eqq($rrow->reviewType, REVIEW_EXTERNAL);
        xassert($rrow->subject_to_approval());

        // the reviewer joins the PC, then submits
        $reviewer->save_roles(Contact::ROLE_PC, $this->u_chair);
        $reviewer = $conf->fresh_user_by_email("joinspc@_.com");
        xassert($reviewer->isPC);
        $paper20 = $conf->checked_paper_by_id(20);
        xassert(save_review($paper20, $reviewer, ["ovemer" => 2, "revexp" => 1, "papsum" => "PC now\n", "ready" => true]));
        MailChecker::clear();

        // the review is now a PC review, submitted without approval
        $rrow = $conf->checked_paper_by_id(20)->fresh_review_by_user($reviewer);
        xassert_eqq($rrow->reviewType, REVIEW_PC);
        xassert_eqq($rrow->rflags & ReviewInfo::RFM_TYPES, 1 << REVIEW_PC);
        xassert_eqq($rrow->reviewStatus, ReviewInfo::RS_COMPLETED);

        $rrow->delete($this->u_chair, ["no_rights" => true]);
        $reviewer->save_roles(0, $this->u_chair);
        $conf->save_refresh_setting("pcrev_editdelegate", $editdelegate);
    }

    // Pin the observable retract (`retractreview`) contract, which the manual
    // `delete from PaperReview` at api_requestreview.php could route through
    // `ReviewInfo::delete()`. Retracting an undrafted requested review removes
    // it, logs the event as a retraction, leaves no refusal (unlike decline),
    // and updates delegation; retracting a proposal removes its ReviewRequest.
    function test_retract_review() {
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        // --- retract a delegated external review ---
        $paper21 = $conf->checked_paper_by_id(21);
        xassert(!$paper21->review_by_user($this->u_floyd));

        // chair assigns floyd a secondary review; floyd must submit it
        $this->u_chair->assign_review(21, $this->u_floyd, REVIEW_SECONDARY);
        $sec = fresh_review($paper21, $this->u_floyd);
        xassert_eqq($sec->reviewNeedsSubmit, 1);

        // floyd delegates by requesting an external reviewer (undrafted)
        $ext_user = Contact::make_keyed($conf, ["email" => "retractee@_.com", "name" => "Ret Ractee"])->store();
        $this->u_floyd->assign_review(21, $ext_user, REVIEW_EXTERNAL);
        $ext = fresh_review($paper21, $ext_user);
        xassert_eqq($ext->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($ext->requestedBy, $this->u_floyd->contactId);
        $erid = $ext->reviewId;
        // the secondary is now covered by the delegate
        $sec = fresh_review($paper21, $this->u_floyd);
        xassert_eqq($sec->reviewNeedsSubmit, -1);

        // retract the external review (chair can manage)
        $paper21 = $conf->checked_paper_by_id(21);
        $xqreq = new Qrequest("POST", ["email" => "retractee@_.com"]);
        $result = RequestReview_API::retractreview($this->u_chair, $xqreq, $paper21);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        xassert_eqq($result->content["action"], "retract");
        xassert_eqq($result->content["notified"], true);
        MailChecker::clear();

        // the review is gone, logged as retracted, and left no refusal
        $paper21 = $conf->checked_paper_by_id(21);
        xassert(!$paper21->fresh_review_by_id($erid));
        xassert(!$paper21->review_refusal_by_id($erid));
        $action = $conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            $paper21->paperId, "Review {$erid} %");
        xassert_eqq($action, "Review {$erid} retracted");

        // with the delegate gone, the secondary needs submitting again
        $sec = fresh_review($paper21, $this->u_floyd);
        xassert_eqq($sec->reviewNeedsSubmit, 1);

        // clean up the secondary
        $this->u_chair->assign_review(21, $this->u_floyd, 0);
        xassert(!fresh_review($paper21, $this->u_floyd));

        // --- retract a review proposal (ReviewRequest) ---
        $conf->save_refresh_setting("extrev_chairreq", 1);
        Contact::update_rights();
        MailChecker::clear();

        // a PC reviewer proposes an external reviewer -> a ReviewRequest, no review
        $paper17 = $conf->checked_paper_by_id(17);
        $xqreq = new Qrequest("POST", ["email" => "proposee@_.com", "name" => "Pro Posee", "affiliation" => "Proposal Inc"]);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        xassert_eqq($result->content["action"], "propose");
        MailChecker::clear();
        xassert_eqq($conf->fetch_ivalue("select count(*) from ReviewRequest where paperId=? and email=?", 17, "proposee@_.com"), 1);

        // retract the proposal (lixia is the requester)
        $xqreq = new Qrequest("POST", ["email" => "proposee@_.com"]);
        $result = RequestReview_API::retractreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        xassert_eqq($result->content["action"], "retract");
        xassert_eqq($result->content["notified"], false);
        MailChecker::clear();

        // the ReviewRequest is gone and the retraction is logged as such
        xassert_eqq($conf->fetch_ivalue("select count(*) from ReviewRequest where paperId=? and email=?", 17, "proposee@_.com"), 0);
        $action = $conf->fetch_value("select action from ActionLog where paperId=? and action like ? order by logId desc limit 1",
            17, "Review proposal retracted for %");
        xassert_eqq($action, "Review proposal retracted for proposee@_.com");

        // restore settings so later tests see defaults
        $conf->save_refresh_setting("extrev_chairreq", null);
        Contact::update_rights();
    }

    // Re-applying an identical assignment must be a no-op: no ActionLog entry
    // and no redundant side effects. (`assign_review` returns the existing id
    // without committing when `save_prop` reports no change.)
    function test_assign_review_noop_is_silent() {
        $conf = $this->conf;
        $conf->qe("delete from PaperReview where paperId=24 and contactId=?", $this->u_mgbaker->contactId);
        $rid = $this->u_chair->assign_review(24, $this->u_mgbaker, REVIEW_PRIMARY);
        xassert($rid > 0);
        $n1 = $conf->fetch_ivalue("select count(*) from ActionLog where paperId=24 and action like ?", "Review {$rid} %");

        // identical re-assignment changes nothing and must not log
        $rid2 = $this->u_chair->assign_review(24, $this->u_mgbaker, REVIEW_PRIMARY);
        xassert_eqq($rid2, $rid);
        $n2 = $conf->fetch_ivalue("select count(*) from ActionLog where paperId=24 and action like ?", "Review {$rid} %");
        xassert_eqq($n2, $n1);

        // clean up
        $this->u_chair->assign_review(24, $this->u_mgbaker, 0);
        xassert(!fresh_review($conf->checked_paper_by_id(24), $this->u_mgbaker));
    }

    // Deleting the last metareview must recompute the `metareviews` setting.
    // (The delete path must read the original review type, not the type after
    // `assign_review` zeroes it.)
    function test_delete_meta_review_updates_setting() {
        $conf = $this->conf;
        $conf->qe("delete from PaperReview where paperId=25 and contactId=?", $this->u_mgbaker->contactId);
        $conf->update_metareviews_setting(-1);
        xassert_eqq($conf->setting("metareviews") ?? 0, 0);

        $rid = $this->u_chair->assign_review(25, $this->u_mgbaker, REVIEW_META);
        xassert($rid > 0);
        xassert_eqq($conf->setting("metareviews"), 1);

        // deleting the only metareview must clear the setting again
        $this->u_chair->assign_review(25, $this->u_mgbaker, 0);
        xassert(!fresh_review($conf->checked_paper_by_id(25), $this->u_mgbaker));
        xassert_eqq($conf->setting("metareviews") ?? 0, 0);
    }

    function test_review_proposal() {
        xassert_search($this->u_chair, "has:proposal", "");
        xassert_search($this->u_lixia, "has:proposal", "");
        xassert_search($this->u_mgbaker, "has:proposal", "");
        xassert_search($this->u_mjh, "has:proposal", "");
        xassert_search($this->u_chair, "re:proposal", "");
        xassert_search($this->u_lixia, "re:proposal", "");
        xassert_search($this->u_mgbaker, "re:proposal", "");
        xassert_search($this->u_mjh, "re:proposal", "");

        $this->conf->save_refresh_setting("extrev_chairreq", 1);
        Contact::update_rights();

        $xqreq = new Qrequest("POST", ["email" => "external3@_.com", "name" => "Amy March", "affiliation" => "Transcendent"]);
        $paper17 = $this->conf->checked_paper_by_id(17);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        MailChecker::check_db("test06-external3-request17");

        xassert_search($this->u_chair, "has:proposal", "17");
        xassert_search($this->u_lixia, "has:proposal", "17");
        xassert_search($this->u_mgbaker, "has:proposal", "17");
        xassert_search($this->u_mjh, "has:proposal", "");
        xassert_search($this->u_chair, "re:proposal", "17");
        xassert_search($this->u_lixia, "re:proposal", "17");
        xassert_search($this->u_mgbaker, "re:proposal", "17");
        xassert_search($this->u_mjh, "re:proposal", "");

        xassert_search($this->u_chair, "has:proposal admin:me", "17");
        xassert_search($this->u_lixia, "has:proposal admin:me", "");
        xassert_search($this->u_mgbaker, "has:proposal", "17");

        $xqreq = new Qrequest("POST", ["email" => "external4@_.com", "firstName" => "Beth  ", "lastName" => " March", "affiliation" => "Transcendent"]);
        $paper17 = $this->conf->checked_paper_by_id(17);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        MailChecker::check_db("test06-external4-request17");
    }

    function test_search_routstanding() {
        xassert_search($this->u_mgbaker, ["t" => "r", "q" => ""], "1 13 17");
        xassert_search($this->u_mgbaker, ["t" => "rout", "q" => ""], "13");
        xassert_search($this->u_mgbaker, ["t" => "r", "q" => "internet OR datagram"], "13");
        xassert_search($this->u_mgbaker, ["t" => "rout", "q" => "internet OR datagram"], "13");

        xassert_assign($this->u_chair, "paper,action,user\n19,review,new-anonymous");
        $this->u_mgbaker->change_review_token($this->conf->fetch_ivalue("select reviewToken from PaperReview where paperId=19 and reviewToken!=0"), true);
        xassert_search($this->u_mgbaker, ["t" => "r", "q" => ""], "1 13 17 19");
        xassert_search($this->u_mgbaker, ["t" => "rout", "q" => ""], "13 19");
        xassert_search($this->u_mgbaker, ["t" => "r", "q" => "internet"], "13");
        xassert_search($this->u_mgbaker, ["t" => "rout", "q" => "internet"], "13");
        xassert_search($this->u_mgbaker, ["t" => "r", "q" => "internet OR datagram"], "13 19");
        xassert_search($this->u_mgbaker, ["t" => "rout", "q" => "internet OR datagram"], "13 19");
        xassert_search($this->u_mgbaker, "(internet OR datagram) 13 19", "13 19");

        // `r` and `rout` must differ by review completion, not just by
        // submission status: a completed review stays in "your reviews"
        // and leaves "your incomplete reviews". Check both evaluators --
        // `xassert_search` builds a PaperList, which takes the
        // `simple_search()` shortcut and never runs `sqlexpr()`.
        save_review(13, $this->u_mgbaker, ["s01" => 4, "s02" => 1, "ready" => true]);
        xassert_search($this->u_mgbaker, ["t" => "r", "q" => ""], "1 13 17 19");
        xassert_search($this->u_mgbaker, ["t" => "rout", "q" => ""], "19");
        xassert_int_list_eqq((new PaperSearch($this->u_mgbaker, ["t" => "r", "q" => ""]))->paper_ids(), "1 13 17 19");
        xassert_int_list_eqq((new PaperSearch($this->u_mgbaker, ["t" => "rout", "q" => ""]))->paper_ids(), "19");

        // author review visibility
        $paper17 = $this->conf->checked_paper_by_id(17);
        $rrow17m = fresh_review($paper17, $this->u_mgbaker);
        xassert(!$this->u_mjh->can_view_review($paper17, $rrow17m));
        $this->conf->save_refresh_setting("au_seerev", 2);
        xassert($this->u_mjh->can_view_review($paper17, $rrow17m));
    }

    function test_review_symbols() {
        $FNUM = Score_ReviewField::FLAG_NUMERIC;
        $FLET = Score_ReviewField::FLAG_ALPHA;
        $FCHR = Score_ReviewField::FLAG_SINGLE_CHAR;
        $FDEF = Score_ReviewField::FLAG_DEFAULT_SYMBOLS;
        xassert_eqq(Score_ReviewField::analyze_symbols([], false), $FNUM|$FDEF);
        xassert_eqq(Score_ReviewField::analyze_symbols([1, 2, 3], false), $FNUM|$FDEF);
        xassert_eqq(Score_ReviewField::analyze_symbols([1, 2, 3], true), 0);
        xassert_eqq(Score_ReviewField::analyze_symbols(["←", "B"], true), $FCHR);
        xassert_eqq(Score_ReviewField::analyze_symbols(["C", "B", "A"], true), $FLET|$FCHR|$FDEF);
        xassert_eqq(Score_ReviewField::analyze_symbols(["C", "B", "A", "@"], true), $FCHR);
        xassert_eqq(Score_ReviewField::analyze_symbols(["C", "B", "A"], false), $FLET|$FCHR);
    }

    // A JSON client may quote a numeric symbol -- `{"Overall merit": "4"}` is
    // the same review as `{"Overall merit": 4}` -- and may echo back the
    // `{value, description}` object the API prints, whose `No entry` spelling
    // is not a symbol at all.
    function test_score_parse_json() {
        // a field of this test's own, so `required` cannot drift under it
        $rfi = new ReviewFieldInfo("s96", true, null, "s96");
        $f = new Score_ReviewField($this->conf, $rfi,
            json_decode('{"name":"Score","values":["Bad","OK","Good"]}'));
        xassert_eqq($f->parse_json(2), 2);
        xassert_eqq($f->parse_json("2"), 2);
        xassert_eqq($f->parse_json("No entry"), null);
        xassert_eqq($f->parse_json("nonesuch"), false);
        xassert_eqq($f->parse_json(99), false);
        xassert_eqq($f->parse_json("99"), false);
        xassert_eqq($f->parse_json(true), false);
        xassert_eqq($f->parse_json([2]), false);

        // where the empty choice is allowed, it is recorded rather than skipped
        $f2 = new Score_ReviewField($this->conf, $rfi,
            json_decode('{"name":"Score","values":["Bad","OK","Good"],"required":false}'));
        xassert_eqq($f2->parse_json("No entry"), 0);

        // a letter field is unaffected: its symbols are strings already
        $g = ReviewField::make_expertise($this->conf);
        xassert_eqq($g->parse_json("Y"), 2);
        xassert_eqq($g->parse_json("y"), 2);
        xassert_eqq($g->parse_json(2), false);
    }

    function test_checkboxes_review_field() {
        $rfi = new ReviewFieldInfo("s97", true, null, "s97");
        $f = new Checkboxes_ReviewField($this->conf, $rfi,
            json_decode('{"name":"Boxes","values":["A","B","C"]}'));
        xassert_eqq($f->parse_json([1, 3]), 5);
        xassert_eqq($f->parse_json(["1", "3"]), 5);
        xassert_eqq($f->parse_json(["1", "nonesuch"]), false);
        xassert_eqq($f->parse_json([]), 0);
        xassert_eqq($f->parse_json("1"), false);

        xassert_eqq(Checkboxes_ReviewField::unpack_value(0), []);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(1), [1]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(2), [2]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(3), [1, 2]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(4), [3]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(5), [1, 3]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(6), [2, 3]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(7), [1, 2, 3]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(8), [4]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(16), [5]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(32), [6]);
        xassert_eqq(Checkboxes_ReviewField::unpack_value(64), [7]);
    }

    function test_checkboxes_parse() {
        // pin Checkboxes_ReviewField::parse tokenizer results, and check
        // that long inputs do not make it quadratic
        $rfi = new ReviewFieldInfo("s97", true, null, "s97");
        $rf = new Checkboxes_ReviewField($this->conf, $rfi, json_decode('{"name":"Flags","type":"checkboxes","values":["Novel","Sound","Clear"],"symbols":["A","B","C"]}'));
        $rfc = new Checkboxes_ReviewField($this->conf, $rfi, json_decode('{"name":"Flags","type":"checkboxes","values":["Novel, new","Sound (mostly)","Clear"],"symbols":["A","B","C"]}'));
        // [input, simple-values result, complex-values result]
        foreach ([
            ["", null, null],
            ["A", 1, 1],
            ["a, c", 5, 5],
            ["A; B", 3, 3],
            ["A,,;;B", 3, 3],
            ["A, A", 1, 1],
            ["None", 0, 0],
            ["n/a", 0, 0],
            ["A, None", false, false],
            ["D", false, false],
            ["C B A", false, false],
            ["(foo)", null, null],
            ["A,)", false, false],
            ["A (", false, false],
            ["A.B", false, false],
            ["A..B", 3, 1],
            ["A. x", false, 1],
            ["B. Sound\n\nC. Clear", false, 6],
            ["B. Sound, new\n\nC. Clear", false, 6],
            ["A(see B)", 1, 1],
            ["A" . str_repeat(",", 20000) . "B", 3, 3],
            ["A" . str_repeat("()", 20000) . "B", 3, 3],
            ["A(" . str_repeat("x", 1 << 20) . ") B", 3, 3]
        ] as $t) {
            xassert_eqq($rf->parse($t[0]), $t[1]);
            xassert_eqq($rfc->parse($t[0]), $t[2]);
        }

        $times = [];
        foreach ([30000, 300000] as $n) {
            $t0 = microtime(true);
            xassert_eqq($rf->parse(str_repeat("A,", $n)), 1);
            xassert_eqq($rfc->parse(str_repeat("A, B; ", $n >> 1)), 3);
            xassert_eqq($rfc->parse(str_repeat("A. Novel, new\n\n", $n >> 2)), 1);
            $times[] = microtime(true) - $t0;
        }
        xassert_lt($times[1], max(5.0, 20 * $times[0]));
    }

    function test_clean_name() {
        xassert_eqq(ReviewField::clean_name("Fudge (shown only to administrator)"), "Fudge");
        xassert_eqq(ReviewField::clean_name("Fudge (shown only to chair)"), "Fudge");
        xassert_eqq(ReviewField::clean_name("Fudge (shown only to chairs)"), "Fudge");
        xassert_eqq(ReviewField::clean_name("Fudge (secret)"), "Fudge");
        xassert_eqq(ReviewField::clean_name("Fudge (shown only to Emmanuel Macron)"), "Fudge (shown only to Emmanuel Macron)");
    }

    function test_self_assign() {
        save_review(30, $this->u_lixia, ["ready" => true, "ovemer" => 2, "revexp" => 2]);
        $prow = $this->conf->checked_paper_by_id(30);
        $rrow = $prow->review_by_user($this->u_lixia);
        xassert_eqq($rrow->requestedBy, $this->u_lixia->contactId);
        xassert_eqq($rrow->reviewType, REVIEW_PC);
        xassert_neqq($rrow->rflags & ReviewInfo::RF_SELF_ASSIGNED, 0);
        xassert($prow->contact_info($this->u_lixia)->self_assigned());
    }

    // A self-assigning save builds the review in memory and only writes it if
    // the whole save succeeds. If the save is rejected before it commits (here,
    // a stale version tag), no review row is created and nothing is logged --
    // the old flow inserted the review, logged "self-assigned", then deleted it
    // and logged "unassigned", leaving spurious log entries and a burned id.
    function test_self_assign_failed_save_leaves_nothing() {
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        $prow = $conf->checked_paper_by_id(29);
        xassert(!$prow->review_by_user($this->u_lixia));
        $nrev = $conf->fetch_ivalue("select count(*) from PaperReview where paperId=29");
        $nlog = $conf->fetch_ivalue("select count(*) from ActionLog where paperId=29");

        // stale version tag on a brand-new review => the save fails after the
        // review is built in memory but before it is written
        $r = save_review(29, $this->u_lixia,
            ["ovemer" => "2", "revexp" => "2", "if_vtag_match" => "1"],
            null, ["quiet" => true]);
        xassert(!$r);

        $prow = $conf->checked_paper_by_id(29);
        xassert(!$prow->fresh_review_by_user($this->u_lixia));
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperReview where paperId=29"), $nrev);
        // no assignment/unassignment was logged for the review that never was
        xassert_eqq($conf->fetch_ivalue("select count(*) from ActionLog where paperId=29"), $nlog);

        // positive control: a valid self-assign creates exactly one review and
        // logs the self-assignment
        $r = save_review(29, $this->u_lixia, ["ovemer" => "2", "revexp" => "2"]);
        xassert(!!$r);
        xassert_eqq($r->reviewType, REVIEW_PC);
        xassert_neqq($r->rflags & ReviewInfo::RF_SELF_ASSIGNED, 0);
        xassert_eqq($conf->fetch_ivalue("select count(*) from PaperReview where paperId=29"), $nrev + 1);
        $selflog = $conf->fetch_value("select action from ActionLog where paperId=29 and action like ? order by logId desc limit 1",
            "Review {$r->reviewId} self-assigned%");
        xassert_eqq($selflog, "Review {$r->reviewId} self-assigned: PC");

        // clean up
        $conf->qe("delete from PaperReview where paperId=? and reviewId=?", $prow->paperId, $r->reviewId);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $prow->paperId, $r->reviewId);
        $prow->invalidate_reviews();
        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    // A JSON key that names no review field is reported, not dropped silently;
    // the report is a warning, so the rest of the review still saves.
    // `$json_ignore` is maintained by hand against `review_json`’s output, so
    // sweep every review: a key added to the exporter and not to the list shows
    // up here as an “Ignoring unknown fields” warning.
    function test_review_json_round_trip() {
        $pex = new PaperExport($this->u_chair);
        $seen = $n = [];
        $any_ordinal = false;
        foreach ($this->conf->paper_set(["allReviews" => true]) as $prow) {
            $prow->ensure_full_reviews();
            foreach ($prow->all_reviews() as $rrow) {
                $rj = $pex->review_json($prow, $rrow);
                foreach ((array) $rj as $k => $v) {
                    $seen[$k] = true;
                }
                $any_ordinal = $any_ordinal || $rrow->reviewOrdinal > 0;
                $where = "#{$prow->paperId}/{$rrow->reviewId}";
                $rv = new ReviewValues($this->u_chair);
                xassert($rv->parse_json($rj), $where);
                xassert_eqq($rv->full_feedback_text(), "", $where);
                $n[] = $where;
            }
        }
        // the sweep means nothing unless it saw reviews, and saw the keys
        xassert_gt(count($n), 5);
        foreach (["blind", "object", "pid", "rid", "round", "rtype",
                  "status", "version"] as $k) {
            xassert(isset($seen[$k]), "review_json never printed ‘{$k}’");
        }
        // these appear only once some review has been submitted, which depends
        // on where in the collection this runs
        if ($any_ordinal) {
            foreach (["modified_at", "modified_at_text", "ordinal"] as $k) {
                xassert(isset($seen[$k]), "review_json never printed ‘{$k}’");
            }
        }
    }

    function test_review_parse_json_unknown_fields() {
        $rv = new ReviewValues($this->u_mgbaker);
        xassert($rv->parse_json(["ovemer" => 2, "nonesuch" => 1, "another_nonesuch" => 2]));
        xassert_eqq($rv->req["s01"], 2);
        xassert_eqq($rv->full_feedback_text(), "Ignoring unknown fields another_nonesuch and nonesuch\n");
        xassert_eqq($rv->problem_status(), MessageSet::WARNING);

        // an unknown key is reported even when it is all there is
        $rv = new ReviewValues($this->u_mgbaker);
        xassert(!$rv->parse_json(["nonesuch" => 1]));
        xassert_eqq($rv->full_feedback_text(), "Ignoring unknown field nonesuch\n");

        // keys that only `review_json` prints are ignored, so a review read
        // from the API can be sent back unchanged
        $prow = $this->conf->checked_paper_by_id(1);
        $rrow = $prow->checked_review_by_user($this->u_mgbaker);
        $rj = (new PaperExport($this->u_chair))->review_json($prow, $rrow);
        $rv = new ReviewValues($this->u_chair);
        xassert($rv->parse_json($rj));
        xassert_eqq($rv->full_feedback_text(), "");

        // and they are dropped before the field lookup, which would otherwise
        // read `reviewer` as an abbreviation of Reviewer expertise -- taking
        // the reviewer's name as a score and discarding the real one
        $rv = new ReviewValues($this->u_chair);
        xassert($rv->parse_json(["reviewer" => "Mary Baker", "revexp" => 2]));
        xassert_eqq($rv->req["s02"] ?? null, 2);
        xassert_eqq($rv->full_feedback_text(), "");
    }

    // `version` is what `review_json` calls the number `if_vtag_match` tests,
    // so a review read from the API saves back conditionally, and a stale copy
    // of it is refused.
    // `firstName`, `lastName`, and `reviewType` are matched below the field
    // lookup, so a review field of that name takes the key back
    function test_review_parse_json_legacy_aliases() {
        $rv = new ReviewValues($this->u_chair);
        xassert($rv->parse_json(["firstName" => "Bob", "lastName" => "Roberts",
                                 "reviewType" => "external", "ovemer" => 2]));
        xassert_eqq($rv->req["reviewerFirst"], "Bob");
        xassert_eqq($rv->req["reviewerLast"], "Roberts");
        xassert_eqq($rv->req["reviewType"], "external");
        xassert_eqq($rv->full_feedback_text(), "");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "new",
            "rf/1/name" => "First Name",
            "rf/1/type" => "text",
            "rf/1/order" => 40
        ]);
        xassert($sv->execute(), $sv->decorated_feedback_text());
        $f = $this->conf->find_review_field("First Name");
        xassert(!!$f);

        // now the field owns the key, and the reviewer name is untouched
        $rv = new ReviewValues($this->u_chair);
        xassert($rv->parse_json(["firstName" => "Bob"]));
        xassert_eqq($rv->req[$f->short_id], "Bob");
        xassert(!isset($rv->req["reviewerFirst"]));
        xassert_eqq($rv->full_feedback_text(), "");

        // `reviewType` matches no field, so its alias still applies
        $rv = new ReviewValues($this->u_chair);
        xassert($rv->parse_json(["reviewType" => "external"]));
        xassert_eqq($rv->req["reviewType"], "external");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => $f->short_id,
            "rf/1/delete" => 1
        ]);
        xassert($sv->execute(), $sv->decorated_feedback_text());
        xassert(!$this->conf->find_review_field("First Name"));
    }

    function test_review_parse_json_version() {
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        $prow = $conf->checked_paper_by_id(1);
        $rrow = $prow->checked_review_by_user($this->u_mgbaker);
        xassert($rrow->reviewTime > 0);
        $rj = (new PaperExport($this->u_chair))->review_json($prow, $rrow);
        xassert_eqq($rj->version ?? null, $rrow->reviewTime);

        $rv = new ReviewValues($this->u_mgbaker);
        xassert($rv->parse_json($rj));
        xassert_eqq($rv->req["if_vtag_match"] ?? null, $rrow->reviewTime);
        xassert($rv->prepare_save($prow, $rrow));
        $rv->abort_save();

        // the same object one version out of date is an edit conflict
        $rj->version = $rrow->reviewTime - 1;
        $rv = new ReviewValues($this->u_mgbaker);
        xassert($rv->parse_json($rj));
        xassert(!$rv->prepare_save($prow, $rrow));
        $rv->abort_save();
        xassert_str_contains($rv->full_feedback_text(), "Edit conflict");

        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    // JSON supplies types a form cannot, so a value of the wrong type is
    // reported like any other bad value rather than fataling in the report.
    function test_review_parse_json_bad_value_type() {
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        $prow = $conf->checked_paper_by_id(1);
        $rrow = $prow->checked_review_by_user($this->u_mgbaker);
        $rv = new ReviewValues($this->u_mgbaker);
        xassert($rv->parse_json(["ovemer" => [1, 2]]));
        $rv->prepare_save($prow, $rrow);
        $rv->abort_save();
        xassert_str_contains($rv->full_feedback_text(), "Invalid value ‘[1,2]’");

        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    // `ReviewValues::change_list(true)` leads with `new` when this save creates
    // the review (the marker is consistent across the paper, review, and comment
    // APIs); the plain list never does, and an edit of an existing review never
    // does.
    function test_review_change_list_new() {
        $conf = $this->conf;
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        $prow = $conf->checked_paper_by_id(29);
        xassert(!$prow->review_by_user($this->u_lixia));

        // creating a review: `new` leads the full list, is absent from the plain
        // list, and is the only difference between them
        $rv = new ReviewValues($this->u_lixia);
        xassert($rv->parse_json(["ovemer" => 2, "revexp" => 2]));
        xassert($rv->prepare_save($prow, null));
        $full = $rv->change_list(true);
        $plain = $rv->change_list(false);
        xassert_eqq($full[0] ?? null, "new");
        xassert(count($full) > 1);
        xassert(!in_array("new", $plain, true));
        xassert_eqq(array_slice($full, 1), $plain);
        xassert($rv->execute_save());

        $prow = $conf->checked_paper_by_id(29);
        $rrow = $prow->fresh_review_by_user($this->u_lixia);
        xassert(!!$rrow);

        // editing an existing review never reports `new`, even in full mode
        $rv = new ReviewValues($this->u_lixia);
        xassert($rv->parse_json(["ovemer" => 4]));
        xassert($rv->prepare_save($prow, $rrow));
        $editfull = $rv->change_list(true);
        xassert(count($editfull) > 0);
        xassert(!in_array("new", $editfull, true));
        $rv->abort_save();

        // clean up
        $conf->qe("delete from PaperReview where paperId=? and reviewId=?", $prow->paperId, $rrow->reviewId);
        $conf->qe("delete from PaperReviewHistory where paperId=? and reviewId=?", $prow->paperId, $rrow->reviewId);
        $prow->invalidate_reviews();
        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    function test_rflags_type() {
        for ($i = 0; $i <= REVIEW_META; ++$i) {
            xassert_eqq(ReviewInfo::rflags_type(1 << $i), $i);
            xassert_eqq(ReviewInfo::rflags_type((1 << $i) | ReviewInfo::RF_LIVE), $i);
            xassert_eqq(ReviewInfo::rflags_type((1 << $i) | ReviewInfo::RF_LIVE | ReviewInfo::RF_BLIND), $i);
        }
        xassert_eqq(ReviewInfo::RF_LIVE, 1);
        xassert_eqq(ReviewInfo::RFM_NONDRAFT, ReviewInfo::RF_DELIVERED | ReviewInfo::RF_APPROVED | ReviewInfo::RF_SUBMITTED);
        xassert_eqq(ReviewInfo::RFM_NONEMPTY, ReviewInfo::RF_ACKNOWLEDGED | ReviewInfo::RF_DRAFTED | ReviewInfo::RF_DELIVERED | ReviewInfo::RF_APPROVED | ReviewInfo::RF_SUBMITTED);
        xassert_eqq(ReviewInfo::RFM_ASSIGN, ReviewInfo::RF_LIVE | ReviewInfo::RFM_TYPES | ReviewInfo::RF_SELF_ASSIGNED | ReviewInfo::RF_BLIND);
    }

    function test_ensure_full_reviews_preserves_prop_changes() {
        $prow = $this->conf->checked_paper_by_id(30, null, ["reviewSignatures" => true]);
        $rrow = $prow->review_by_user($this->u_lixia);
        $t = ($rrow->reviewSubmitted ? : Conf::$now) + 1;
        $rrow->set_prop("reviewSubmitted", $t);
        xassert($rrow->prop_changed());

        $prow->ensure_full_reviews();
        $rrow2 = $prow->review_by_user($this->u_lixia);
        xassert_neqq($rrow, $rrow2);
        xassert_eqq($rrow->reviewSubmitted, $rrow2->reviewSubmitted);
    }

    /** @param bool $reset_fields
     * @return ReviewInfo */
    static function set_review_status(ReviewInfo $rrow, $status, $reset_fields = false) {
        if ($reset_fields) {
            if ($status >= ReviewInfo::RS_DELIVERED) {
                $f = ", s01=3, s02=1, tfields=null";
            } else if ($status >= ReviewInfo::RS_DRAFTED) {
                $f = ", s01=3, s02=0, tfields=null";
            } else {
                $f = ", s01=0, s02=0, tfields=null";
            }
        } else {
            $f = "";
        }
        $rflags = $rrow->rflags & ~ReviewInfo::RFM_NONEMPTY;
        if ($status >= ReviewInfo::RS_DRAFTED) {
            $rflags |= ReviewInfo::RF_DRAFTED;
        }
        if ($status >= ReviewInfo::RS_ACKNOWLEDGED) {
            $rflags |= ReviewInfo::RF_ACKNOWLEDGED;
        }
        if ($status >= ReviewInfo::RS_APPROVED) {
            $rflags |= ReviewInfo::RF_APPROVED;
        }
        if ($status >= ReviewInfo::RS_DELIVERED) {
            $rflags |= ReviewInfo::RF_DELIVERED;
        }
        if ($status >= ReviewInfo::RS_COMPLETED) {
            $rflags |= ReviewInfo::RF_SUBMITTED;
        }
        $rrow->conf->qe("update PaperReview set reviewSubmitted=?, reviewModified=?, timeApprovalRequested=?, reviewNeedsSubmit=?, rflags=?{$f} where paperId=? and reviewId=?",
            $status >= ReviewInfo::RS_COMPLETED ? Conf::$now : 0,
            $status >= ReviewInfo::RS_DRAFTED ? Conf::$now
                : ($status >= ReviewInfo::RS_ACKNOWLEDGED ? 1 : 0),
            $rrow->reviewType === REVIEW_EXTERNAL && $rrow->conf->ext_subreviews > 1
                ? ($status >= ReviewInfo::RS_APPROVED ? -Conf::$now
                        : ($status >= ReviewInfo::RS_DELIVERED ? Conf::$now : 0))
                : 0,
            $status >= ReviewInfo::RS_DELIVERED ? 0 : 1,
            $rflags,
            $rrow->paperId, $rrow->reviewId);
        $rrow = $rrow->prow->fresh_review_by_id($rrow->reviewId);
        assert($rrow->reviewStatus === $status);
        return $rrow;
    }

    function test_external_review_update_matrix() {
        $this->conf->save_refresh_setting("viewrevid_ext", null);
        $this->conf->save_refresh_setting("pcrev_editdelegate", 2);
        xassert_eqq($this->conf->setting("viewrev_ext"), null);
        xassert_eqq($this->conf->setting("viewrevid_ext"), null);
        xassert_eqq($this->conf->setting("pcrev_editdelegate"), 2);
        xassert_eqq($this->conf->setting("extrev_chairreq"), 1);
        xassert_gt($this->conf->ext_subreviews, 1);
        MailChecker::clear();

        // request review on paper 16
        $u_floyd = $this->u_floyd;
        $xqreq = new Qrequest("POST", ["email" => "external4@_.com", "name" => "Rrhea Bisers", "affiliation" => "Charli Fan Club"]);
        $p16 = $this->conf->checked_paper_by_id(16);
        $result = RequestReview_API::requestreview($u_floyd, $xqreq, $p16);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        xassert_eqq($result->content["action"], "propose");

        // confirm proposal
        $xqreq = new Qrequest("POST", ["email" => "external4@_.com"]);
        $result = RequestReview_API::requestreview($this->u_chair, $xqreq, $p16);
        xassert($result->content["ok"]);
        xassert_eqq($result->content["action"], "request");

        // check that new review exists
        $u_ext4 = $this->conf->checked_user_by_email("external4@_.com");
        xassert_eqq($u_ext4->firstName, "Rrhea");
        xassert_eqq($u_ext4->lastName, "Bisers");
        $p16->load_reviews(true);
        $r16x = $p16->review_by_user($u_ext4);
        xassert(!!$r16x);
        xassert_eqq($r16x->reviewSubmitted, 0);
        xassert_eqq($r16x->reviewModified, 0);
        xassert_eqq($r16x->timeApprovalRequested, 0);
        xassert_eqq($r16x->reviewNeedsSubmit, 1);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_EMPTY);


        // empty save moves to accepted
        $r16x = save_review($p16, $u_ext4, ["update" => 1], $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);
        // XXX should send acceptance email


        // change a field => review becomes drafted
        $revqreq = ["update" => 1, "ovemer" => 3];
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_EMPTY, true);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_ACKNOWLEDGED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DRAFTED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DELIVERED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_APPROVED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_COMPLETED);


        // request readiness without completing required fields
        $revqreq = ["ready" => 1, "ovemer" => 3];
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_EMPTY, true);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_ACKNOWLEDGED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DRAFTED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DELIVERED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_APPROVED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_COMPLETED);


        // request readiness with all required fields
        $revqreq = ["ready" => 1, "ovemer" => 3, "revexp" => 1];
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_EMPTY, true);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_ACKNOWLEDGED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DRAFTED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DELIVERED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_APPROVED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_COMPLETED);


        // request unreadiness
        $revqreq = ["ready" => 0, "ovemer" => 3, "revexp" => 1];
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_EMPTY, true);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_ACKNOWLEDGED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DRAFTED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DELIVERED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_APPROVED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_COMPLETED);


        // external reviewer requests approval (ignored)
        $revqreq = ["ready" => 1, "approval" => "approved", "ovemer" => 3, "revexp" => 1];
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_EMPTY, true);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_ACKNOWLEDGED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DRAFTED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DELIVERED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DELIVERED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_APPROVED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED);
        $r16x = save_review($p16, $u_ext4, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_COMPLETED);


        // requester approval is not ignored
        $revqreq = ["approval" => "approved"];
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_EMPTY, true);
        $r16x = save_review($p16, $u_floyd, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_EMPTY);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_ACKNOWLEDGED, true);
        $r16x = save_review($p16, $u_floyd, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_ACKNOWLEDGED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DRAFTED, true);
        $r16x = save_review($p16, $u_floyd, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_DRAFTED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_DELIVERED, true);
        $r16x = save_review($p16, $u_floyd, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_APPROVED, true);
        $r16x = save_review($p16, $u_floyd, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_APPROVED);

        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED, true);
        $r16x = save_review($p16, $u_floyd, $revqreq, $r16x, ["quiet" => true]);
        xassert_eqq($r16x->reviewStatus, ReviewInfo::RS_COMPLETED);
    }

    function test_invalid_updates() {
        $p16 = $this->conf->checked_paper_by_id(16);
        $u_ext4 = $this->conf->checked_user_by_email("external4@_.com");
        $r16x = $p16->review_by_user($u_ext4);
        $r16x = self::set_review_status($r16x, ReviewInfo::RS_COMPLETED, true);
        $r16x = save_review($p16, $u_ext4, ["ovemer" => 4, "revexp" => 1], $r16x);
        xassert_eqq($r16x->fidval("s01"), 4);
        xassert_eqq($r16x->fidval("s02"), 1);
        $rt = $r16x->reviewTime;

        // test update by wrong user
        save_review($p16, $this->u_mgbaker, ["ovemer" => 3, "revexp" => 1], $r16x, ["quiet" => true]);
        $r16x = $p16->fresh_review_by_user($u_ext4);
        xassert_eqq($r16x->fidval("s01"), 4);
        xassert_eqq($r16x->fidval("s02"), 1);
        xassert_eqq($r16x->reviewTime, $rt);

        // test upload by correct user of incorrect form
        $review1A = file_get_contents(SiteLoader::resolve("test/review1A.txt"));
        $rv = (new ReviewValues($u_ext4))->set_text($review1A, "review1A.txt");
        xassert($rv->parse_text());
        xassert(!$rv->check_and_save($p16));
        $r16x = $p16->fresh_review_by_user($u_ext4);
        xassert_eqq($r16x->reviewTime, $rt);
        xassert_str_contains($rv->full_feedback_text(), "Submission ID does not match");
    }

    function test_rv_self_assignment() {
        $p16 = $this->conf->checked_paper_by_id(16);
        $u_rguerin = $this->conf->checked_user_by_email("rguerin@ibm.com");
        $r16g = $p16->review_by_user($u_rguerin);
        xassert(!$r16g);
        $r16f = $p16->review_by_user($this->u_floyd);
        xassert(!!$r16f);

        // allow self assignment
        xassert_eqq($this->conf->setting("pcrev_any"), 1);
        $r16g = save_review($p16, $u_rguerin, ["ovemer" => 3, "revexp" => 1]);
        xassert(!!$r16g);
        xassert_eqq($r16g->fidval("s01"), 3);
        xassert_eqq($r16g->fidval("s02"), 1);
        $r16f = save_review($p16, $this->u_floyd, ["ovemer" => 1, "revexp" => 3]);
        xassert(!!$r16f);
        xassert_eqq($r16f->fidval("s01"), 1);
        xassert_eqq($r16f->fidval("s02"), 3);

        // delete self-assigned review
        $this->conf->qe("delete from PaperReview where paperId=? and reviewId=?", $r16g->paperId, $r16g->reviewId);
        $p16->invalidate_reviews();
        Contact::update_rights();
        $r16g = $p16->review_by_user($u_rguerin);
        xassert(!$r16g);

        // deny self assignment
        $this->conf->save_refresh_setting("pcrev_any", null);
        $r16g = save_review($p16, $u_rguerin, ["ovemer" => 2, "revexp" => 4], null, ["quiet" => true]);
        xassert(!$r16g);
        $r16g = $p16->fresh_review_by_user($u_rguerin);
        xassert(!$r16g);
        $r16f = save_review($p16, $this->u_floyd, ["ovemer" => 4, "revexp" => 2]);
        xassert(!!$r16f);
        xassert_eqq($r16f->fidval("s01"), 4);
        xassert_eqq($r16f->fidval("s02"), 2);
    }

    function test_rv_self_assignment_random_id() {
        $conf = $this->conf;
        $p16 = $conf->checked_paper_by_id(16);
        $u_rguerin = $conf->checked_user_by_email("rguerin@ibm.com");
        xassert(!$p16->fresh_review_by_user($u_rguerin));

        // a self-assigned review's row is created by `execute_save`, i.e. inside
        // the PaperReview/PaperReviewHistory lock that `_apply_req` takes to
        // assign the review ordinal. With `random_pids`, that insert routes
        // through DatabaseIDRandomizer, which consults `IDReservation` -- a
        // table the lock does not name, so MySQL refuses the query.
        $conf->save_refresh_setting("pcrev_any", 1);
        $conf->save_refresh_setting("random_pids", 1);

        // cool the randomizer, as in a fresh request: `available_id` only
        // queries `IDReservation` when its candidate-ID cache is cold, and an
        // earlier test may have left that cache warm
        $conf->id_randomizer()->cleanup();

        $nerrors = Dbl::$nerrors;
        $r16g = save_review($p16, $u_rguerin, [
            "ovemer" => 3, "revexp" => 1, "papsum" => "Summary",
            "comaut" => "For the authors", "ready" => true
        ]);
        xassert_eqq(Dbl::$nerrors, $nerrors);

        // the review is still created, submitted, and given an ordinal
        xassert(!!$r16g);
        if ($r16g) {
            xassert_eqq($r16g->fidval("s01"), 3);
            xassert($r16g->reviewStatus >= ReviewInfo::RS_COMPLETED);
            xassert_gt($r16g->reviewOrdinal, 0);
        }

        // clean up
        if ($r16g) {
            $conf->qe("delete from PaperReview where paperId=? and reviewId=?",
                $r16g->paperId, $r16g->reviewId);
            $p16->invalidate_reviews();
            Contact::update_rights();
        }
        $conf->save_refresh_setting("random_pids", null);
        $conf->save_refresh_setting("pcrev_any", null);
        $conf->id_randomizer()->cleanup();
    }

    function test_empty_review_form() {
        $p16 = $this->conf->checked_paper_by_id(16);
        $r16f = save_review($p16, $this->u_floyd, ["ready" => true]);
        $r16f_ts = $r16f->reviewSubmitted;
        xassert_gt($r16f_ts, 0);
        xassert_eqq($r16f->fidval("s01"), 4);
        xassert_eqq($r16f->fidval("s02"), 2);

        $emptyform = file_get_contents(SiteLoader::resolve("test/review0.txt"));
        $s16 = str_replace("#0", "#16", $emptyform);
        $rv = (new ReviewValues($this->u_floyd))->set_text($s16, "review16.txt");
        $rv->parse_text();
        $rv->check_and_save($p16);
        xassert_eqq($rv->json_report(), ["blank" => ["#16"]]);

        $r16f2 = $p16->fresh_review_by_user($this->u_floyd);
        xassert_eqq($r16f2->reviewSubmitted, $r16f_ts);
        xassert_eqq($r16f2->fidval("s01"), 4);
        xassert_eqq($r16f2->fidval("s02"), 2);
    }

    function test_rv_unsubmit() {
        $p16 = $this->conf->checked_paper_by_id(16);
        $r16f = $p16->review_by_user($this->u_floyd);
        xassert_gt($r16f->reviewSubmitted, 0);

        // user cannot unsubmit their own review
        $rv = new ReviewValues($this->u_floyd);
        $rv->set_can_unsubmit(true);
        $rv->parse_qreq(new Qrequest("POST", ["ready" => false]));
        $rv->check_and_save($p16, $r16f);

        $r16f = $p16->fresh_review_by_user($this->u_floyd);
        xassert_gt($r16f->reviewSubmitted, 0);

        // admin can unsubmit another review
        $rv = new ReviewValues($this->u_chair);
        $rv->set_can_unsubmit(true);
        $rv->parse_qreq(new Qrequest("POST", ["ready" => false]));
        $rv->check_and_save($p16, $r16f);

        $r16f = $p16->fresh_review_by_user($this->u_floyd);
        xassert_eqq($r16f->reviewSubmitted, 0);
    }

    function test_bulk_unsubmit() {
        $p16 = $this->conf->checked_paper_by_id(16);
        $r16f = $p16->review_by_user($this->u_floyd);
        $r16f = save_review($p16, $this->u_floyd, ["ready" => true]);
        xassert_gt($r16f->reviewSubmitted, 0);

        xassert_assign($this->u_chair, "paper,action,user\n16,unsubmitreview,floyd");

        $r16f = $p16->fresh_review_by_user($this->u_floyd);
        xassert_eqq($r16f->reviewSubmitted, 0);
    }

    function test_set_allow_review_requests() {
        $this->conf->save_refresh_setting("extrev_chairreq", 2);
        $this->conf->save_refresh_setting("pcrev_editdelegate", 2);
        Contact::update_rights();
        MailChecker::clear();
    }

    #[RequireCdb(true)]
    function test_requested_reviewer_placeholder() {
        if (!($cdb = $this->conf->contactdb())) {
            return;
        }

        $u_ext2p = $this->conf->user_by_email("external2p@_.com");
        xassert(!$u_ext2p);

        $uc_ext2p = $this->conf->cdb_user_by_email("external2p@_.com");
        xassert(!$uc_ext2p);
        $result = Dbl::qe($cdb, "insert into ContactInfo set firstName='Thorsten', lastName='Gorsten', email='external2p@_.com', affiliation='Brandeis University', collaborators='German Strawberries', password='', cflags=2");
        assert(!Dbl::is_error($result));
        Dbl::free($result);

        $uc_ext2p = $this->conf->fresh_cdb_user_by_email("external2p@_.com");
        xassert(!!$uc_ext2p);
        $this->conf->invalidate_user($uc_ext2p, true);

        $xqreq = new Qrequest("POST", ["email" => "external2p@_.com", "name" => "Jo March", "affiliation" => "Concord"]);
        $paper17 = $this->conf->checked_paper_by_id(17);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);

        $u_ext2p = $this->conf->checked_user_by_email("external2p@_.com");
        xassert(!$u_ext2p->is_placeholder());
    }

    function test_request_reviewer_primary() {
        $this->conf->qe("delete from ContactPrimary where contactId in (select contactId from ContactInfo where email like 'mobert%')");
        $this->conf->qe("delete from ContactInfo where email like 'mobert%'");

        $result = $this->conf->qe("insert into ContactInfo (firstName, lastName, email, affiliation, collaborators, password, cflags) values
            ('Robert', 'Mobert', 'mobert1@_.com', 'Brandeis', 'German Strawberries', '', 0),
            ('Robert', 'Mobert', 'mobert2@_.com', 'Brandeis', 'German Strawberries', '', 0),
            ('Robert', 'Mobert', 'mobert1p@_.com', 'Brandeis', 'German Strawberries', '', 0)");
        xassert(!Dbl::is_error($result));
        $mobert1 = $this->conf->fresh_user_by_email("mobert1@_.com");
        $mobert2 = $this->conf->fresh_user_by_email("mobert2@_.com");
        $mobert1p = $this->conf->fresh_user_by_email("mobert1p@_.com");
        (new ContactPrimary)->link($mobert1, $mobert1p);
        (new ContactPrimary)->link($mobert2, $mobert1p);

        MailChecker::clear();
        $xqreq = new Qrequest("POST", ["email" => "mobert1@_.com", "name" => "Bobby Bobert", "affiliation" => "Brandeis"]);
        $paper17 = $this->conf->checked_paper_by_id(17);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::check_db("t_paperstatus-primary-request-01");

        $assignset = new AssignmentSet($this->u_chair);
        $assignset->parse("paper,action,user\n18,external,mobert2@_.com");
        $ok = $assignset->execute();
        xassert($ok);
        MailChecker::check0(); // XXXXXX

        $p18 = $this->conf->checked_paper_by_id(18);
        xassert(!$p18->review_by_user($mobert2));
        xassert(!!$p18->review_by_user($mobert1p));
    }

    #[RequireCdb(true)]
    function test_cdb_request_reviewer_primary() {
        if (!($cdb = $this->conf->contactdb())) {
            return;
        }

        Dbl::qe($cdb, "delete from ContactPrimary where contactId in (select contactDbId from ContactInfo where email like 'bobert%')");
        Dbl::qe($cdb, "delete from ContactInfo where email like 'bobert%'");
        $this->conf->qe("delete from ContactPrimary where contactId in (select contactId from ContactInfo where email like 'bobert%')");
        $this->conf->qe("delete from ContactInfo where email like 'bobert%'");

        $result = Dbl::qe($cdb, "insert into ContactInfo (firstName, lastName, email, affiliation, collaborators, password, cflags) values
            ('Robert', 'Bobert', 'bobert1@_.com', 'Brandeis', 'German Strawberries', '', 0),
            ('Robert', 'Bobert', 'bobert2@_.com', 'Brandeis', 'German Strawberries', '', 0),
            ('Robert', 'Bobert', 'bobert1p@_.com', 'Brandeis', 'German Strawberries', '', 0)");
        xassert(!Dbl::is_error($result));
        $bobert1 = $this->conf->fresh_cdb_user_by_email("bobert1@_.com");
        $bobert2 = $this->conf->fresh_cdb_user_by_email("bobert2@_.com");
        $bobert1p = $this->conf->fresh_cdb_user_by_email("bobert1p@_.com");
        (new ContactPrimary)->link($bobert1, $bobert1p);
        (new ContactPrimary)->link($bobert2, $bobert1p);

        MailChecker::clear();
        $xqreq = new Qrequest("POST", ["email" => "bobert1@_.com", "name" => "Bobby Bobert", "affiliation" => "Brandeis"]);
        $paper17 = $this->conf->checked_paper_by_id(17);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        MailChecker::check_db("t_paperstatus-cdb-primary-request-01");

        $assignset = new AssignmentSet($this->u_chair);
        $assignset->parse("paper,action,user\n18,external,bobert2@_.com");
        $ok = $assignset->execute();
        xassert($ok);
        MailChecker::check0(); // XXXXXX

        $lbobert2 = $this->conf->user_by_email("bobert2@_.com");
        $lbobert1p = $this->conf->checked_user_by_email("bobert1p@_.com");
        $p18 = $this->conf->checked_paper_by_id(18);
        xassert(!$lbobert2 || !$p18->review_by_user($lbobert2));
        xassert(!!$p18->review_by_user($lbobert1p));
    }

    /** RF_BOT_EDITED says the current version's PC-visible content came from a
     * bot; RF_BOT_EDITED_PREVIOUS remembers that some earlier version did.
     * Neither bit moves on an edit the PC cannot see, in either direction, so
     * an administrators-only edit never changes who the content is credited to. */
    function test_bot_edited_rflags() {
        $conf = $this->conf;

        // set here rather than inherited from an earlier test, so this test
        // means the same thing when it is run alone
        $rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        // an administrators-only field, so the test can make an edit that
        // falls below the visibility the bot bits move on
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "t09",
            "rf/1/name" => "Bot test admin notes",
            "rf/1/visibility" => "admin",
            "rf/1/order" => 9
        ]);
        xassert($sv->execute());
        xassert_eqq($conf->review_form()->field("t09")->view_score, VIEWSCORE_REVIEWERONLY);

        // #11 has no seeded review from mgbaker, and nothing else in this class
        // touches it
        $reviewer = $conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        $this->u_chair->assign_review(11, $reviewer, REVIEW_PC);

        // the same person, acting as a bot. `set_acting_bot` marks the Contact
        // object, so this must be a copy: the cached user is shared with every
        // other test in the process.
        $botr = $conf->fresh_user_by_email("mgbaker@cs.stanford.edu");
        $botr->set_acting_bot();
        xassert($botr->is_acting_bot());
        xassert(!$reviewer->is_acting_bot());

        // every save below leaves the review a draft, which notifies no one, so
        // the test stays out of the mail queue

        // a bot writes PC-visible content
        $rrow = save_review(11, $botr, ["ovemer" => 2, "revexp" => 1, "papsum" => "Bot summary"]);
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED, ReviewInfo::RF_BOT_EDITED);
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED_PREVIOUS, 0);

        // a person rewrites it, and the bot mark moves to PREVIOUS
        $rrow = save_review(11, $reviewer, ["ovemer" => 3, "papsum" => "Human summary"]);
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED, 0);
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED_PREVIOUS, ReviewInfo::RF_BOT_EDITED_PREVIOUS);

        // a bot edit the PC cannot see does not claim the content
        $rrow = save_review(11, $botr, ["t09" => "Bot admin note"]);
        xassert_eqq($rrow->fidval("t09"), "Bot admin note\n");
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED, 0);

        // a bot edit the PC can see does
        $rrow = save_review(11, $botr, ["papsum" => "Bot summary again"]);
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED, ReviewInfo::RF_BOT_EDITED);

        // and symmetrically, a person's administrators-only edit does not take
        // the credit back
        $rrow = save_review(11, $reviewer, ["t09" => "Human admin note"]);
        xassert_eqq($rrow->fidval("t09"), "Human admin note\n");
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED, ReviewInfo::RF_BOT_EDITED);
        xassert_eqq($rrow->rflags & ReviewInfo::RF_BOT_EDITED_PREVIOUS, ReviewInfo::RF_BOT_EDITED_PREVIOUS);

        // a save that changes nothing writes no version: the bits are never a
        // reason on their own to record one
        $rflags = $rrow->rflags;
        $review_time = $rrow->reviewTime;
        $rrow = save_review(11, $reviewer, ["t09" => "Human admin note"]);
        xassert_eqq($rrow->rflags, $rflags);
        xassert_eqq($rrow->reviewTime, $review_time);

        // each history row carries the credit of the version it supersedes,
        // rather than the current version's -- the point of a per-version bit
        $nbot = $nhuman = 0;
        $result = $conf->qe("select rflags from PaperReviewHistory where paperId=11 and reviewId=?", $rrow->reviewId);
        while (($row = $result->fetch_row())) {
            if ((intval($row[0]) & ReviewInfo::RF_BOT_EDITED) !== 0) {
                ++$nbot;
            } else {
                ++$nhuman;
            }
        }
        $result->close();
        xassert($nbot > 0);
        xassert($nhuman > 0);

        // clean up
        xassert($rrow->delete($this->u_chair));
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1, "rf/1/id" => "t09", "rf/1/delete" => true
        ]);
        xassert($sv->execute());
        $conf->save_refresh_setting("rev_open", $rev_open);
        Contact::update_rights();
    }

    // A bot has no anonymity interest, so review anonymity does not hide that a
    // machine wrote a review -- and the marker travels with the name, into
    // plain text as well as HTML. Everything else still applies: the caller
    // must be able to read the review, and hold the scope to read reviews.
    function test_bot_review_identity() {
        $conf = $this->conf;
        $bemail = "reviewbot@" . Contact::BOT_EMAIL_DOMAIN;
        $conf->qe("delete from ContactInfo where email=?", $bemail);
        $conf->invalidate_caches("users", "pc");
        $bot = (new UserStatus($conf->root_user()))->save_user((object) [
            "email" => $bemail, "bot" => true, "name" => "Reviewbot"
        ]);
        xassert(!!$bot);
        xassert($bot->is_bot());

        $rev_open = $conf->setting("rev_open");
        $au_seerev = $conf->setting("au_seerev");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("rev_blind", Conf::BLIND_ALWAYS);
        // set here rather than inherited from an earlier test, so this one
        // means the same thing run alone
        $conf->save_refresh_setting("au_seerev", 2);
        Contact::update_rights();

        // a human reviewer of the same paper, as the control: whatever the bot
        // gets must be something this one does not
        $hemail = "humanrev@_.com";
        $conf->qe("delete from ContactInfo where email=?", $hemail);
        $conf->invalidate_caches("users", "pc");
        $human = (new UserStatus($conf->root_user()))->save_user((object) [
            "email" => $hemail, "name" => "Human Reviewer", "roles" => ["pc"]
        ]);
        xassert(!!$human);

        // the bot reviews #17, as a draft to begin with
        $prow = $conf->checked_paper_by_id(17);
        $this->u_chair->assign_review(17, $bot, REVIEW_PC);
        $this->u_chair->assign_review(17, $human, REVIEW_PC);
        save_review(17, $bot, ["ovemer" => 2, "revexp" => 1, "papsum" => "Bot summary",
                               "comaut" => "Bot comments"], null, ["quiet" => true]);
        $prow = $conf->checked_paper_by_id(17);
        $brow = fresh_review($prow, $bot);
        xassert(!!$brow);
        $hrow = fresh_review($prow, $human);
        xassert(!!$hrow);

        // an author cannot see a draft, so there is no identity to see either
        $au = $this->u_mjh;
        xassert(!$au->can_view_review($prow, $brow));
        xassert(!$au->can_view_review_identity($prow, $brow));

        // RF_BOT is set when the row is inserted and never changes, so what
        // keeps it true is that nothing moves a review across the boundary --
        // and a draft is the only kind of review that can be claimed at all.
        // The destination must be an account the caller is signed in as, so the
        // reachable case is a chair claiming a bot's draft for themselves; the
        // other direction cannot be reached, since a bot never appears in a
        // session.
        $qreq = (new Qrequest("POST", ["p" => "17", "r" => "{$brow->reviewId}",
                                       "email" => "chair@_.com"]))
            ->set_qsession(MemoryQsession::make("botclaim", ["u" => "chair@_.com"]));
        $jr = RequestReview_API::claimreview($this->u_chair, $qreq, $prow);
        xassert_eqq($jr->content["ok"] ?? null, false);
        xassert_str_contains(json_encode($jr->content), "Bot reviews cannot be reassigned");
        xassert_eqq($prow->fresh_review_by_id($brow->reviewId)->contactId, $bot->contactId);

        // Before the human submits theirs: with reviews visible only after
        // review, a PC member can see that #17 has reviews without being able
        // to read them. The marker must not leak through search there -- a
        // reader who may not read the review may not learn a machine wrote it.
        $viewrev = $conf->setting("viewrev");
        $viewrevid = $conf->setting("viewrevid");
        // both: identity visibility is its own setting, and with it left open
        // this reader could see every reviewer's name anyway
        $conf->save_refresh_setting("viewrev", Conf::VIEWREV_AFTERREVIEW);
        $conf->save_refresh_setting("viewrevid", Conf::VIEWREV_AFTERREVIEW);
        Contact::update_rights();
        $hu = $conf->checked_user_by_email($hemail);
        xassert($hu->can_view_review_assignment($prow, $brow));
        xassert(!$hu->can_view_review($prow, $brow));
        xassert(!$hu->can_view_review_identity($prow, $brow));
        xassert_search($hu, "re:ai", "");
        $conf->save_refresh_setting("viewrev", $viewrev);
        $conf->save_refresh_setting("viewrevid", $viewrevid);
        Contact::update_rights();

        // submitted: the author reads it, and reviewing is blind -- so the
        // human reviewer stays anonymous and the bot does not
        save_review(17, $bot, ["ovemer" => 2, "revexp" => 1, "papsum" => "Bot summary",
                               "comaut" => "Bot comments", "ready" => true], null, ["quiet" => true]);
        save_review(17, $human, ["ovemer" => 2, "revexp" => 1, "papsum" => "Human summary",
                                 "comaut" => "Human comments", "ready" => true], null, ["quiet" => true]);
        $prow = $conf->checked_paper_by_id(17);
        $brow = fresh_review($prow, $bot);
        $hrow = fresh_review($prow, $human);
        xassert($au->can_view_review($prow, $brow));
        xassert($au->can_view_review($prow, $hrow));
        xassert($au->can_view_review_identity($prow, $brow));
        xassert(!$au->can_view_review_identity($prow, $hrow));

        // the name carries the mark, in HTML and in the plain text authors
        // read in mail
        xassert_str_contains($au->reviewer_html_for($brow), "AI");
        xassert_str_contains($au->name_text_for($bot), "(AI)");
        $t = $conf->review_form()->unparse_text($prow, $brow, $au,
            ReviewForm::UNPARSE_NO_AUTHOR_SEEN);
        xassert_str_contains($t, "* Reviewer: ");
        xassert_str_contains($t, "(AI)");
        // and a human reviewer's name is not marked, so the mark means something
        xassert(!str_contains($this->u_chair->reviewer_html_for($hrow), "AI"));

        // the account kind is stored on the review, so nothing has to look the
        // reviewer up to know it
        xassert_neqq($brow->rflags & ReviewInfo::RF_BOT, 0);
        xassert_eqq($hrow->rflags & ReviewInfo::RF_BOT, 0);

        // and search reads it: `re:ai` selects exactly the bot reviews
        xassert_search($this->u_chair, "re:ai", "17");
        xassert_search($this->u_chair, "re:bot", "17");
        xassert_search($this->u_chair, "17 AND re:ai>1", "");
        // an author sees a bot review as one, since identity is not hidden
        xassert_search($au, "re:ai", "17");
        // but an author who may not read reviews at all learns nothing from
        // the search either -- the marker is not a side channel
        $conf->save_refresh_setting("au_seerev", null);
        Contact::update_rights();
        $au2 = $conf->checked_user_by_email($au->email);
        xassert(!$au2->can_view_review($prow, $brow));
        xassert_search($au2, "re:ai", "");
        $conf->save_refresh_setting("au_seerev", 2);
        Contact::update_rights();

        // the review JSON says so in a form a program can read, since
        // `reviewer` carries the mark as HTML
        $pex = new PaperExport($au);
        $rj = $pex->review_json($prow, $brow);
        xassert_eqq($rj->reviewer_bot ?? null, true);
        xassert_eqq(($pex->review_json($prow, $hrow))->reviewer_bot ?? null, null);

        // a token that cannot read reviews still sees nothing
        $au->set_scope("submission:read");
        xassert(!$au->can_view_review_identity($prow, $brow));
        $au->set_scope();

        // the stored bit and the account agree; the invariant is what catches
        // a path that moves a review and forgets that the bit describes the
        // reviewer
        xassert(ConfInvariants::test_all($conf));

        // clean up: #17's other tests count its reviews
        foreach ([$bot->contactId, $human->contactId] as $cid) {
            $conf->qe("delete from PaperReview where paperId=17 and contactId=?", $cid);
            $conf->qe("delete from PaperReviewHistory where paperId=17 and contactId=?", $cid);
        }
        $conf->qe("delete from ContactInfo where email?a", [$bemail, $hemail]);
        $conf->save_refresh_setting("rev_open", $rev_open);
        $conf->save_refresh_setting("au_seerev", $au_seerev);
        $conf->invalidate_caches("users", "pc");
        Contact::update_rights();
    }

    function test_retract_review_cc_not_template() {
        // The @retractrequest notice cc's the requester; a user's display name
        // must never be treated as mail-template text -- keywords embedded in a
        // name were expanded with the recipient's rights, leaking hidden
        // reviews, admin comments, and decisions into the sender's own copy.
        $conf = $this->conf;
        $old_rev_open = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        // give the requester a name containing mail keywords
        $floyd = $this->u_floyd;
        $old_last = $floyd->lastName;
        $kwname = "Floyd {{TITLE}} %NUMBER%";
        $floyd->set_prop("lastName", $kwname);
        xassert($floyd->save_prop());

        // floyd delegates paper 22 to an external reviewer, then retracts it
        $this->u_chair->assign_review(22, $floyd, REVIEW_SECONDARY);
        $ext = Contact::make_keyed($conf, ["email" => "retractee@_.com", "name" => "Ret Ractee"])->store();
        $floyd->assign_review(22, $ext, REVIEW_EXTERNAL);

        MailChecker::clear();
        $paper22 = $conf->checked_paper_by_id(22);
        $result = RequestReview_API::retractreview($floyd, new Qrequest("POST", ["email" => "retractee@_.com"]), $paper22);
        xassert($result->content["ok"]);

        // floyd is cc'd; his name appears literally, its keywords unexpanded
        xassert_eqq(count(MailChecker::$preps), 1);
        $cc = preg_replace('/\r?\n[ \t]+/', " ", MailChecker::$preps[0]->headers["cc"] ?? "");
        xassert_str_contains($cc, $kwname);

        // clean up
        $floyd->set_prop("lastName", $old_last);
        $floyd->save_prop();
        $this->u_chair->assign_review(22, $floyd, 0);
        $conf->save_refresh_setting("rev_open", $old_rev_open);
        Contact::update_rights();
        MailChecker::clear();
    }

    function test_proposal_search() {
        // `proposal:` matches papers with pending review requests (ReviewRequest
        // rows). Exercises every parse branch — comparison, round, contact,
        // any/none, and the combined form — so a future refactor of
        // Proposal_SearchTerm::parse is covered.
        $conf = $this->conf;
        $old_chairreq = $conf->setting("extrev_chairreq");
        $old_revopen = $conf->setting("rev_open");
        $conf->save_refresh_setting("extrev_chairreq", 1);
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();
        MailChecker::clear();

        $chair = $this->u_chair;

        // a PC reviewer proposes a (registered) external reviewer -> a pending
        // ReviewRequest. The request is keyed by email (no contactId column), so
        // `proposal:EMAIL` matches via the request's resolved reviewer identity.
        $proposee = Contact::make_keyed($conf, ["email" => "proposalsearch@_.com", "name" => "Prop Search"])->store();
        xassert(!!$proposee);
        $paper17 = $conf->checked_paper_by_id(17);
        $xqreq = new Qrequest("POST", ["email" => "proposalsearch@_.com", "name" => "Prop Search", "affiliation" => "PS Inc"]);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert_eqq($result->content["action"] ?? null, "propose");
        MailChecker::clear();

        // pin the request to a known round so `proposal:ROUND` is testable
        $r1 = $conf->round_number("R1");
        xassert($r1 > 0);
        $conf->qe("update ReviewRequest set reviewRound=? where paperId=? and email=?", $r1, 17, "proposalsearch@_.com");

        // chair can view review identities, so the proposal is visible.
        // Exercises the comparison, round, any, contact, and combined branches.
        xassert_in_eqq(17, (new PaperSearch($chair, "proposal:any"))->paper_ids());
        xassert_in_eqq(17, (new PaperSearch($chair, "proposal:>0"))->paper_ids());
        xassert_in_eqq(17, (new PaperSearch($chair, "proposal:R1"))->paper_ids());
        xassert_in_eqq(17, (new PaperSearch($chair, "proposal:proposalsearch@_.com"))->paper_ids());
        xassert_in_eqq(17, (new PaperSearch($chair, "proposal:R1:proposalsearch@_.com>0"))->paper_ids());
        // `re:proposal` delegates to Proposal_SearchTerm
        xassert_in_eqq(17, (new PaperSearch($chair, "re:proposal"))->paper_ids());

        // negatives: wrong round, none, empty comparison, and a resolvable-but-
        // non-matching contact. `none` is a count, not the unnamed round, so
        // it matches papers without proposals; `unnamed` names the round.
        xassert_not_in_eqq(17, (new PaperSearch($chair, "proposal:R2"))->paper_ids());
        xassert_not_in_eqq(17, (new PaperSearch($chair, "proposal:none"))->paper_ids());
        xassert_in_eqq(1, (new PaperSearch($chair, "proposal:none"))->paper_ids());
        xassert_not_in_eqq(17, (new PaperSearch($chair, "proposal:unnamed"))->paper_ids());
        xassert_not_in_eqq(1, (new PaperSearch($chair, "proposal:unnamed"))->paper_ids());
        xassert_not_in_eqq(17, (new PaperSearch($chair, "proposal:=0"))->paper_ids());
        xassert_not_in_eqq(17, (new PaperSearch($chair, "proposal:mgbaker@cs.stanford.edu"))->paper_ids());

        // an unresolvable contact is reported to an administrator
        $s = new PaperSearch($chair, "proposal:nosuchzzz-xyz");
        $s->paper_ids();
        xassert_str_contains($s->full_feedback_text(), "not found");

        // clean up: retract the proposal, drop the reviewer, restore settings
        $xqreq = new Qrequest("POST", ["email" => "proposalsearch@_.com"]);
        $result = RequestReview_API::retractreview($this->u_lixia, $xqreq, $paper17);
        xassert($result instanceof JsonResult);
        xassert_eqq($conf->fetch_ivalue("select count(*) from ReviewRequest where paperId=? and email=?", 17, "proposalsearch@_.com"), 0);
        $conf->qe("delete from ContactInfo where contactId=?", $proposee->contactId);
        $conf->invalidate_user($proposee);
        $conf->save_refresh_setting("extrev_chairreq", $old_chairreq);
        $conf->save_refresh_setting("rev_open", $old_revopen);
        Contact::update_rights();
        MailChecker::clear();
    }

    function test_conflicted_requester_subreview() {
        // A requester's privilege over an external subreview
        // (pcrev_editdelegate) must not survive a conflict with the
        // submission, unless an administrator overrides the conflict and
        // keeps the requester associated with it (review assignment or
        // discussion lead).
        $old_rev_open = $this->conf->setting("rev_open");
        $old_editdelegate = $this->conf->setting("pcrev_editdelegate");
        $old_chairreq = $this->conf->setting("extrev_chairreq");
        $this->conf->save_refresh_setting("rev_open", 1);
        $this->conf->save_refresh_setting("pcrev_editdelegate", 2);
        $this->conf->save_refresh_setting("extrev_chairreq", 2);
        Contact::update_rights();
        $u_rguerin = $this->conf->checked_user_by_email("rguerin@ibm.com");
        xassert_eqq($u_rguerin->roles & Contact::ROLE_DBMASK, Contact::ROLE_PC);
        $p26 = $this->conf->checked_paper_by_id(26);
        xassert(!$p26->has_conflict($u_rguerin));
        xassert(!$p26->review_by_user($u_rguerin));
        xassert_eqq($p26->leadContactId, 0);

        // rguerin, a primary reviewer, requests an external review
        xassert_assign($this->u_chair, "paper,action,email\n26,primary,rguerin@ibm.com\n");
        $p26 = $this->conf->checked_paper_by_id(26);
        MailChecker::clear();
        $xqreq = new Qrequest("POST", ["email" => "external5@_.com", "name" => "Subre Viewer", "affiliation" => "Elsewhere University"]);
        $result = RequestReview_API::requestreview($u_rguerin, $xqreq, $p26);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"]);
        xassert_eqq($result->content["action"], "request");
        MailChecker::clear();
        $u_ext5 = $this->conf->checked_user_by_email("external5@_.com");

        // external reviewer drafts a review
        $r26x = save_review(26, $u_ext5, ["ovemer" => 2, "revexp" => 3, "papsum" => "Ext summary", "ready" => false]);
        xassert(!!$r26x);
        xassert_eqq($r26x->reviewType, REVIEW_EXTERNAL);
        xassert_eqq($r26x->requestedBy, $u_rguerin->contactId);
        xassert_eqq($r26x->fidval("t01"), "Ext summary\n");
        xassert_lt($r26x->reviewStatus, ReviewInfo::RS_DELIVERED);
        xassert($r26x->subject_to_approval());
        MailChecker::clear();

        // requester can see and edit the draft
        $p26 = $this->conf->checked_paper_by_id(26);
        $r26x = $p26->review_by_id($r26x->reviewId);
        xassert($u_rguerin->can_view_review($p26, $r26x));
        xassert($u_rguerin->can_view_review_identity($p26, $r26x));
        xassert($u_rguerin->can_edit_review($p26, $r26x));
        xassert_eqq($u_rguerin->view_score_bound($p26, $r26x), VIEWSCORE_REVIEWERONLY - 1);

        // chair discovers rguerin's conflict: unassign and mark conflict
        xassert_assign($this->u_chair, "paper,action,email\n26,clearreview,rguerin@ibm.com\n26,conflict,rguerin@ibm.com\n");
        $p26 = $this->conf->checked_paper_by_id(26);
        $r26x = $p26->review_by_id($r26x->reviewId);
        xassert($p26->has_conflict($u_rguerin));
        xassert(!$p26->review_by_user($u_rguerin));
        xassert_eqq($r26x->requestedBy, $u_rguerin->contactId);

        // conflicted ex-requester can no longer see or edit it
        xassert(!$u_rguerin->can_view_review($p26, $r26x));
        xassert(!$u_rguerin->can_view_review_identity($p26, $r26x));
        xassert(!$u_rguerin->can_view_review_requester($p26, $r26x));
        xassert(!$u_rguerin->can_edit_review($p26, $r26x));
        xassert_eqq($u_rguerin->view_score_bound($p26, $r26x), VIEWSCORE_EMPTYBOUND);
        $pr26 = $u_rguerin->checked_paper_by_id(26);
        xassert_neqq($u_rguerin->perm_view_review($pr26, $pr26->review_by_id($r26x->reviewId)), null);
        $j = call_api("review", $u_rguerin, ["p" => 26, "r" => $r26x->reviewId], $pr26);
        xassert(!$j->ok);
        xassert(!isset($j->review));
        xassert_search($u_rguerin, "re:external5@_.com", "");

        // ...and an attempted save leaves the review untouched
        save_review($p26, $u_rguerin, ["papsum" => "Tampered", "ready" => false], $r26x, ["quiet" => true]);
        $r26x = $p26->fresh_review_by_id($r26x->reviewId);
        xassert_eqq($r26x->fidval("t01"), "Ext summary\n");

        // the external reviewer and the chair are unaffected
        xassert($u_ext5->can_view_review($p26, $r26x));
        xassert($u_ext5->can_edit_review($p26, $r26x));
        xassert($this->u_chair->can_view_review($p26, $r26x));

        // but if the chair overrides the conflict and assigns rguerin anyway,
        // requester privilege returns: rguerin is notified when the
        // subreview is delivered, and can view, edit, and approve it
        xassert_assign($this->u_chair, "paper,action,email,override\n26,primary,rguerin@ibm.com,yes\n", true);
        $p26 = $this->conf->checked_paper_by_id(26);
        $r26x = $p26->review_by_id($r26x->reviewId);
        xassert($p26->has_conflict($u_rguerin));
        xassert_eqq($p26->review_type($u_rguerin), REVIEW_PRIMARY);
        xassert($u_rguerin->can_view_review($p26, $r26x));
        xassert($u_rguerin->can_edit_review($p26, $r26x));
        MailChecker::clear();
        save_review($p26, $u_ext5, ["ready" => true], $r26x);
        $nmail = 0;
        foreach (MailChecker::$preps as $prep) {
            xassert_str_contains($prep->subject, "Review approval requested");
            if ($prep->has_recipient($u_rguerin)) {
                ++$nmail;
            }
        }
        xassert_eqq($nmail, 1);
        MailChecker::clear();
        $pr26 = $u_rguerin->checked_paper_by_id(26);
        $r26x = $pr26->fresh_review_by_id($r26x->reviewId);
        xassert_eqq($r26x->reviewStatus, ReviewInfo::RS_DELIVERED);
        xassert($u_rguerin->can_view_review($pr26, $r26x));
        xassert($u_rguerin->can_edit_review($pr26, $r26x));
        xassert($u_rguerin->can_approve_review($pr26, $r26x));
        $j = call_api("review", $u_rguerin, ["p" => 26, "r" => $r26x->reviewId], $pr26);
        xassert($j->ok);
        xassert_eqq($j->review->PapSum ?? null, "Ext summary\n");
        xassert_search($u_rguerin, "re:pending-my-approval", "26");

        // without the assignment, the conflict wins again
        xassert_assign($this->u_chair, "paper,action,email\n26,clearreview,rguerin@ibm.com\n");
        $pr26 = $u_rguerin->checked_paper_by_id(26);
        $r26x = $pr26->fresh_review_by_id($r26x->reviewId);
        xassert(!$u_rguerin->can_view_review($pr26, $r26x));
        xassert(!$u_rguerin->can_edit_review($pr26, $r26x));
        xassert(!$u_rguerin->can_approve_review($pr26, $r26x));
        xassert_search($u_rguerin, "re:pending-my-approval", "");

        // a conflict-overridden discussion lead may request reviews, so
        // they too keep requester privilege, and can approve the subreview
        xassert($this->conf->setting("extrev_chairreq") >= 0);
        xassert(!$u_rguerin->can_request_review($pr26, null, false));
        xassert_assign($this->u_chair, "paper,action,email,override\n26,lead,rguerin@ibm.com,yes\n", true);
        $pr26 = $u_rguerin->checked_paper_by_id(26);
        $r26x = $pr26->fresh_review_by_id($r26x->reviewId);
        xassert($pr26->has_conflict($u_rguerin));
        xassert(!$pr26->review_type($u_rguerin));
        xassert_eqq($pr26->leadContactId, $u_rguerin->contactId);
        xassert($u_rguerin->can_request_review($pr26, null, false));
        xassert($u_rguerin->can_view_review($pr26, $r26x));
        xassert($u_rguerin->can_edit_review($pr26, $r26x));
        xassert($u_rguerin->can_approve_review($pr26, $r26x));
        $rv = new ReviewValues($u_rguerin);
        $rv->set_req_approval("approved");
        xassert($rv->check_and_save($pr26, $r26x));
        $r26x = $pr26->fresh_review_by_id($r26x->reviewId);
        xassert_eqq($r26x->reviewStatus, ReviewInfo::RS_APPROVED);
        MailChecker::clear();
        xassert_assign($this->u_chair, "paper,action,email\n26,clearlead,rguerin@ibm.com\n");
        $pr26 = $u_rguerin->checked_paper_by_id(26);
        $r26x = $pr26->fresh_review_by_id($r26x->reviewId);
        xassert_eqq($pr26->leadContactId, 0);
        xassert(!$u_rguerin->can_view_review($pr26, $r26x));
        xassert(!$u_rguerin->can_edit_review($pr26, $r26x));

        // clean up
        $r26x->delete($this->u_chair);
        xassert_assign($this->u_chair, "paper,action,email\n26,clearconflict,rguerin@ibm.com\n");
        $p26 = $this->conf->checked_paper_by_id(26);
        xassert(!$p26->fresh_review_by_user($u_ext5));
        xassert(!$p26->review_by_user($u_rguerin));
        xassert(!$p26->has_conflict($u_rguerin));
        xassert_eqq($p26->leadContactId, 0);
        MailChecker::clear();
        $this->conf->save_refresh_setting("rev_open", $old_rev_open);
        $this->conf->save_refresh_setting("pcrev_editdelegate", $old_editdelegate);
        $this->conf->save_refresh_setting("extrev_chairreq", $old_chairreq);
        Contact::update_rights();
    }

    function test_invariants_last() {
        xassert(ConfInvariants::test_all($this->conf));
    }

    /** Undo reviews this class added to submission #18 (e.g. the requested
     * external reviewers from `test_request_reviewer_primary`), so a later test
     * class run in the same process — such as ReviewAPI — sees the three seeded
     * assignments rather than leftover state. */
    function test_mode3_requester_cannot_submit_subreview_as_full() {
        // HC-152: under pcrev_editdelegate=3 (approval_private, "external reviews
        // visible only to their requesters"), "Submit as full review" is
        // admin-only, but a plain PC requester can still publish a
        // pending-approval external subreview via approval=submitted.
        $save_editdelegate = $this->conf->setting("pcrev_editdelegate");
        $save_chairreq = $this->conf->setting("extrev_chairreq");
        $this->conf->save_refresh_setting("rev_open", 1);
        $this->conf->save_refresh_setting("pcrev_editdelegate", 3);
        $this->conf->save_refresh_setting("extrev_chairreq", null);
        Contact::update_rights();
        xassert_eqq($this->conf->ext_subreviews, 3);

        $prow = $this->conf->checked_paper_by_id(17);
        xassert_gt($prow->timeSubmitted, 0);

        // lixia (plain PC) requests an external reviewer; confirm if proposed
        $xqreq = new Qrequest("POST", ["email" => "hc152ext@_.com", "name" => "Ext HC152", "affiliation" => "X"]);
        $result = RequestReview_API::requestreview($this->u_lixia, $xqreq, $prow);
        xassert($result->content["ok"] ?? false);
        if (($result->content["action"] ?? null) === "propose") {
            $result = RequestReview_API::requestreview($this->u_chair, new Qrequest("POST", ["email" => "hc152ext@_.com"]), $prow);
            xassert($result->content["ok"] ?? false);
        }
        $u_ext = $this->conf->checked_user_by_email("hc152ext@_.com");
        $prow->load_reviews(true);
        $rrow = $prow->fresh_review_by_user($u_ext);
        xassert(!!$rrow);

        // deliver the subreview: it is now pending the requester's approval
        $rrow = self::set_review_status($rrow, ReviewInfo::RS_DELIVERED, true);
        xassert($rrow->subject_to_approval());
        xassert(!$this->u_lixia->allow_admin($prow));

        // the requester submits it "as a full review"; in mode 3 that action is
        // reserved to admins, so the review must NOT become completed
        $rrow = save_review($prow, $this->u_lixia, ["approvesubmit" => true], $rrow);
        xassert_lt($rrow->reviewStatus, ReviewInfo::RS_COMPLETED);

        // cleanup
        $rrow->delete($this->u_chair);
        $this->conf->save_refresh_setting("pcrev_editdelegate", $save_editdelegate);
        $this->conf->save_refresh_setting("extrev_chairreq", $save_chairreq);
        Contact::update_rights();
    }

    function test_offline_subreview_upload_by_delegate() {
        // C3: a PC member who delegated an external review may upload an OFFLINE
        // review form for it. The form's Reviewer line names the external
        // reviewer, so the ownership check must run after the review is looked
        // up (is_owned_review), not on the form's email alone.
        $conf = $this->conf;
        $save_editdelegate = $conf->setting("pcrev_editdelegate");
        $save_chairreq = $conf->setting("extrev_chairreq");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("pcrev_editdelegate", 2);
        $conf->save_refresh_setting("extrev_chairreq", null);
        Contact::update_rights();
        xassert_gt($conf->ext_subreviews, 1);

        $prow = $conf->checked_paper_by_id(17);

        // lixia (plain PC) requests an external reviewer; confirm if proposed
        $result = RequestReview_API::requestreview($this->u_lixia,
            new Qrequest("POST", ["email" => "c3ext@_.com", "name" => "Cee Three", "affiliation" => "X"]), $prow);
        xassert($result->content["ok"] ?? false);
        if (($result->content["action"] ?? null) === "propose") {
            $result = RequestReview_API::requestreview($this->u_chair,
                new Qrequest("POST", ["email" => "c3ext@_.com"]), $prow);
            xassert($result->content["ok"] ?? false);
        }
        $u_ext = $conf->checked_user_by_email("c3ext@_.com");
        $prow->load_reviews(true);
        $rrow = $prow->fresh_review_by_user($u_ext);
        xassert(!!$rrow);
        xassert_eqq($rrow->requestedBy, $this->u_lixia->contactId);

        // lixia downloads the offline form for the delegated review and uploads
        // a score on it; the delegate owns the review, so the upload is saved
        $form = $conf->review_form()->text_form($prow, $rrow, $this->u_lixia);
        xassert_str_contains($form, "Reviewer: Cee Three <c3ext@_.com>");
        $form = preg_replace('/^\(Your choice here\)$/m', "3", $form, 1);
        $tf = (new ReviewValues($this->u_lixia))->set_text($form, "c3ext.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));
        xassert(!$tf->has_error());

        $rrow2 = $prow->fresh_review_by_user($u_ext);
        xassert_eqq($rrow2->fidval("s01"), 3);

        // cleanup
        $rrow2->delete($this->u_chair);
        $conf->qe("delete from ReviewRequest where paperId=? and email=?", $prow->paperId, "c3ext@_.com");
        $conf->save_refresh_setting("pcrev_editdelegate", $save_editdelegate);
        $conf->save_refresh_setting("extrev_chairreq", $save_chairreq);
        Contact::update_rights();
    }

    function test_unrequested_external_review_has_no_requester() {
        // External reviews assigned by root have requestedBy 0; signed-out
        // viewers (contactId 0) are not their requesters.
        $conf = $this->conf;
        $save_editdelegate = $conf->setting("pcrev_editdelegate");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->save_refresh_setting("pcrev_editdelegate", 2);
        Contact::update_rights();

        $pid = 17;
        xassert_assign($conf->root_user(), "paper,action,email,name\n{$pid},review,norequester1@_.com,Norequester One\n{$pid},review,norequester2@_.com,Norequester Two\n");
        $u_ext1 = $conf->checked_user_by_email("norequester1@_.com");
        $u_ext2 = $conf->checked_user_by_email("norequester2@_.com");
        $prow = $conf->checked_paper_by_id($pid);
        $rrow1 = $prow->fresh_review_by_user($u_ext1);
        $rrow2 = $prow->fresh_review_by_user($u_ext2);
        xassert_eqq($rrow1->requestedBy, 0);
        xassert_eqq($rrow2->requestedBy, 0);

        $tok = ReviewAccept_Capability::make($rrow1, true);
        $u_anon = Contact::make($conf);
        $u_anon->apply_capability_text($tok->salt);
        $prow = $conf->checked_paper_by_id($pid, $u_anon);
        xassert($u_anon->can_view_paper($prow));
        xassert($u_anon->is_owned_review($prow, $prow->review_by_user($u_ext1)));
        xassert($u_anon->can_edit_review($prow, $prow->review_by_user($u_ext1)));
        $rrow2 = $prow->review_by_user($u_ext2);
        xassert(!$u_anon->is_owned_review($prow, $rrow2));
        xassert(!$u_anon->can_edit_review($prow, $rrow2));
        xassert(!Contact::make($conf)->is_owned_review($prow, $rrow2));

        // cleanup
        xassert_assign($conf->root_user(), "paper,action,email\n{$pid},clearreview,norequester1@_.com\n{$pid},clearreview,norequester2@_.com\n");
        $conf->save_refresh_setting("pcrev_editdelegate", $save_editdelegate);
        Contact::update_rights();
    }

    function test_declinereview_via_token_stays_anonymous() {
        // HC-139: declining an anonymous review slot through its token must not
        // record or display the token holder's real identity
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        Contact::update_rights();

        $pid = 20;
        xassert_assign($this->u_chair, "paper,action,user\n{$pid},review,new-anonymous");
        $token = $conf->fetch_ivalue("select reviewToken from PaperReview where paperId=? and reviewToken!=0", $pid);
        xassert($token > 0);
        $prow = $conf->checked_paper_by_id($pid);
        $rrow = null;
        foreach ($prow->all_reviews() as $rr) {
            if ($rr->reviewToken === $token) {
                $rrow = $rr;
                break;
            }
        }
        xassert(!!$rrow);
        $rid = $rrow->reviewId;
        $placeholder_cid = $rrow->contactId;

        // a signed-in user acquires the token and declines the slot
        $holder = $this->u_mgbaker;
        xassert_neqq($holder->contactId, $placeholder_cid);
        $holder->change_review_token($token, true);
        $mark = $conf->fetch_ivalue("select coalesce(max(logId),0) from ActionLog");
        $xqreq = new Qrequest("POST", ["r" => $rid, "reason" => "too busy"]);
        $result = RequestReview_API::declinereview($holder, $xqreq, $prow);
        xassert($result instanceof JsonResult);
        xassert($result->content["ok"] ?? false);

        // refusedBy is the anonymous placeholder, not the token holder
        $refusedBy = $conf->fetch_ivalue("select refusedBy from PaperReviewRefused where paperId=? and refusedReviewId=?", $pid, $rid);
        xassert_eqq($refusedBy, $placeholder_cid);

        // no ActionLog row naming the token holder was written
        $n = $conf->fetch_ivalue("select count(*) from ActionLog where logId>? and contactId=?", $mark, $holder->contactId);
        xassert_eqq($n, 0);

        // cleanup
        $holder->change_review_token($token, false);
        $conf->qe("delete from PaperReviewRefused where paperId=? and refusedReviewId=?", $pid, $rid);
    }

    function finalize() {
        // `au_seerev` is left enabled by the author-review-visibility test
        $this->conf->save_refresh_setting("au_seerev", null);
        $prow = $this->conf->paper_by_id(18);
        if (!$prow) {
            return;
        }
        $prow->ensure_full_reviews();
        $seeded = ["christophe.diot@sophia.inria.fr", "estrin@usc.edu", "pdruschel@cs.rice.edu"];
        $extra = [];
        foreach ($prow->all_reviews() as $rrow) {
            $reviewer = $this->conf->user_by_id($rrow->contactId, USER_SLICE);
            if (!$reviewer || !in_array(strtolower($reviewer->email), $seeded, true)) {
                $extra[] = $rrow;
            }
        }
        foreach ($extra as $rrow) {
            $rrow->delete($this->u_chair);
        }
    }

    function test_review_forms_for_token_and_capability_holders() {
        // review-token and reviewer-link holders download the forms for the
        // reviews they hold, as the review page lets them edit them
        $conf = $this->conf;
        $rrow = $conf->fetch_first_object("select paperId, reviewId, contactId from PaperReview where reviewType>0 and reviewSubmitted>0 and contactId!=? order by reviewId limit 1", $this->u_mgbaker->contactId);
        xassert(!!$rrow);
        $pid = (int) $rrow->paperId;
        $reviewer = $conf->user_by_id((int) $rrow->contactId);
        $conf->qe("update PaperReview set reviewToken=? where reviewId=?", 987654323, $rrow->reviewId);
        $revform = function (Contact $u) use ($pid) {
            $qreq = TestQreq::get(["p" => (string) $pid])->set_user($u);
            $ssel = new SearchSelection([$pid]);
            $la = ListAction::lookup("get/revform", $u, $qreq, $ssel);
            $resp = $la instanceof ListAction ? $la->run($u, $qreq, $ssel) : $la;
            return $resp instanceof Downloader ? $resp->content_string() : json_encode($resp->content);
        };

        $cap = Contact::make($conf);
        $cap->set_capability("@ra{$pid}", $reviewer->contactId);
        $pc = $conf->fresh_user_by_email("mgbaker@cs.stanford.edu");
        xassert($pc->contactId !== $reviewer->contactId);
        $pc->change_review_token(987654323, true);
        $email = "revformtoken@_.com";
        $conf->qe("delete from ContactInfo where email=?", $email);
        $us = new UserStatus($conf->root_user());
        $nonpc = $us->save_user((object) ["email" => $email, "name" => "Rita Token"]);
        xassert($nonpc && !$nonpc->isPC);
        $nonpc->change_review_token(987654323, true);
        foreach (["reviewer link" => $cap, "PC review token" => $pc,
                  "non-PC review token" => $nonpc] as $what => $u) {
            xassert($u->is_reviewer(), $what);
            $t = $revform($u);
            xassert_str_contains($t, "==+== Paper #{$pid}\n");
            xassert_str_contains($t, "==+== Reviewer: " . Text::nameo($reviewer, NAME_EB));
        }

        $conf->qe("update PaperReview set reviewToken=0 where reviewId=?", $rrow->reviewId);
        $conf->qe("delete from ContactInfo where email=?", $email);
        $conf->invalidate_caches("users");
    }

    function test_review_accept_link_sees_only_its_own_review() {
        // A review-accept link lends a reviewer's role to a signed-out holder
        // so they can read and write their own review -- but the lent role is
        // a token confined to that one review. However permissive the
        // external-reviewer rules are, the holder never sees another review,
        // who wrote it, or a reviewer comment; and whatever the reviewer could
        // see of other reviews when signed in, the token never grants it.
        $conf = $this->conf;
        $floyd = $this->u_floyd;
        $mjh = $this->u_mjh;

        // scratch paper #19: floyd and mjh each hold a submitted review
        $save_revopen = $conf->setting("rev_open");
        $conf->save_refresh_setting("rev_open", 1);
        $conf->qe("delete from PaperReview where paperId=19");
        $conf->qe("delete from PaperReviewHistory where paperId=19");
        xassert_assign($this->u_chair, "paper,action,user\n19,review,{$floyd->email}\n19,review,{$mjh->email}\n");
        save_review(19, $floyd, ["ovemer" => 4, "revexp" => 2, "ready" => true]);
        save_review(19, $mjh, ["ovemer" => 5, "revexp" => 3, "ready" => true]);
        $prow = $conf->checked_paper_by_id(19, $conf->root_user());
        $mjh_rrow = $prow->fresh_review_by_user($mjh);
        xassert(!!$mjh_rrow);

        // an in-memory PC-visible comment by mjh
        $mjh_crow = new CommentInfo($prow);
        $mjh_crow->commentType = CommentInfo::CTVIS_REVIEWER;
        $mjh_crow->contactId = $mjh->contactId;

        // evaluate review-visibility globally, with no per-round override
        $save_rs = [$conf->setting("round_settings"), $conf->setting_data("round_settings")];
        $conf->save_refresh_setting("round_settings", null);
        $save = [];
        foreach (["viewrev", "viewrevid", "viewrev_ext", "viewrevid_ext"] as $k) {
            $save[$k] = $conf->setting($k);
        }
        // $who is "reviewer" (floyd himself, signed in) or "holder" (signed-out
        // holder of floyd's review-accept link); $whose selects mjh's review
        // (another review) or floyd's own; build the user fresh so no cached
        // rights outlive a settings change
        $view = function ($who, $whose) use ($conf, $floyd, $mjh, $mjh_crow) {
            $prow = $conf->paper_by_id(19, $conf->root_user());
            $rrow = $prow->fresh_review_by_user($whose === "mjh" ? $mjh : $floyd);
            if ($who === "holder") {
                $u = Contact::make($conf);
                $u->set_capability("@ra19", $floyd->contactId);
            } else {
                $u = $conf->fresh_user_by_email($floyd->email);
            }
            return [$u->can_view_review($prow, $rrow),
                    $u->can_view_review_identity($prow, $rrow),
                    $u->can_view_comment_identity($prow, $mjh_crow)];
        };
        $set = function ($vr, $vri, $vre, $vrie) use ($conf) {
            $conf->save_refresh_setting("viewrev", $vr);
            $conf->save_refresh_setting("viewrevid", $vri);
            $conf->save_refresh_setting("viewrev_ext", $vre);
            $conf->save_refresh_setting("viewrevid_ext", $vrie);
        };

        // Whatever the settings, the holder sees its own review (content and
        // own identity) and nothing of mjh's review, identity, or comment.
        $configs = [
            [null, null, null, null],                                   // default
            [null, Conf::VIEWREV_NEVER, null, null],                    // PC identities hidden
            [Conf::VIEWREV_NEVER, null, null, null],                    // PC reviews hidden
            [Conf::VIEWREV_ALWAYS, Conf::VIEWREV_ALWAYS, Conf::VIEWREV_ALWAYS, Conf::VIEWREV_ALWAYS] // everything open
        ];
        foreach ($configs as $c) {
            $set($c[0], $c[1], $c[2], $c[3]);
            xassert_eqq($view("holder", "mjh"), [false, false, false]);
            $own = $view("holder", "floyd");
            xassert_eqq($own[0], true);
            xassert_eqq($own[1], true);
        }

        // The signed-in reviewer, by contrast, still follows the settings:
        // the confinement is a property of the token, not of floyd.
        $set(null, null, null, null);
        xassert_eqq($view("reviewer", "mjh"), [true, true, true]);
        $set(null, Conf::VIEWREV_NEVER, null, null);
        xassert_eqq($view("reviewer", "mjh"), [true, false, false]);
        $set(Conf::VIEWREV_NEVER, null, null, null);
        xassert_eqq($view("reviewer", "mjh"), [false, true, true]);

        // Rights computed under an override stay confined, even when the
        // holder’s base rights were computed first.
        $set(Conf::VIEWREV_ALWAYS, Conf::VIEWREV_ALWAYS, Conf::VIEWREV_ALWAYS, Conf::VIEWREV_ALWAYS);
        $u = Contact::make($conf);
        $u->set_capability("@ra19", $floyd->contactId);
        $prow = $conf->checked_paper_by_id(19, $u);
        $floyd_rrow = $prow->fresh_review_by_user($floyd);
        $mjh_rrow = $prow->fresh_review_by_user($mjh);
        xassert(!$u->can_view_review($prow, $mjh_rrow));
        $overrides = $u->add_overrides(Contact::OVERRIDE_SCOPE);
        xassert($u->can_view_review($prow, $floyd_rrow));
        xassert(!$u->can_view_review($prow, $mjh_rrow));
        xassert(!$u->can_view_review_identity($prow, $mjh_rrow));
        $u->set_overrides($overrides);

        $set($save["viewrev"], $save["viewrevid"], $save["viewrev_ext"], $save["viewrevid_ext"]);
        $conf->save_refresh_setting("round_settings", $save_rs[0], $save_rs[1]);
        $conf->save_refresh_setting("rev_open", $save_revopen);
        $conf->qe("delete from PaperReview where paperId=19");
        $conf->qe("delete from PaperReviewHistory where paperId=19");
    }
}
