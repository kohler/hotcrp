<?php
// t_settings.php -- HotCRP tests
// Copyright (c) 2006-2024 Eddie Kohler; see LICENSE.

class Settings_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_mgbaker;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_mgbaker = $conf->checked_user_by_email("mgbaker@cs.stanford.edu");
    }

    function test_unambiguous_renumbering() {
        $sv = new SettingValues($this->conf->root_user());
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi"], ["Hello", "Hi", "Hello"]), []);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi"], ["Hello", "Fart", "Hi"]), [1 => 2]);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi"], ["Hi", "Hello"]), [0 => 1, 1 => 0]);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi", "Fart"], ["Hi", "Hello"]), [0 => 1, 1 => 0, 2 => -1]);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi", "Fart"], ["Hi", "Barf"]), [2 => -1]);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi", "Fart"], ["Fart", "Barf"]), [2 => -1]);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi", "Fart"], ["Fart", "Money", "Barf"]), []);
        xassert_eqq($sv->unambiguous_renumbering(["Hello", "Hi", "Fart"], ["Fart", "Hello", "Hi"]), [0 => 1, 1 => 2, 2 => 0]);
    }

    function test_setting_info() {
        $si = $this->conf->si("fmtstore_s_0");
        xassert_eqq($si->storage_type, Si::SI_DATA | Si::SI_SLICE);
        xassert_eqq($si->storage_name(), "sub_banal");
        $si = $this->conf->si("fmtstore_s_4");
        xassert_eqq($si->storage_type, Si::SI_DATA | Si::SI_SLICE);
        xassert_eqq($si->storage_name(), "sub_banal_4");

        $si = $this->conf->si("rf/1/order");
        xassert_eqq($si->first_page(), "reviewform");

        $si = $this->conf->si("track/1/perm/view/tag");
        xassert_eqq($si->first_page(), "tags");
    }

    function test_message_defaults() {
        xassert(!$this->conf->setting("has_topics"));
        ConfInvariants::test_all($this->conf);

        $sv = SettingValues::make_request($this->u_chair, []);
        $s = $this->conf->si("preference_instructions")->default_value($sv);
        xassert_str_contains($s, "review preference");
        xassert_not_str_contains($s, "topic");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "new_topics" => "Whatever\n"
        ]);
        xassert($sv->execute());

        $s = $this->conf->si("preference_instructions")->default_value($sv);
        xassert_str_contains($s, "review preference");
        xassert_str_contains($s, "topic");

        ConfInvariants::test_all($this->conf);
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '{"1":"Whatever"}');

        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "topic/1/name" => "Whatever",
            "topic/1/delete" => 1
        ]);
        xassert($sv->execute());

        xassert_eqq($this->conf->setting("has_topics"), null);
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '[]');
    }

    function delete_topics() {
        $this->conf->qe("delete from TopicInterest");
        $this->conf->qe("truncate table TopicArea");
        $this->conf->qe("alter table TopicArea auto_increment=0");
        $this->conf->qe("delete from PaperTopic");
        $this->conf->save_refresh_setting("has_topics", null);
    }

    function test_topics() {
        $this->delete_topics();
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '[]');
        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "new_topics" => "Fart\n   Barf"
        ]);
        xassert($sv->execute());
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '{"2":"Barf","1":"Fart"}');

        // duplicate topic not accepted
        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "new_topics" => "Fart"
        ]);
        xassert(!$sv->execute());
        xassert_eqq($sv->reqstr("topic/3/name"), "Fart");
        xassert($sv->has_error_at("topic/3/name"));
        xassert_str_contains($sv->full_feedback_text(), "is not unique");
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '{"2":"Barf","1":"Fart"}');

        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "new_topics" => "Fart2"
        ]);
        xassert($sv->execute());
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '{"2":"Barf","1":"Fart","3":"Fart2"}');

        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "topic/1/id" => "2",
            "topic/1/name" => "Fért",
            "topic/2/id" => "",
            "topic/2/name" => "Festival Fartal",
            "topic/3/id" => "new",
            "topic/3/name" => "Fet",
            "new_topics" => "Fart3"
        ]);
        xassert($sv->execute());
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Fart","3":"Fart2","6":"Fart3","2":"Fért","4":"Festival Fartal","5":"Fet"}');

        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "topic/1/id" => "",
            "topic/1/name" => "Fért",
            "topic/2/id" => "",
            "topic/2/name" => "Festival Fartal",
            "topic/3/id" => "",
            "topic/3/name" => "Foop"
        ]);
        xassert($sv->execute());
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Fart","3":"Fart2","6":"Fart3","2":"Fért","4":"Festival Fartal","5":"Fet","7":"Foop"}');

        $sv = SettingValues::make_request($this->u_chair, [
            "has_topic" => 1,
            "topic/1/id" => "1",
            "topic/1/delete" => "1",
            "topic/2/id" => "2",
            "topic/2/delete" => "1",
            "topic/3/id" => "3",
            "topic/3/delete" => "1",
            "topic/4/id" => "4",
            "topic/4/delete" => "1",
            "topic/5/id" => "5",
            "topic/5/delete" => "1",
            "topic/6/id" => "6",
            "topic/6/delete" => "1",
            "topic/7/id" => "7",
            "topic/7/delete" => "1"
        ]);
        xassert($sv->execute());

        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '[]');
        xassert_eqq($this->conf->setting("has_topics"), null);
        ConfInvariants::test_all($this->conf);
    }

    function test_topics_json() {
        $this->delete_topics();
        xassert_eqq(json_encode($this->conf->topic_set()->as_array()), '[]');

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "topic": ["Barf", "Fart", "Money"]
        }');
        xassert($sv->execute());
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Barf","2":"Fart","3":"Money"}');

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "topic": []
        }');
        xassert($sv->execute());
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Barf","2":"Fart","3":"Money"}');

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "reset": true,
            "topic_reset": false,
            "topic": [{"id": 1, "name": "Berf"}]
        }');
        xassert($sv->execute());
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Berf","2":"Fart","3":"Money"}');

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "topic": [{"id": 1, "name": "Berf"}], "reset": true
        }');
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["topics"]);
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Berf"}');

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "topic": [{"id": "new", "name": "Berf"}]
        }');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "is not unique");

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "topic": [{"name": "Bingle"}, {"name": "Bongle"}]
        }');
        xassert($sv->execute());
        xassert_eqq(json_encode_db($this->conf->topic_set()->as_array()), '{"1":"Berf","4":"Bingle","5":"Bongle"}');

        $this->delete_topics();
    }

    /** @return string */
    private function json_decision_map() {
        $x = [];
        foreach ($this->conf->decision_set() as $dec) {
            $x[$dec->id] = $dec->name;
        }
        return json_encode((object) $x);
    }

    function test_decision_types() {
        xassert(ConfInvariants::test_summary_settings($this->conf));

        $this->conf->save_refresh_setting("outcome_map", null);
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-1":"Rejected"}');
        xassert_eqq($this->conf->setting("decisions"), null);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/name" => "Accepted!",
            "decision/1/id" => "1",
            "decision/2/name" => "Newly accepted",
            "decision/2/id" => "new",
            "decision/2/category" => "accept"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted!","2":"Newly accepted","-1":"Rejected"}');
        xassert_eqq($this->conf->setting("decisions"), null);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "1",
            "decision/1/delete" => "1"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","2":"Newly accepted","-1":"Rejected"}');
        xassert(ConfInvariants::test_summary_settings($this->conf));

        // accept-category with “reject” in the name is rejected by default
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "2",
            "decision/1/name" => "Rejected"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "Accept-category decision");

        // duplicate decision names are rejected
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "2",
            "decision/1/name" => "Rejected",
            "decision/1/name_force" => "1"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "is not unique");
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","2":"Newly accepted","-1":"Rejected"}');

        // can override name conflict
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "2",
            "decision/1/name" => "Really Rejected",
            "decision/1/name_force" => "1",
            "decision/2/id" => "new",
            "decision/2/name" => "Whatever",
            "decision/2/category" => "reject"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","2":"Really Rejected","-1":"Rejected","-2":"Whatever"}');

        // not change name => no need to override conflict
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "2",
            "decision/1/name" => "Really Rejected",
            "decision/2/id" => "-2",
            "decision/2/name" => "Well I dunno"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","2":"Really Rejected","-1":"Rejected","-2":"Well I dunno"}');

        // missing name => error
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "new"
        ]);
        xassert(!$sv->execute());
        xassert(ConfInvariants::test_summary_settings($this->conf));

        // restore default decisions => no database setting
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "new",
            "decision/1/name" => "Accepted",
            "decision/2/id" => "2",
            "decision/2/delete" => "1",
            "decision/3/id" => "-2",
            "decision/3/delete" => "1"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-1":"Rejected"}');
        xassert_eqq($this->conf->setting("outcome_map"), null);
        xassert(ConfInvariants::test_summary_settings($this->conf));
    }

    function test_decision_settings_accept_notified() {
        // start from default decisions
        $this->conf->save_refresh_setting("outcome_map", null);
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-1":"Rejected"}');

        // accept paper 1 and mark its authors as notified
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,yes\n");
        $this->conf->qe("update Paper set timeAcceptNotified=? where paperId=1", Conf::$now);
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_gt($p1->outcome, 0);
        xassert_gt($p1->timeAcceptNotified, 0);

        // recategorizing the accept decision to reject remaps its id (the $changes
        // path) and must reset timeAcceptNotified for papers that held it. A second
        // decision row is present so a stale loop variable would map to the wrong id.
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "1",
            "decision/1/name" => "Now Rejected",
            "decision/1/category" => "reject",
            "decision/2/id" => "-1",
            "decision/2/name" => "Rejected"
        ]);
        xassert($sv->execute());
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_lt($p1->outcome, 0);
        xassert_eqq($this->conf->decision_name($p1->outcome), "Now Rejected");
        xassert_eqq($p1->timeAcceptNotified, 0);

        // restore default decisions
        xassert_assign($this->u_chair, "paper,action,decision\n1,cleardecision,no\n");
        $this->conf->save_refresh_setting("outcome_map", null);

        // now exercise the delete path: a new accept decision, accept + notify, delete it
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "new",
            "decision/1/name" => "Provisionally accepted",
            "decision/1/category" => "accept"
        ]);
        xassert($sv->execute());
        xassert_assign($this->u_chair, "paper,action,decision\n1,decision,Provisionally accepted\n");
        $this->conf->qe("update Paper set timeAcceptNotified=? where paperId=1", Conf::$now);
        $p1 = $this->conf->checked_paper_by_id(1);
        $decid = $p1->outcome;
        xassert_gt($decid, 0);
        xassert_gt($p1->timeAcceptNotified, 0);

        // delete that decision => paper reverts to no decision and notification clears
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => (string) $decid,
            "decision/1/delete" => "1"
        ]);
        xassert($sv->execute());
        $p1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($p1->outcome, 0);
        xassert_eqq($p1->timeAcceptNotified, 0);

        // cleanup
        $this->conf->save_refresh_setting("outcome_map", null);
        xassert(ConfInvariants::test_summary_settings($this->conf));
    }

    function test_decision_setting_as_list() {
        $x = $this->conf->setting_data("outcome_map");
        $this->conf->save_refresh_setting("outcome_map", 1, '["Unspecified","Accepted","Accepted II"]'); // Old settings could save this format
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","2":"Accepted II"}');
        xassert_eqq($this->conf->decision_set()->unparse_database(), '{"1":"Accepted","2":"Accepted II"}');
        $this->conf->save_refresh_setting("outcome_map", 1, $x);
    }

    function test_ambiguous_decisions() {
        // near-duplicate decision names are rejected
        $sv = SettingValues::make_request($this->u_chair, [
            "has_decision" => 1,
            "decision/1/id" => "2",
            "decision/1/name" => "Rejected.",
            "decision/1/name_force" => "1"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "ambiguous");
    }

    /** @param ReviewField $rf
     * @param int|string $fval
     * @return string */
    static function unparse_text_field_content($rf, $fval) {
        $t = [];
        $rf->unparse_text_field($t, $fval, ["flowed" => false]);
        return join("", $t);
    }

    function test_scores() {
        xassert(!$this->conf->find_review_field("B5"));
        xassert(!$this->conf->find_review_field("B9"));
        xassert(!$this->conf->find_review_field("B10"));
        xassert(!$this->conf->find_review_field("B15"));

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "B9",
            "rf/1/id" => "s03",
            "rf/1/values_text" => "1. A\n2. B\n3. C\n4. D\n5. E\n6. F\n7. G\n8. H\n9. I",
            "rf/2/name" => "B15",
            "rf/2/id" => "s04",
            "rf/2/values_text" => "1. A\n2. B\n3. C\n4. D\n5. E\n6. F\n7. G\n8. H\n9. I\n10. J\n11. K\n12. L\n13. M\n14. N\n15. O",
            "rf/3/name" => "B10",
            "rf/3/id" => "s06",
            "rf/3/values_text" => "1. A\n2. B\n3. C\n4. D\n5. E\n6. F\n7. G\n8. H\n9. I\n10. J",
            "rf/4/name" => "B5",
            "rf/4/id" => "s07",
            "rf/4/values_text" => "A. A\nB. B\nC. C\nD. D\nE. E",
            "rf/4/required" => 1
        ]);
        xassert($sv->execute());

        $rf = $this->conf->find_review_field("B5");
        assert($rf instanceof Score_ReviewField);
        xassert($rf->required);
        xassert_array_eqq($rf->ordered_symbols(), ["A", "B", "C", "D", "E"]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E"]);
        xassert_eqq($rf->unparse_value(1), "E");
        xassert_eqq($rf->unparse_value(2), "D");
        xassert_eqq($rf->unparse_value(3), "C");
        xassert_eqq($rf->unparse_value(4), "B");
        xassert_eqq($rf->unparse_value(5), "A");
        xassert_eqq($rf->unparse_json(1), "E");
        xassert_eqq($rf->unparse_json(2), "D");
        xassert_eqq($rf->unparse_json(3), "C");
        xassert_eqq($rf->unparse_json(4), "B");
        xassert_eqq($rf->unparse_json(5), "A");
        xassert_eqq(self::unparse_text_field_content($rf, 5), "\nB5\n--\nA. A\n");
        xassert_eqq(self::unparse_text_field_content($rf, 4), "\nB5\n--\nB. B\n");
        xassert_eqq(self::unparse_text_field_content($rf, 3), "\nB5\n--\nC. C\n");
        xassert_eqq(self::unparse_text_field_content($rf, 2), "\nB5\n--\nD. D\n");
        xassert_eqq(self::unparse_text_field_content($rf, 1), "\nB5\n--\nE. E\n");
        xassert_eqq(self::unparse_text_field_content($rf, 0), "");
        xassert_eqq($rf->value_class(1), "sv sv9");
        xassert_eqq($rf->value_class(2), "sv sv7");
        xassert_eqq($rf->value_class(3), "sv sv5");
        xassert_eqq($rf->value_class(4), "sv sv3");
        xassert_eqq($rf->value_class(5), "sv sv1");
        $rf = $this->conf->find_review_field("B9");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), [1, 2, 3, 4, 5, 6, 7, 8, 9]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E", "F", "G", "H", "I"]);
        xassert_eqq($rf->unparse_value(1), "1");
        xassert_eqq($rf->unparse_value(2), "2");
        xassert_eqq($rf->unparse_value(3), "3");
        xassert_eqq($rf->unparse_value(4), "4");
        xassert_eqq($rf->unparse_value(5), "5");
        xassert_eqq($rf->unparse_value(6), "6");
        xassert_eqq($rf->unparse_value(7), "7");
        xassert_eqq($rf->unparse_value(8), "8");
        xassert_eqq($rf->unparse_value(9), "9");
        xassert_eqq($rf->unparse_json(1), 1);
        xassert_eqq($rf->unparse_json(2), 2);
        xassert_eqq($rf->unparse_json(3), 3);
        xassert_eqq($rf->unparse_json(4), 4);
        xassert_eqq($rf->unparse_json(5), 5);
        xassert_eqq($rf->unparse_json(6), 6);
        xassert_eqq($rf->unparse_json(7), 7);
        xassert_eqq($rf->unparse_json(8), 8);
        xassert_eqq($rf->unparse_json(9), 9);
        xassert_eqq(self::unparse_text_field_content($rf, 1), "\nB9\n--\n1. A\n");
        xassert_eqq(self::unparse_text_field_content($rf, 2), "\nB9\n--\n2. B\n");
        xassert_eqq(self::unparse_text_field_content($rf, 3), "\nB9\n--\n3. C\n");
        xassert_eqq(self::unparse_text_field_content($rf, 4), "\nB9\n--\n4. D\n");
        xassert_eqq(self::unparse_text_field_content($rf, 5), "\nB9\n--\n5. E\n");
        xassert_eqq(self::unparse_text_field_content($rf, 6), "\nB9\n--\n6. F\n");
        xassert_eqq(self::unparse_text_field_content($rf, 7), "\nB9\n--\n7. G\n");
        xassert_eqq(self::unparse_text_field_content($rf, 8), "\nB9\n--\n8. H\n");
        xassert_eqq(self::unparse_text_field_content($rf, 9), "\nB9\n--\n9. I\n");
        xassert_eqq($rf->value_class(1), "sv sv1");
        xassert_eqq($rf->value_class(2), "sv sv2");
        xassert_eqq($rf->value_class(3), "sv sv3");
        xassert_eqq($rf->value_class(4), "sv sv4");
        xassert_eqq($rf->value_class(5), "sv sv5");
        xassert_eqq($rf->value_class(6), "sv sv6");
        xassert_eqq($rf->value_class(7), "sv sv7");
        xassert_eqq($rf->value_class(8), "sv sv8");
        xassert_eqq($rf->value_class(9), "sv sv9");
        $rf = $this->conf->find_review_field("B15");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O"]);
        xassert_eqq($rf->unparse_value(1), "1");
        xassert_eqq($rf->unparse_value(2), "2");
        xassert_eqq($rf->unparse_value(3), "3");
        xassert_eqq($rf->unparse_value(4), "4");
        xassert_eqq($rf->unparse_value(5), "5");
        xassert_eqq($rf->unparse_value(6), "6");
        xassert_eqq($rf->unparse_value(7), "7");
        xassert_eqq($rf->unparse_value(8), "8");
        xassert_eqq($rf->unparse_value(9), "9");
        xassert_eqq($rf->unparse_value(10), "10");
        xassert_eqq($rf->unparse_value(11), "11");
        xassert_eqq($rf->unparse_value(12), "12");
        xassert_eqq($rf->unparse_value(13), "13");
        xassert_eqq($rf->unparse_value(14), "14");
        xassert_eqq($rf->unparse_value(15), "15");
        xassert_eqq($rf->value_class(1), "sv sv1");
        xassert_eqq($rf->value_class(2), "sv sv2");
        xassert_eqq($rf->value_class(3), "sv sv2");
        xassert_eqq($rf->value_class(4), "sv sv3");
        xassert_eqq($rf->value_class(5), "sv sv3");
        xassert_eqq($rf->value_class(6), "sv sv4");
        xassert_eqq($rf->value_class(7), "sv sv4");
        xassert_eqq($rf->value_class(8), "sv sv5");
        xassert_eqq($rf->value_class(9), "sv sv6");
        xassert_eqq($rf->value_class(10), "sv sv6");
        xassert_eqq($rf->value_class(11), "sv sv7");
        xassert_eqq($rf->value_class(12), "sv sv7");
        xassert_eqq($rf->value_class(13), "sv sv8");
        xassert_eqq($rf->value_class(14), "sv sv8");
        xassert_eqq($rf->value_class(15), "sv sv9");
        $rf = $this->conf->find_review_field("B10");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E", "F", "G", "H", "I", "J"]);
        xassert_eqq($rf->unparse_value(1), "1");
        xassert_eqq($rf->unparse_value(2), "2");
        xassert_eqq($rf->unparse_value(3), "3");
        xassert_eqq($rf->unparse_value(4), "4");
        xassert_eqq($rf->unparse_value(5), "5");
        xassert_eqq($rf->unparse_value(6), "6");
        xassert_eqq($rf->unparse_value(7), "7");
        xassert_eqq($rf->unparse_value(8), "8");
        xassert_eqq($rf->unparse_value(9), "9");
        xassert_eqq($rf->unparse_value(10), "10");
        xassert_eqq($rf->value_class(1), "sv sv1");
        xassert_eqq($rf->value_class(2), "sv sv2");
        xassert_eqq($rf->value_class(3), "sv sv3");
        xassert_eqq($rf->value_class(4), "sv sv4");
        xassert_eqq($rf->value_class(5), "sv sv5");
        xassert_eqq($rf->value_class(6), "sv sv5");
        xassert_eqq($rf->value_class(7), "sv sv6");
        xassert_eqq($rf->value_class(8), "sv sv7");
        xassert_eqq($rf->value_class(9), "sv sv8");
        xassert_eqq($rf->value_class(10), "sv sv9");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s03",
            "rf/1/scheme" => "svr",
            "rf/2/id" => "s04",
            "rf/2/scheme" => "svr",
            "rf/3/id" => "s06",
            "rf/3/scheme" => "svr",
            "rf/4/id" => "s07",
            "rf/4/scheme" => "svr"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->decorated_feedback_text(), "");
        $rf = $this->conf->find_review_field("B5");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), ["A", "B", "C", "D", "E"]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E"]);
        xassert_eqq($rf->unparse_computed(0.81), "E");
        xassert_eqq($rf->unparse_computed(1), "E");
        xassert_eqq($rf->unparse_computed(1.2), "E");
        xassert_eqq($rf->unparse_computed(1.4), "E+");
        xassert_eqq($rf->unparse_computed(1.5), "D−");
        xassert_eqq($rf->unparse_computed(1.6), "D−");
        xassert_eqq($rf->unparse_computed(1.8), "D");
        xassert_eqq($rf->unparse_computed(2), "D");
        xassert_eqq($rf->unparse_computed(2.2), "D");
        xassert_eqq($rf->unparse_computed(2.25), "D+");
        xassert_eqq($rf->unparse_computed(5), "A");
        xassert_eqq($rf->value_class(1), "sv sv1");
        xassert_eqq($rf->value_class(2), "sv sv3");
        xassert_eqq($rf->value_class(3), "sv sv5");
        xassert_eqq($rf->value_class(4), "sv sv7");
        xassert_eqq($rf->value_class(5), "sv sv9");
        $rf = $this->conf->find_review_field("B9");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), [1, 2, 3, 4, 5, 6, 7, 8, 9]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E", "F", "G", "H", "I"]);
        xassert_eqq($rf->unparse_value(1), "1");
        xassert_eqq($rf->unparse_value(9), "9");
        xassert_eqq($rf->value_class(1), "sv sv9");
        xassert_eqq($rf->value_class(2), "sv sv8");
        xassert_eqq($rf->value_class(3), "sv sv7");
        xassert_eqq($rf->value_class(4), "sv sv6");
        xassert_eqq($rf->value_class(5), "sv sv5");
        xassert_eqq($rf->value_class(6), "sv sv4");
        xassert_eqq($rf->value_class(7), "sv sv3");
        xassert_eqq($rf->value_class(8), "sv sv2");
        xassert_eqq($rf->value_class(9), "sv sv1");
        $rf = $this->conf->find_review_field("B15");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O"]);
        xassert_eqq($rf->unparse_value(1), "1");
        xassert_eqq($rf->unparse_value(15), "15");
        xassert_eqq($rf->value_class(15), "sv sv1");
        xassert_eqq($rf->value_class(14), "sv sv2");
        xassert_eqq($rf->value_class(13), "sv sv2");
        xassert_eqq($rf->value_class(12), "sv sv3");
        xassert_eqq($rf->value_class(11), "sv sv3");
        xassert_eqq($rf->value_class(10), "sv sv4");
        xassert_eqq($rf->value_class(9), "sv sv4");
        xassert_eqq($rf->value_class(8), "sv sv5");
        xassert_eqq($rf->value_class(7), "sv sv6");
        xassert_eqq($rf->value_class(6), "sv sv6");
        xassert_eqq($rf->value_class(5), "sv sv7");
        xassert_eqq($rf->value_class(4), "sv sv7");
        xassert_eqq($rf->value_class(3), "sv sv8");
        xassert_eqq($rf->value_class(2), "sv sv8");
        xassert_eqq($rf->value_class(1), "sv sv9");
        $rf = $this->conf->find_review_field("B10");
        assert($rf instanceof Score_ReviewField);
        xassert_array_eqq($rf->ordered_symbols(), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
        xassert_array_eqq($rf->ordered_values(), ["A", "B", "C", "D", "E", "F", "G", "H", "I", "J"]);
        xassert_eqq($rf->unparse_value(1), "1");
        xassert_eqq($rf->unparse_value(10), "10");
        xassert_eqq($rf->value_class(10), "sv sv1");
        xassert_eqq($rf->value_class(9), "sv sv2");
        xassert_eqq($rf->value_class(8), "sv sv3");
        xassert_eqq($rf->value_class(7), "sv sv4");
        xassert_eqq($rf->value_class(6), "sv sv5");
        xassert_eqq($rf->value_class(5), "sv sv5");
        xassert_eqq($rf->value_class(4), "sv sv6");
        xassert_eqq($rf->value_class(3), "sv sv7");
        xassert_eqq($rf->value_class(2), "sv sv8");
        xassert_eqq($rf->value_class(1), "sv sv9");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s03",
            "rf/1/delete" => "1",
            "rf/2/id" => "s04",
            "rf/2/delete" => "1",
            "rf/3/id" => "s06",
            "rf/3/delete" => "1",
            "rf/4/id" => "s07",
            "rf/4/delete" => "1"
        ]);
        xassert($sv->execute());
        xassert(!$this->conf->find_review_field("B5"));
    }

    function test_rf_name_required() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s90",
            "rf/1/values_text" => "1. A\n2. B\n"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "Entry required");
    }

    function test_rf_name_json_reserved() {
        // a name shaped like a JSON metadata key is rejected
        foreach (["zomm", "zomm_field", "zomm__", "zomm2", "zomm_field2"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_rf" => 1,
                "rf/1/id" => "new",
                "rf/1/name" => $name,
                "rf/1/type" => "text"
            ]);
            xassert(!$sv->execute());
            xassert($sv->has_error_at("rf/1/name"));
            xassert_str_contains($sv->decorated_feedback_text(), "‘{$name}’ is reserved");
            xassert_str_contains($sv->decorated_feedback_text(), "space or capital letter");
            xassert(!$this->conf->find_review_field($name));
        }

        // a colon does not rescue an otherwise reserved-looking name: field
        // names also key message fields such as `status:final_submitted`
        foreach (["status:draft", "status:final_submitted", "zomm:ctx", "a:b:c"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_rf" => 1,
                "rf/1/id" => "new",
                "rf/1/name" => $name,
                "rf/1/type" => "text"
            ]);
            xassert(!$sv->execute());
            xassert($sv->has_error_at("rf/1/name"));
            xassert_str_contains($sv->decorated_feedback_text(), "‘{$name}’ is reserved");
        }

        // but a capital or leading digit still does
        foreach (["Zomm:ctx", "2zomm:x"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_rf" => 1,
                "rf/1/id" => "new",
                "rf/1/name" => $name,
                "rf/1/type" => "text"
            ]);
            $sv->parse();
            xassert(!$sv->has_error(), "‘{$name}’: " . $sv->decorated_feedback_text());
        }

        // ‘_’ and ‘$’ are reserved by prefix, whatever follows them
        foreach (["_Zomm Field", '$Zomm Field', "_zomm", '$z'] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_rf" => 1,
                "rf/1/id" => "new",
                "rf/1/name" => $name,
                "rf/1/type" => "text"
            ]);
            xassert(!$sv->execute());
            xassert($sv->has_error_at("rf/1/name"));
            xassert_str_contains($sv->decorated_feedback_text(), "cannot begin with ‘{$name[0]}’");
            xassert(!$this->conf->find_review_field($name));
        }

        // a capital letter, space, punctuation, or leading digit is enough
        foreach (["Zomm", "zomm field", "zomm-field", "zómm", "2zomm", "zommField"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_rf" => 1,
                "rf/1/id" => "new",
                "rf/1/name" => $name,
                "rf/1/type" => "text"
            ]);
            $sv->parse();
            xassert(!$sv->has_error(), "‘{$name}’: " . $sv->decorated_feedback_text());
        }

        // an empty name still reports “Entry required”, not this error
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "new",
            "rf/1/name" => "",
            "rf/1/type" => "text"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->decorated_feedback_text(), "Entry required");
        xassert(!str_contains($sv->decorated_feedback_text(), "is reserved"));
    }

    function test_rf_name_json_reserved_grandfathered() {
        // install a field with a reserved-looking name behind the settings UI’s back
        $old_sv = $this->conf->setting("review_form");
        $old_data = $this->conf->setting_data("review_form");
        $j = json_decode($old_data ?? "[]") ?? [];
        $j[] = (object) [
            "id" => "t99", "name" => "zomm_legacy", "type" => "text",
            "order" => 99, "visibility" => "au"
        ];
        $this->conf->save_refresh_setting("review_form", ($old_sv ?? 0) + 1, json_encode_db($j));
        xassert(!!$this->conf->find_review_field("zomm_legacy"));

        // the existing name can be resubmitted unchanged
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "t99",
            "rf/1/name" => "zomm_legacy",
            "rf/1/description" => "Hello"
        ]);
        xassert($sv->execute(), $sv->decorated_feedback_text());
        $f = $this->conf->find_review_field("zomm_legacy");
        xassert($f && $f->name === "zomm_legacy");
        xassert_eqq($f->description, "Hello");

        // a full settings round-trip preserves it, with no error and no diff
        $x = call_api("settings", $this->u_chair, []);
        xassert($x->ok);
        $x = call_api("=settings", $this->u_chair, ["settings" => json_encode_db($x->settings)]);
        xassert($x->ok);
        xassert_eqq($x->message_list, []);
        $f = $this->conf->find_review_field("zomm_legacy");
        xassert($f && $f->name === "zomm_legacy");

        // but it can’t be renamed to another reserved-looking name
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "t99",
            "rf/1/name" => "zomm_legacy2"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->decorated_feedback_text(), "is reserved");

        $this->conf->save_refresh_setting("review_form", $old_sv === null ? null : ($this->conf->setting("review_form") ?? 0) + 1, $old_data);
        xassert(!$this->conf->find_review_field("zomm_legacy"));
    }


    function test_rf_renumber_choices() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/name" => "Mf",
            "rf/1/values_text" => "A. A\nB. B\nC. C",
            "rf/2/id" => "s90",
            "rf/2/name" => "Jf",
            "rf/2/values_text" => "A. A\nB. B\nC. C"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["review_form"]);

        xassert_eqq($sv->conf->fetch_ivalue("select reviewId from PaperReview where paperId=30 limit 1"), null);

        $sv->conf->save_refresh_setting("rev_open", 1);
        save_review(30, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "mf" => "A", "jf" => "A"
        ]);
        $u_jj = $this->conf->checked_user_by_email("jj@cse.ucsc.edu");
        save_review(30, $u_jj, [
            "ovemer" => 2, "revexp" => 1, "mf" => "B", "jf" => "B"
        ]);
        $u_floyd = $this->conf->checked_user_by_email("floyd@ee.lbl.gov");
        save_review(30, $u_floyd, [
            "ovemer" => 2, "revexp" => 1, "mf" => "C", "jf" => "C", "ready" => true
        ]);

        xassert_search($this->u_chair, "mf:C", "30");
        xassert_search($this->u_chair, "mf:<B", "30"); // XXX

        $rrow = checked_fresh_review(30, $this->u_mgbaker);
        xassert_eqq($rrow->fidval("s05"), 3);
        xassert_eqq($rrow->fidval("s90"), 3);
        $rrow = checked_fresh_review(30, $u_jj);
        xassert_eqq($rrow->fidval("s05"), 2);
        xassert_eqq($rrow->fidval("s90"), 2);
        $rrow = checked_fresh_review(30, $u_floyd);
        xassert_eqq($rrow->fidval("s05"), 1);
        xassert_eqq($rrow->fidval("s90"), 1);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/name" => "Mf",
            "rf/1/values_text" => "1. A\n2. B\n3. C",
            "rf/2/id" => "s90",
            "rf/2/name" => "Jf",
            "rf/2/values_text" => "X. B\nY. C\nZ. A"
        ]);
        xassert($sv->execute());

        $rrow = checked_fresh_review(30, $this->u_mgbaker);
        xassert_eqq($rrow->fidval("s05"), 1);
        xassert_eqq($rrow->fidval("s90"), 1);
        $rrow = checked_fresh_review(30, $u_jj);
        xassert_eqq($rrow->fidval("s05"), 2);
        xassert_eqq($rrow->fidval("s90"), 3);
        $rrow = checked_fresh_review(30, $u_floyd);
        xassert_eqq($rrow->fidval("s05"), 3);
        xassert_eqq($rrow->fidval("s90"), 2);

        xassert_eqq(review_score($this->conf, "s05")->ids(), [3, 2, 1]);
        xassert_eqq(review_score($this->conf, "s90")->ids(), [3, 1, 2]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "has_rf/1/values" => 1,
            "rf/1/values/1/id" => 3,        // was `1`, now `2`
            "rf/1/values/1/symbol" => 2,
            "rf/1/values/1/order" => 2,
            "rf/1/values/1/name" => "Yep",
            "rf/1/values/2/id" => 2,        // was `2`, now `1`
            "rf/1/values/2/symbol" => 1,
            "rf/1/values/2/order" => 1,
            "rf/1/values/2/name" => "It's bad",
            "rf/1/values/3/id" => 1,        // was `3`, now `3`
            "rf/1/values/3/symbol" => 3,
            "rf/1/values/3/order" => 3,
            "rf/1/values/3/name" => "Problem"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        xassert_eqq(review_score($this->conf, "s05")->values(), ["It's bad", "Yep", "Problem"]);

        $rrow = checked_fresh_review(30, $this->u_mgbaker);
        xassert_eqq($rrow->fidval("s05"), 2);
        $rrow = checked_fresh_review(30, $u_jj);
        xassert_eqq($rrow->fidval("s05"), 1);
        $rrow = checked_fresh_review(30, $u_floyd);
        xassert_eqq($rrow->fidval("s05"), 3);

        xassert_eqq(review_score($this->conf, "s05")->ids(), [2, 3, 1]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "has_rf/1/values" => 1,
            "rf/1/values/1/id" => 3,        // was `2`, now `3`
            "rf/1/values/1/symbol" => 3,
            "rf/1/values/1/order" => 3,
            "rf/1/values/1/name" => "Yep",
            "rf/1/values/2/id" => 2,        // was `1`, now `2`
            "rf/1/values/2/symbol" => 2,
            "rf/1/values/2/order" => 2,
            "rf/1/values/2/name" => "It's bad",
            "rf/1/values/3/id" => 1,        // was `3`, now `1`
            "rf/1/values/3/symbol" => 1,
            "rf/1/values/3/order" => 1,
            "rf/1/values/3/name" => "Problem"
        ]);
        xassert($sv->execute());

        xassert_eqq(review_score($this->conf, "s05")->values(), ["Problem", "It's bad", "Yep"]);

        $rrow = checked_fresh_review(30, $this->u_mgbaker);
        xassert_eqq($rrow->fidval("s05"), 3);
        $rrow = checked_fresh_review(30, $u_jj);
        xassert_eqq($rrow->fidval("s05"), 2);
        $rrow = checked_fresh_review(30, $u_floyd);
        xassert_eqq($rrow->fidval("s05"), 1);

        xassert_eqq(review_score($this->conf, "s05")->ids(), [1, 2, 3]);
        foreach ($this->conf->setting_json("review_form") as $rj) {
            if ($rj->id === "s05")
                xassert(!isset($rj->ids));
        }

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/2/id" => "s90",
            "rf/1/delete" => "1",
            "rf/2/delete" => "1"
        ]);
        xassert($sv->execute());

        $rrow = checked_fresh_review(30, $this->u_mgbaker);
        xassert_eqq($rrow->fidval("s05"), null);
        xassert_eqq($rrow->fidval("s90"), null);
        $rrow = checked_fresh_review(30, $u_jj);
        xassert_eqq($rrow->fidval("s05"), null);
        xassert_eqq($rrow->fidval("s90"), null);
        $rrow = checked_fresh_review(30, $u_floyd);
        xassert_eqq($rrow->fidval("s05"), null);
        xassert_eqq($rrow->fidval("s90"), null);

        $this->conf->qe("delete from PaperReview where paperId=30");
    }

    function test_rf_conditions() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/name" => "Mf",
            "rf/1/values_text" => "A. A\nB. B\nC. C",
            "rf/1/presence" => "custom",
            "rf/1/condition" => "re:ext",
            "rf/2/id" => "s90",
            "rf/2/name" => "Jf",
            "rf/2/values_text" => "A. A\nB. B\nC. C",
            "rf/2/presence" => "custom",
            "rf/2/condition" => "re:pri"
        ]);
        xassert($sv->execute());

        $s05 = $this->conf->checked_review_field("s05");
        xassert_eqq($s05->exists_condition(), "re:ext");
        $s90 = $this->conf->checked_review_field("s90");
        xassert_eqq($s90->exists_condition(), "re:pri");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/name" => "Mf",
            "rf/1/values_text" => "1. A\n2. B\n3. C",
            "rf/2/id" => "s90",
            "rf/2/name" => "Jf",
            "rf/2/values_text" => "X. B\nY. C\nZ. A"
        ]);
        xassert($sv->execute());

        $s05 = $this->conf->checked_review_field("s05");
        xassert_eqq($s05->exists_condition(), "re:ext");
        $s90 = $this->conf->checked_review_field("s90");
        xassert_eqq($s90->exists_condition(), "re:pri");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/presence" => "round:unnamed"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        $s05 = $this->conf->checked_review_field("s05");
        xassert_neqq($s05->round_mask, 0);
        xassert_eqq($s05->exists_condition(), "round:unnamed");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/condition" => "all"
        ]);
        xassert($sv->execute());

        $s05 = $this->conf->checked_review_field("s05");
        xassert_eqq($s05->round_mask, 0);
        xassert_eqq($s05->exists_condition(), null);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/1/condition" => "none"
        ]);
        xassert($sv->execute());

        $s05 = $this->conf->checked_review_field("s05");
        xassert_eqq($s05->round_mask, 0);
        xassert_eqq($s05->exists_condition(), "none");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s05",
            "rf/2/id" => "s90",
            "rf/1/delete" => "1",
            "rf/2/delete" => "1"
        ]);
        xassert($sv->execute());
    }

    function test_rf_id_new() {
        $rfkeys = array_keys($this->conf->all_review_fields());

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Nude Feeled",
            "rf/1/id" => "new",
            "rf/1/type" => "radio",
            "rf/1/values_text" => "1. A\n2. B\n3. C\n4. D\n5. E\n6. F\n7. G\n8. H\n9. I",
            "rf/2/name" => "Clothings",
            "rf/2/id" => "new",
            "rf/2/type" => "text",
            "rf/2/required" => "1"
        ]);
        xassert($sv->execute());
        xassert_eqq(trim($sv->full_feedback_text()), "");

        $rf1 = $this->conf->find_review_field("NudFee");
        xassert(!!$rf1);
        xassert_not_in_eqq($rf1->short_id, $rfkeys);
        xassert_eqq($rf1->short_id[0], "s");
        xassert_eqq($rf1->required, false);

        $rf2 = $this->conf->find_review_field("Clothings");
        xassert(!!$rf2);
        xassert_not_in_eqq($rf2->short_id, $rfkeys);
        xassert_eqq($rf2->short_id[0], "t");
        xassert_eqq($rf2->required, true);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => $rf2->short_id,
            "rf/1/delete" => 1
        ]);
        xassert($sv->execute());
    }

    function test_rf_checkbox() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/name" => "Goodness",
            "rf/1/id" => "new",
            "rf/1/type" => "checkbox"
        ]);
        xassert($sv->execute());

        $rf = $this->conf->find_review_field("Goodness");
        xassert(!!$rf);
        xassert_eqq($rf->short_id[0], "s");
        xassert_eqq($rf->type, "checkbox");

        $this->conf->save_refresh_setting("rev_open", 1);
        save_review(30, $this->u_mgbaker, [
            "ovemer" => 2, "revexp" => 1, "goodness" => "yes"
        ]);
        $u_jj = $this->conf->checked_user_by_email("jj@cse.ucsc.edu");
        save_review(30, $u_jj, [
            "ovemer" => 2, "revexp" => 1, "goodness" => "no"
        ]);
        $u_floyd = $this->conf->checked_user_by_email("floyd@ee.lbl.gov");
        save_review(30, $u_floyd, [
            "ovemer" => 2, "revexp" => 1, "goodness" => "yes"
        ]);
        $u_leita = $this->conf->ensure_user_by_email("leita@library.berkeleyca.gov");
        $this->u_chair->assign_review(30, $u_leita, REVIEW_EXTERNAL);
        save_review(30, $u_leita, [
            "ovemer" => 2, "revexp" => 1, "goodness" => ""
        ]);

        $p30 = $this->conf->checked_paper_by_id(30);
        $rrow1 = $p30->review_by_user($this->u_mgbaker);
        $rrow2 = $p30->review_by_user($u_jj);
        $rrow3 = $p30->review_by_user($u_floyd);
        $rrow4 = $p30->review_by_user($u_leita);
        xassert_eqq($rrow1->fidval($rf->short_id), 1);
        xassert_eqq($rrow2->fidval($rf->short_id), 0);
        xassert_eqq($rrow3->fidval($rf->short_id), 1);
        xassert_eqq($rrow4->fidval($rf->short_id), null);

        // change field to dropdown
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => $rf->short_id,
            "rf/1/type" => "dropdown"
        ]);
        xassert($sv->execute());

        $rf = $this->conf->review_field($rf->short_id);
        '@phan-var-force DiscreteValues_ReviewField $rf';
        xassert(!!$rf);
        xassert_eqq($rf->type, "dropdown");
        xassert_eqq($rf->values(), ["No", "Yes"]);

        $p30 = $this->conf->checked_paper_by_id(30);
        $rrow1 = $p30->review_by_user($this->u_mgbaker);
        $rrow2 = $p30->review_by_user($u_jj);
        $rrow3 = $p30->review_by_user($u_floyd);
        $rrow4 = $p30->review_by_user($u_leita);
        xassert_eqq($rrow1->fidval($rf->short_id), 2);
        xassert_eqq($rrow2->fidval($rf->short_id), 1);
        xassert_eqq($rrow3->fidval($rf->short_id), 2);
        xassert_eqq($rrow4->fidval($rf->short_id), null);

        // change field back to checkbox
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => $rf->short_id,
            "rf/1/type" => "checkbox"
        ]);
        xassert($sv->execute());

        $rf = $this->conf->review_field($rf->short_id);
        xassert(!!$rf);
        xassert_eqq($rf->type, "checkbox");

        $p30 = $this->conf->checked_paper_by_id(30);
        $rrow1 = $p30->review_by_user($this->u_mgbaker);
        $rrow2 = $p30->review_by_user($u_jj);
        $rrow3 = $p30->review_by_user($u_floyd);
        $rrow4 = $p30->review_by_user($u_leita);
        xassert_eqq($rrow1->fidval($rf->short_id), 1);
        xassert_eqq($rrow2->fidval($rf->short_id), 0);
        xassert_eqq($rrow3->fidval($rf->short_id), 1);
        xassert_eqq($rrow4->fidval($rf->short_id), null);
    }

    function test_review_rounds() {
        $tn = Conf::$now + 10;

        // reset existing review rounds
        $sv = SettingValues::make_request($this->u_chair, [
            "has_review" => 1,
            "reset" => 1
        ]);
        xassert($sv->execute());
        xassert(!$sv->conf->has_rounds());

        // add a review round
        $sv = SettingValues::make_request($this->u_chair, [
            "has_review" => 1,
            "review/1/id" => "new",
            "review/1/name" => "Butt",
            "review/1/soft" => "@{$tn}",
            "review/1/done" => "@" . ($tn + 10),
            "review/2/id" => "new",
            "review/2/name" => "Fart",
            "review/2/soft" => "@" . ($tn + 1),
            "review/2/done" => "@" . ($tn + 10),
            "review_default_round" => "Fart"
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->conf->round_list(), ["", "Butt", "Fart"]);

        // check review_default_round
        $sv = SettingValues::make_request($this->u_chair, [
            "has_review" => 1,
            "review_default_round" => "biglemd"
        ]);
        xassert(!$sv->execute());

        // check deadline relationships
        $sv = SettingValues::make_request($this->u_chair, [
            "has_review" => 1,
            "review/1/name" => "Butt",
            "review/1/soft" => "@{$tn}",
            "review/1/done" => "@" . ($tn - 10)
        ]);
        xassert(!$sv->execute());
        xassert_str_contains(strtolower($sv->full_feedback_text()), "must come before");

        xassert_eqq($sv->conf->round_number("Butt"), 1);
        $sv->conf->save_refresh_setting("pcrev_hard_1", $tn - 10);
        $sv = SettingValues::make_request($this->u_chair, [
            "has_review" => 1,
            "review/1/name" => "Butt",
            "review/1/soft" => "@{$tn}",
            "review/1/done" => "@" . ($tn - 10)
        ]);
        xassert($sv->execute());

        $sv = SettingValues::make_request($this->u_chair, [
            "has_review" => 1,
            "review/1/name" => "Butt",
            "review/1/soft" => "@{$tn}",
            "review/1/done" => "none"
        ]);
        xassert($sv->execute());
    }

    function test_response_allow_attachments() {
        $conf = $this->conf;
        $old_responses = $conf->setting_data("responses");
        try {
            $conf->save_refresh_setting("responses", 1, '[{}, {"name":"Second"}]');
            $sv = new SettingValues($this->u_chair);
            xassert_eqq($conf->response_round_by_id(1)->allow_attachments, true);
            xassert_eqq($sv->all_jsonv()->response[0]->allow_attachments, true);
            xassert_eqq($sv->vstr('response/$/allow_attachments'), "1");

            $sv = SettingValues::make_request($this->u_chair, [
                "has_response" => 1, "response/1/id" => "1",
                "has_response/1/allow_attachments" => 1
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            xassert_eqq($sv->saved_keys(), ["responses"]);
            xassert_eqq($conf->response_round_by_id(1)->allow_attachments, false);
            xassert_eqq($conf->response_round_by_id(2)->allow_attachments, true);

            $sv = new SettingValues($this->u_chair);
            $rounds = $sv->all_jsonv()->response;
            xassert_eqq($rounds[0]->allow_attachments, false);
            xassert_eqq($rounds[1]->allow_attachments, true);
            $rounds[0]->allow_attachments = true;
            $rounds[1]->allow_attachments = false;
            $sv->add_json_string(json_encode(["response" => $rounds]));
            xassert($sv->execute());
            xassert_eqq($conf->response_round_by_id(1)->allow_attachments, true);
            xassert_eqq($conf->response_round_by_id(2)->allow_attachments, false);
        } finally {
            $conf->save_refresh_setting("responses", $old_responses === null ? null : 1, $old_responses);
        }
    }

    function test_responses() {
        if ($this->conf->setting_data("responses")) {
            $this->conf->save_refresh_setting("responses", null);
            $this->conf->qe("delete from PaperComment where (commentType&?)!=0", CommentInfo::CT_RESPONSE);
        }

        $rrds = $this->conf->response_round_list();
        xassert_eqq(count($rrds), 1);
        xassert_eqq($rrds[0]->id, 1);
        xassert_eqq($rrds[0]->name, "1");
        xassert($rrds[0]->unnamed);
        $t0 = Conf::$now - 1;

        // rename unnamed response round
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => 1,
            "response/1/id" => "1",
            "response/1/name" => "Butt",
            "response/1/open" => "@{$t0}",
            "response/1/done" => "@" . ($t0 + 10000),
            "response/1/wordlimit" => "0"
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->saved_keys(), ["responses"]);

        $rrds = $this->conf->response_round_list();
        xassert_eqq(count($rrds), 1);
        xassert_eqq($rrds[0]->id, 1);
        xassert_eqq($rrds[0]->name, "Butt");
        xassert_eqq($rrds[0]->open, $t0);
        xassert_eqq($rrds[0]->done, $t0 + 10000);
        xassert(!$rrds[0]->unnamed);

        // add a response
        xassert_search($this->u_chair, "has:response", "");
        xassert_search($this->u_chair, "has:Buttresponse", "");

        $result = $this->conf->qe("insert into PaperComment (paperId,contactId,timeModified,timeDisplayed,comment,commentType,replyTo,commentRound) values (1,?,?,?,'Hi',?,0,?)", $this->u_chair->contactId, Conf::$now, Conf::$now, CommentInfo::CTVIS_AUTHOR | CommentInfo::CT_RESPONSE, 1);
        $new_commentId = $result->insert_id;

        xassert_search($this->u_chair, "has:response", "1");
        xassert_search($this->u_chair, "has:Buttresponse", "1");

        // changes ignored if response_active checkbox off
        $sv = SettingValues::make_request($this->u_chair, [
            "response_requires_active" => 1,
            "has_response_active" => 1,
            "has_response" => 1,
            "response/1/id" => "1",
            "response/1/name" => "ButtJRIOQOIFNINF",
            "response/1/open" => "@{$t0}",
            "response/1/done" => "@" . ($t0 + 10001)
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->saved_keys(), []);
        $rrd = $this->conf->response_round_by_id(1);
        xassert_eqq($rrd->name, "Butt");
        xassert_eqq($rrd->open, $t0);
        xassert_eqq($rrd->done, $t0 + 10000);

        // add an unnamed response round
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => 1,
            "response/1/id" => "new",
            "response/1/name" => "",
            "response/1/open" => "@{$t0}",
            "response/1/done" => "@" . ($t0 + 10002),
            "response/1/wordlimit" => "0"
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->saved_keys(), ["responses"]);

        $rrds = $this->conf->response_round_list();
        xassert_eqq(count($rrds), 2);
        xassert_eqq($rrds[0]->id, 1);
        xassert_eqq($rrds[0]->name, "1");
        xassert_eqq($rrds[0]->open, $t0);
        xassert_eqq($rrds[0]->done, $t0 + 10002);
        xassert($rrds[0]->unnamed);
        xassert_eqq($rrds[1]->id, 2);
        xassert_eqq($rrds[1]->name, "Butt");
        xassert_eqq($rrds[1]->done, $t0 + 10000);
        xassert(!$rrds[1]->unnamed);

        xassert_search($this->u_chair, "has:response", "1");
        xassert_search($this->u_chair, "has:unnamedresponse", "");
        xassert_search($this->u_chair, "has:Buttresponse", "1");

        // switch response round names
        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => 1,
            "response/1/id" => "1",
            "response/1/name" => "Butt",
            "response/2/id" => "2",
            "response/2/name" => "unnamed"
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->saved_keys(), ["responses"]);

        $rrds = $this->conf->response_round_list();
        xassert_eqq(count($rrds), 2);
        xassert_eqq($rrds[0]->id, 1);
        xassert_eqq($rrds[0]->name, "1");
        xassert_eqq($rrds[0]->done, $t0 + 10000);
        xassert($rrds[0]->unnamed);
        xassert_eqq($rrds[1]->id, 2);
        xassert_eqq($rrds[1]->name, "Butt");
        xassert_eqq($rrds[1]->done, $t0 + 10002);
        xassert(!$rrds[1]->unnamed);

        xassert_search($this->u_chair, "has:response", "1");
        xassert_search($this->u_chair, "has:unnamedresponse", "1");
        xassert_search($this->u_chair, "has:Buttresponse", "");

        // response instructions & defaults
        $definstrux = $this->conf->fmt()->default_translation("resp_instrux");
        xassert_eqq($rrds[0]->instructions, null);
        xassert_eqq($rrds[0]->instructions($this->conf), $definstrux);
        xassert_eqq($rrds[1]->instructions, null);
        xassert_eqq($rrds[1]->instructions($this->conf), $definstrux);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => 1,
            "response/1/id" => "1",
            "response/1/instructions" => "PANTS",
            "response/2/id" => "2",
            "response/2/instructions" => $definstrux
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->saved_keys(), ["responses"]);

        $rrds = $this->conf->response_round_list();
        xassert_eqq($rrds[0]->instructions, "PANTS");
        xassert_eqq($rrds[0]->instructions($this->conf), "PANTS");
        xassert_eqq($rrds[1]->instructions, null);
        xassert_eqq($rrds[1]->instructions($this->conf), $definstrux);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_response" => 1,
            "response/1/id" => "1",
            "response/1/instructions" => $definstrux
        ]);
        xassert($sv->execute());
        xassert_array_eqq($sv->saved_keys(), ["responses"]);

        $rrds = $this->conf->response_round_list();
        xassert_eqq($rrds[0]->instructions, null);
        xassert_eqq($rrds[0]->instructions($this->conf), $definstrux);
        xassert_eqq($rrds[1]->instructions, null);
        xassert_eqq($rrds[1]->instructions($this->conf), $definstrux);

        $this->conf->save_refresh_setting("responses", null);
        $this->conf->qe("delete from PaperComment where paperId=1 and commentId=?", $new_commentId);
    }

    function test_conflictdef() {
        $fr = new FieldRender(FieldRender::CFHTML);
        $this->conf->option_by_id(PaperOption::PCCONFID)->render_description($fr);
        xassert_eqq($fr->value, "Select the PC members who have conflicts of interest with this submission. This includes past advisors and students, people with the same affiliation, and any recent (~2 years) coauthors and collaborators.");
        $this->conf->save_setting("msg.conflictdef", 1, "FART");
        $this->conf->load_settings();
        $this->conf->option_by_id(PaperOption::PCCONFID)->render_description($fr);
        xassert_eqq($fr->value, "Select the PC members who have conflicts of interest with this submission. FART");
        $this->conf->save_setting("msg.conflictdef", null);
        $this->conf->load_settings();
    }

    function test_subform_options() {
        TestRunner::reset_options();

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/values_text" => "Honors\nMBB\nJoint primary\nJoint affiliated\nBasic",
            "sf/1/type" => "radio"
        ]);
        xassert($sv->execute());

        $opt = $sv->conf->option_by_id(2);
        assert($opt instanceof Selector_PaperOption);
        xassert_eqq($opt->name, "Program");
        xassert_array_eqq($opt->values(), ["Honors", "MBB", "Joint primary", "Joint affiliated", "Basic"]);
        xassert_array_eqq($opt->ids(), [1, 2, 3, 4, 5]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "2",
            "sf/1/order" => 100,
            "sf/1/values_text" => "Honors\nMBB\n Joint primary \n\n\n",
            "sf/1/type" => "radio"
        ]);
        xassert($sv->execute());
        $opt = $sv->conf->option_by_id(2);
        assert($opt instanceof Selector_PaperOption);
        xassert_eqq($opt->name, "Program");
        xassert_array_eqq($opt->values(), ["Honors", "MBB", "Joint primary"]);
        xassert_array_eqq($opt->ids(), [1, 2, 3]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "new",
            "sf/1/order" => 102,
            "sf/1/values_text" => "A\nB",
            "sf/1/type" => "radio"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "is not unique");

        // names that would share an element ID are too similar
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program!",
            "sf/1/id" => "new",
            "sf/1/order" => 102,
            "sf/1/type" => "text"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "are too similar");
        xassert($sv->has_error_at("sf/1/name"));
        xassert(!$sv->conf->find_all_fields("Program!"));

        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "sf": [{"id": "new", "name": "Final response", "type": "text", "order": 103},
                   {"id": "new", "name": "Final-Response", "type": "text", "order": 104}]
        }');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "‘Final response’ and ‘Final-Response’ are too similar");

        // test option values and renumbering
        $sv->conf->qe("delete from PaperOption where optionId=2");
        $sv->conf->qe("insert into PaperOption (paperId, optionId, value, data) values (1, 2, 1, null)");
        xassert_eqq($sv->conf->find_all_fields("Program"), [$sv->conf->option_by_id(2)]);
        xassert_eqq(search_text_col($this->u_chair, "1", "Program"), "1 Honors\n");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "2",
            "sf/1/values_text" => "MBB\n Joint primary? \n  Honors\n\n"
        ]);
        xassert($sv->execute());
        $opt = $sv->conf->option_by_id(2);
        assert($opt instanceof Selector_PaperOption);
        xassert_array_eqq($opt->values(), ["MBB", "Joint primary?", "Honors"]);
        xassert_array_eqq($opt->ids(), [2, 3, 1]);

        xassert_eqq(search_text_col($this->u_chair, "1", "Program"), "1 Honors\n");
        xassert_eqq($sv->conf->fetch_ivalue("select value from PaperOption where paperId=1 and optionId=2"), 3);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "2",
            "has_sf/1/values" => 1,
            "sf/1/values/1/id" => "2",
            "sf/1/values/1/name" => "Fart primary",
            "sf/1/values/1/order" => "3",
            "sf/1/values/2/id" => "3",
            "sf/1/values/2/name" => "MBB",
            "sf/1/values/2/order" => "2",
            "sf/1/values/3/id" => "1",
            "sf/1/values/3/name" => "Honors",
            "sf/1/values/3/order" => "1"
        ]);
        xassert($sv->execute());
        $opt = $sv->conf->option_by_id(2);
        assert($opt instanceof Selector_PaperOption);
        xassert_array_eqq($opt->values(), ["Honors", "MBB", "Fart primary"]);
        xassert_array_eqq($opt->ids(), [1, 3, 2]);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "2",
            "sf/1/values_text" => "\n\n",
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "Entry required");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "2",
            "sf/1/delete" => "1"
        ]);
        xassert($sv->execute());
        $opt = $sv->conf->option_by_id(2);
        xassert_eqq($opt, null);

        xassert_eqq($sv->conf->fetch_ivalue("select value from PaperOption where optionId=2 limit 1"), null);
    }

    function test_subform_condition() {
        TestRunner::reset_options();

        // recursive condition not allowed
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/values_text" => "Honors\nMBB\nJoint primary\nJoint affiliated\nBasic",
            "sf/1/type" => "radio",
            "sf/1/presence" => "custom",
            "sf/1/condition" => "Program:Honors"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains(strtolower($sv->full_feedback_text()), "field condition");

        // newly-added field conditions can refer to other newly-added fields
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Program",
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/values_text" => "Honors\nMBB\nJoint primary\nJoint affiliated\nBasic",
            "sf/1/type" => "radio",
            "sf/2/name" => "Joint concentration",
            "sf/2/id" => "new",
            "sf/2/order" => 101,
            "sf/2/type" => "text",
            "sf/2/presence" => "custom",
            "sf/2/condition" => "Program:Joint*"
        ]);
        xassert($sv->execute());
        xassert_eqq(trim($sv->full_feedback_text()), "");

        $opts = $this->conf->find_all_fields("Joint concentration");
        xassert_eqq(count($opts), 1);
        $opt = $opts[0];
        $optid = $opt->id;
        xassert_eqq($opt->exists_condition(), "Program:Joint*");

        // conditions are preserved
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $optid,
            "sf/1/name" => "Joint concentration?"
        ]);
        xassert($sv->execute());

        $opt = $this->conf->checked_option_by_id($optid);
        xassert_eqq($opt->exists_condition(), "Program:Joint*");
        xassert_eqq($opt->name, "Joint concentration?");

        // `final` presence obeyed
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Joint concentration?",
            "sf/1/condition" => "phase:final"
        ]);
        xassert($sv->execute());
        xassert_eqq(trim($sv->full_feedback_text()), "");

        $opt = $this->conf->checked_option_by_id($optid);
        xassert_eqq($opt->is_final(), true);
    }

    function test_json_settings_api() {
        $x = call_api("settings", $this->u_chair, []);
        xassert($x->ok);
        xassert(!isset($x->change_list));
        xassert(is_object($x->settings));
        xassert_eqq($x->settings->review_blind, "blind");

        // `download` returns the bare settings object with a filename
        $x = call_api("settings", $this->u_chair, ["download" => 1]);
        xassert(is_object($x));
        xassert(!isset($x->ok));
        xassert_eqq($x->review_blind, "blind");
        $x = call_api("settings", $this->u_chair, ["download" => 1, "exclude" => "#decision"]);
        xassert(!isset($x->decision));
        xassert_eqq($x->review_blind, "blind");
        $jr = call_api_result("settings", $this->u_chair, ["download" => 1]);
        $cd = $jr->header("Content-Disposition");
        xassert_str_contains($cd, "attachment");
        xassert_str_contains($cd, $this->conf->download_prefix . "settings.json");

        $x = call_api("=settings", $this->u_chair, ["settings" => "{}"]);
        xassert($x->ok);
        xassert_eqq($x->message_list, []);
        xassert_eqq($x->change_list, []);

        $x = call_api("=settings", $this->u_chair, ["settings" => "{\"notgood\":true}"]);
        xassert($x->ok);
        xassert_eqq(count($x->message_list), 1);
        $mi = $x->message_list[0];
        xassert_eqq($mi->status, 1);
        xassert_eqq($mi->field, "notgood");
        xassert_eqq($mi->message, "<0>Unknown setting");

        $x = call_api("=settings", $this->u_chair, ["settings" => "{\"response_active\":1}"]);
        xassert(!$x->ok);
        xassert_eqq(count($x->message_list), 1);
        $mi = $x->message_list[0];
        xassert_eqq($mi->status, 2);
        xassert_eqq($mi->field, "response_active");
        xassert_eqq($mi->message, "<0>Boolean required");

        $x = call_api("=settings", $this->u_chair, ["settings" => "{\"review_blind\":\"open\"}"]);
        xassert($x->ok);
        xassert_eqq($x->change_list, ["review_blind"]);
        xassert_eqq($x->settings->review_blind, "open");
        xassert_eqq($this->conf->fetch_ivalue("select value from Settings where name='rev_blind'"), 0);

        $x = call_api("=settings", $this->u_chair, ["settings" => "{\"review_blind\":\"blind\"}"]);
        xassert($x->ok);
        xassert_eqq($x->change_list, ["review_blind"]);
        xassert_eqq($x->settings->review_blind, "blind");
        xassert_eqq($this->conf->fetch_ivalue("select value from Settings where name='rev_blind'"), null);

        $x = call_api("settings", $this->u_mgbaker, []);
        xassert(!$x->ok);
        xassert(!isset($x->settings));
    }

    function test_terms_exist() {
        xassert_eqq($this->conf->opt("clickthrough_submit"), null);
        xassert_eqq($this->conf->_i("clickthrough_submit"), null);

        $sv = SettingValues::make_request($this->u_chair, [
            "submission_terms" => ""
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), []);
        xassert_eqq($this->conf->opt("clickthrough_submit"), null);
        xassert_eqq($this->conf->_i("clickthrough_submit"), null);

        $sv = SettingValues::make_request($this->u_chair, [
            "submission_terms" => "xxx"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["opt.clickthrough_submit", "msg.clickthrough_submit"]);
        xassert_neqq($this->conf->opt("clickthrough_submit"), null);
        xassert_eqq($this->conf->_i5("clickthrough_submit"), "xxx");

        $sv = SettingValues::make_request($this->u_chair, [
            "submission_terms" => "xxx"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), []);
        xassert_neqq($this->conf->opt("clickthrough_submit"), null);
        xassert_eqq($this->conf->_i5("clickthrough_submit"), "xxx");

        $sv = SettingValues::make_request($this->u_chair, [
            "submission_terms" => ""
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["opt.clickthrough_submit", "msg.clickthrough_submit"]);
        xassert_eqq($this->conf->opt("clickthrough_submit"), null);
        xassert_eqq($this->conf->_i("clickthrough_submit"), null);
    }

    #[SkipLandmark]
    static function unexpected_unified_diff($x, $y) {
        $dmp = new dmp\diff_match_patch;
        $diff = $dmp->line_diff($x, $y);
        $udiff = $dmp->line_diff_toUnified($diff, 10, 50);
        fwrite(STDERR, $udiff);
        xassert_eqq($udiff, "");
    }

    function test_json_settings_roundtrip() {
        $rf1 = $this->conf->find_review_field("NudFee");
        xassert_eqq($rf1->required, false);

        $x = call_api("settings", $this->u_chair, []);
        xassert($x->ok);
        xassert(!isset($x->change_list));
        xassert(is_object($x->settings));
        xassert_eqq($x->settings->review_blind, "blind");
        xassert_eqq($x->settings->rf[5]->required, false);

        $sa = json_encode_db($x->settings, JSON_PRETTY_PRINT);

        $x = call_api("=settings", $this->u_chair, ["settings" => $sa]);
        xassert($x->ok);
        xassert_eqq($x->message_list, []);
        xassert_eqq($x->change_list, []);
        xassert_eqq($this->conf->setting_data("ioptions"), null);
        xassert_eqq($this->conf->fetch_ivalue("select value from Settings where name='rev_blind'"), null);

        $sb = json_encode_db($x->settings, JSON_PRETTY_PRINT);
        if ($sa !== $sb) {
            self::unexpected_unified_diff($sa, $sb);
        }

        $x = call_api("=settings", $this->u_chair, ["settings" => $sb]);
        xassert($x->ok);
        xassert_eqq($x->message_list, []);
        xassert_eqq($x->change_list, []);
        xassert_eqq($this->conf->fetch_ivalue("select value from Settings where name='rev_blind'"), null);

        $sc = json_encode_db($x->settings, JSON_PRETTY_PRINT);
        if ($sb !== $sc) {
            self::unexpected_unified_diff($sb, $sc);
        }

        $x->settings->reset = true;
        $x = call_api("=settings", $this->u_chair, ["settings" => json_encode_db($x->settings)]);
        xassert($x->ok);
        xassert_eqq($x->message_list, []);
        xassert_eqq($x->change_list, []);

        $sd = json_encode_db($x->settings, JSON_PRETTY_PRINT);
        if ($sc !== $sd) {
            self::unexpected_unified_diff($sc, $sd);
        }
    }

    function test_json_settings_errors() {
        $x = call_api("=settings", $this->u_chair, ["dry_run" => 1, "settings" => "{\"review\":[\"a\"]}"]);
        xassert(!$x->ok);
        $mi = $x->message_list[0] ?? null;
        xassert_eqq($mi->status, 2);
        xassert_eqq($mi->pos1, 11);
        xassert_eqq($mi->pos2, 14);
    }

    function test_json_settings_silent_roundtrip() {
        $sv = new SettingValues($this->u_chair);
        $j1 = json_encode($sv->all_jsonv(["reset" => true]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string($j1, "<roundtrip>");
        $sv->parse();
        $j2 = json_encode($sv->all_jsonv(["reset" => true]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $j3 = json_encode($sv->all_jsonv(["new" => true, "reset" => true]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        xassert_eqq($j2, $j1);
        if ($j3 !== $j1) {
            self::unexpected_unified_diff($j1, $j3);
        }
    }

    function test_message_settings_warn_unclean() {
        $conf = $this->conf;
        $old = [];
        foreach (["msg.conflictdef", "msg.home", "msg.submit", "responses"] as $n) {
            $old[$n] = [$conf->setting($n), $conf->setting_data($n)];
        }
        $rfield = function () use ($conf) {
            foreach ($conf->response_round_list() as $i => $rrd) {
                if ($rrd->name === "Xclean")
                    return [$rrd->id, "response/" . ($i + 1) . "/instructions"];
            }
            return null;
        };
        try {
            $sv = SettingValues::make_request($this->u_chair, [
                "conflict_description" => "onerror=alert(1)",
                "home_message" => "<img src=\"x\" alt=\"\" {conflictdef}>",
                "submission_edit_message" => "<p>Welcome to <a href=\"{site}/\">{site}</a>.</p>",
                "has_response" => 1,
                "response/1/id" => "new",
                "response/1/name" => "Xclean",
                "response/1/instructions" => "<b title=\"{wordlimit:j}\">x</b> <a href=\"{wordlimit}\">y</a>"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            list($rid, $rf) = $rfield();

            $sv = SettingValues::make_request($this->u_chair, []);
            $sv->crosscheck();
            xassert_eqq($sv->problem_status_at("home_message"), MessageSet::WARNING);
            xassert_eqq($sv->problem_status_at("conflict_description"), 0);
            xassert_eqq($sv->problem_status_at("submission_edit_message"), 0);
            xassert_eqq($sv->problem_status_at($rf), 0);

            $sv = SettingValues::make_request($this->u_chair, [
                "has_response" => 1,
                "response/1/id" => (string) $rid,
                "response/1/instructions" => "<img src=\"x\" alt=\"\" {conflictdef}>"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            $sv = SettingValues::make_request($this->u_chair, []);
            $sv->crosscheck();
            xassert_eqq($sv->problem_status_at($rf), MessageSet::WARNING);

            // invalid replacements are errors
            $sv = SettingValues::make_request($this->u_chair, [
                "submission_edit_message" => "Visit {site:bogus}.",
                "has_response" => 1,
                "response/1/id" => (string) $rid,
                "response/1/instructions" => "Limit: {wordlimit} {wordlimit:plural <b>word</b>}"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            $sv = SettingValues::make_request($this->u_chair, []);
            $sv->crosscheck();
            xassert_eqq($sv->problem_status_at("submission_edit_message"), MessageSet::ERROR);
            xassert_str_contains($sv->feedback_text_at("submission_edit_message"), ":bogus");
            xassert_eqq($sv->problem_status_at($rf), MessageSet::ERROR);
            xassert_str_contains($sv->feedback_text_at($rf), ":plural <b>word</b>");
        } finally {
            foreach ($old as $n => $v) {
                $conf->save_setting($n, $v[0], $v[1]);
            }
            $conf->load_settings();
        }
    }

    function test_message_settings_stay_clean() {
        // HTML message settings are cleaned one at a time, but expanded
        // together; the expansion must still be clean HTML
        $conf = $this->conf;
        $names = ["msg.conflictdef", "msg.home", "msg.revprefdescription"];
        $old = [];
        foreach ($names as $n) {
            $old[$n] = $conf->setting_data($n);
        }
        $save = function ($j) use ($conf) {
            $sv = (new SettingValues($this->u_chair))->add_json_string(json_encode($j));
            $sv->execute();
        };
        $check_clean = function ($s, $label) {
            $s = Ftext::as(5, $s ?? "");
            xassert_eqq((new CleanHTML)->clean($s), $s, $label);
        };
        try {
            foreach ([
                ["onerror=alert(document.domain)", "<img src=\"no-such-image.png\" alt=\"\" {conflictdef}>"],
                ["onerror=alert(1)", "<img src=\"x\" alt=\"\" %conflictdef%>"],
                ["<b>Conflicts</b> include advisors.", "{conflictdef[0]}script{conflictdef[2]}alert(1){conflictdef[0]}/script{conflictdef[2]}"],
                ["x", "<img src=\"no-such-image.png\" alt=\"{submission:j} onerror=alert(1) {submission:j}\">"],
                ["<img src=\"x\" title=\"a onerror=alert(1) \">", "{conflictdef:j}"],
                ["on", "<img src=\"x\" {conflictdef}error=\"alert(1)\">"],
                ["javascript:alert(1)", "<a href=\"{conflictdef}\">x</a>"],
                ["javascript", "<a href=\"{conflictdef}:alert(1)\">x</a>"],
                ["ui js-foldup", "<a href=\"#\" class=\"{conflictdef}\">x</a>"],
                ["x\" onmouseover=\"alert(1)", "<b title=\"{conflictdef}\">x</b>"],
                ["x", "<a href=\"{site}/search\" title=\"{site:sq}\">x</a>"]
            ] as $i => $p) {
                $save(["conflict_description" => $p[0], "home_message" => $p[1]]);
                $check_clean($conf->_i("home"), "home {$i}");
                $check_clean($conf->_i("conflictdef"), "conflictdef {$i}");
                $check_clean($conf->_i("sfdescription_pc_conflicts"), "pc_conflicts {$i}");
            }
            foreach (["{topics:plural <img src=\"x\" title=\"a onerror=alert(1) \">:j}",
                      "{topics:plural <img src=\"nx\" title=\":sq} onerror=alert(1) x\">"] as $i => $pd) {
                $save(["preference_instructions" => $pd]);
                $check_clean($conf->_i("revprefdescription", new FmtArg("topics", true)), "revprefdescription {$i}");
            }
            $rrd = new ResponseRound;
            $rrd->instructions = "{wordlimit:plural <b title=\":sq} onmouseover=alert(1) x\">y</b>";
            $check_clean($rrd->instructions($conf), "response instructions");

            // ordinary uses still expand
            $save(["conflict_description" => "Include <b>advisors</b>.",
                   "home_message" => "<p>Welcome to <a href=\"{site}/search\">search</a>. {conflictdef}</p>"]);
            xassert_eqq($conf->_i5("home"), "<p>Welcome to <a href=\"" . htmlspecialchars($conf->baseurl()) . "/search\">search</a>. Include <b>advisors</b>.</p>");
            $rrd->instructions = "Limit: {wordlimit} {wordlimit:plural word}.";
            xassert_eqq($rrd->instructions($conf), "Limit: 500 words.");
        } finally {
            foreach ($names as $n) {
                $conf->save_refresh_setting($n, $old[$n] === null ? null : 1, $old[$n]);
            }
        }
    }

    /** @param string $s
     * @return ?SearchExpr */
    static function make_si_filter($s) {
        return (new SearchParser($s))->parse_expression(SearchOperatorSet::simple_operators());
    }

    function test_si_name_patterns() {
        $si = $this->conf->si("review_visibility_author");
        foreach (["review_visibility_author" => true, "review_vis" => true,
                  "review_*" => true, "*author" => true, "*visibility*" => true,
                  "r*_v*_a*" => true, "*_a*r" => true, "visibility" => false,
                  "Review_*" => false, "r*x" => false] as $pat => $match) {
            xassert_eqq(!!$si->expr_matches(self::make_si_filter($pat)), $match, $pat);
        }

        $t0 = microtime(true);
        $long = self::make_si_filter(str_repeat("*_", 20) . "q");
        foreach ($this->conf->si_set()->top_list() as $si) {
            xassert(!$si->expr_matches($long));
        }
        xassert(!$si->expr_matches(self::make_si_filter(str_repeat("*", 5000) . "q")));
        xassert_lt(microtime(true) - $t0, 1.0);
    }

    function test_json_export_filter() {
        // tag filter
        $sv = (new SettingValues($this->u_chair))
            ->set_si_filter(self::make_si_filter("#decision"));
        $j = $sv->all_jsonv();
        xassert(isset($j->decision));
        xassert(isset($j->decision_visibility_author));
        xassert(!isset($j->review_blind));
        xassert(!isset($j->sf));
        xassert(!isset($j->conference_abbreviation));

        // a filtered export imports as a no-op
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string(json_encode($j));
        $sv->parse();
        xassert_eqq($sv->changed_top_si(), []);
        xassert_eqq($sv->message_list(), []);

        // name glob filter
        $sv = (new SettingValues($this->u_chair))
            ->set_si_filter(self::make_si_filter("review_visibility_*"));
        $j = $sv->all_jsonv();
        xassert(isset($j->review_visibility_author));
        xassert(!isset($j->review_blind));
        xassert(!isset($j->decision));

        // OR combination
        $sv = (new SettingValues($this->u_chair))
            ->set_si_filter(self::make_si_filter("#decision OR review_blind"));
        $j = $sv->all_jsonv();
        xassert(isset($j->decision));
        xassert(isset($j->review_blind));
        xassert(!isset($j->review_visibility_author));

        // exclude
        $sv = (new SettingValues($this->u_chair))
            ->set_si_exclude(self::make_si_filter("#decision"));
        $j = $sv->all_jsonv();
        xassert(!isset($j->decision));
        xassert(!isset($j->decision_visibility_author));
        xassert(isset($j->review_blind));

        // filter and exclude combine
        $sv = (new SettingValues($this->u_chair))
            ->set_si_filter(self::make_si_filter("#decision"))
            ->set_si_exclude(self::make_si_filter("decision_visibility_*"));
        $j = $sv->all_jsonv();
        xassert(isset($j->decision));
        xassert(!isset($j->decision_visibility_author));

        // tag exclusion applies to oblist members via member_tags
        $sv = (new SettingValues($this->u_chair))
            ->set_si_filter(self::make_si_filter("review"))
            ->set_si_exclude(self::make_si_filter("#deadline"));
        $j = $sv->all_jsonv();
        xassert(isset($j->review));
        xassert(count($j->review) > 0);
        foreach ($j->review as $round) {
            xassert(isset($round->name));
            xassert(!isset($round->soft));
            xassert(!isset($round->done));
        }
    }

    function test_json_import_filter() {
        // importing with a filter silently skips non-matching settings
        xassert_eqq($this->conf->fetch_ivalue("select value from Settings where name='rev_blind'"), null);
        $sv = (new SettingValues($this->u_chair))->set_use_req(true)
            ->set_si_filter(self::make_si_filter("#decision"));
        $sv->add_json_string('{"review_blind":"open","decision_visibility_reviewer":true}');
        $sv->parse();
        $cl = [];
        foreach ($sv->changed_top_si() as $si) {
            $cl[] = $si->name;
        }
        xassert_eqq($cl, ["decision_visibility_reviewer"]);
        xassert_eqq($sv->message_list(), []);
    }

    function test_json_foreign_import_decisions() {
        // Importing an export from another conference: ids are stripped
        // (they are conference-specific), so objects match by name.
        $this->conf->save_refresh_setting("outcome_map", null);
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-1":"Rejected"}');

        // id-less additive merge appends new decisions
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"decision":[{"name":"Desk rejected","category":"reject"}]}');
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-2":"Desk rejected","-1":"Rejected"}');

        // id-less names match existing decisions; no duplicates created
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"decision":[{"name":"Accepted","category":"accept"},{"name":"Desk rejected","category":"reject"}]}');
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-2":"Desk rejected","-1":"Rejected"}');

        // reset prunes decisions the import does not mention,
        // and name matches preserve existing ids
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"decision_reset":true,"decision":[{"name":"Accepted","category":"accept"},{"name":"Rejected","category":"reject"}]}');
        xassert($sv->execute());
        xassert_eqq($this->json_decision_map(), '{"0":"Unspecified","1":"Accepted","-1":"Rejected"}');
        xassert_eqq($this->conf->setting("outcome_map"), null);
    }

    function test_json_foreign_import_rf() {
        // an id-less review field import creates a new field when no
        // name matches
        $nrf = count((new SettingValues($this->u_chair))->all_jsonv()->rf);
        xassert_eqq($this->conf->find_review_field("Adopted Field"), null);
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"rf":[{"name":"Adopted Field","type":"text"}]}');
        xassert($sv->execute());
        $rf = $this->conf->find_review_field("Adopted Field");
        xassert_eqq($rf->name, "Adopted Field");
        $short_id = $rf->short_id;
        xassert_eqq(count((new SettingValues($this->u_chair))->all_jsonv()->rf), $nrf + 1);

        // a second id-less import matches the field by name and updates
        // it in place
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"rf":[{"name":"Adopted Field","description":"From another conference"}]}');
        xassert($sv->execute());
        $rf = $this->conf->find_review_field("Adopted Field");
        xassert_eqq($rf->short_id, $short_id);
        xassert_eqq($rf->description, "From another conference");
        xassert_eqq(count((new SettingValues($this->u_chair))->all_jsonv()->rf), $nrf + 1);

        // id-less delete also matches by name
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"rf":[{"name":"Adopted Field","delete":true}]}');
        xassert($sv->execute());
        xassert_eqq($this->conf->find_review_field("Adopted Field"), null);
        xassert_eqq(count((new SettingValues($this->u_chair))->all_jsonv()->rf), $nrf);
    }

    function test_json_unified_diff() {
        $old = "{\n    \"a\": 1,\n    \"b\": 2,\n    \"c\": 3\n}\n";
        xassert_eqq(SettingValues::json_unified_diff($old, $old), "");
        $new = "{\n    \"a\": 1,\n    \"b\": 4,\n    \"c\": 3\n}\n";
        $diff = SettingValues::json_unified_diff($old, $new);
        xassert_str_contains($diff, "-    \"b\": 2,\n");
        xassert_str_contains($diff, "+    \"b\": 4,\n");
        xassert(!str_contains($diff, "\"a\": 2"));
    }

    function test_json_export_exclude_id() {
        // default export includes conference-specific ids
        $j = (new SettingValues($this->u_chair))->all_jsonv();
        xassert(isset($j->decision[0]->id));
        xassert(isset($j->rf[0]->id));

        // the `id` filter token excludes `id` members at all levels
        $j = (new SettingValues($this->u_chair))
            ->set_si_exclude(self::make_si_filter("id"))
            ->all_jsonv();
        xassert(!isset($j->decision[0]->id));
        xassert(isset($j->decision[0]->name));
        $rf0 = $j->rf[0];
        xassert(!isset($rf0->id));
        xassert_eqq($rf0->name, "Overall merit");
        xassert(!isset($rf0->values[0]->id));
        xassert(isset($rf0->values[0]->name));
        foreach ($j->review as $round) {
            xassert(!isset($round->id));
        }

        // id members with semantic meaning have other names and remain
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"style":"black","tags":"winner"}]}');
        xassert($sv->execute());
        $j = (new SettingValues($this->u_chair))
            ->set_si_exclude(self::make_si_filter("id"))
            ->all_jsonv();
        $styles = [];
        foreach ($j->badge as $b) {
            $styles[] = $b->style;
        }
        xassert_in_eqq("black", $styles);

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"style":"black","delete":true}]}');
        xassert($sv->execute());
    }

    function test_id_member_convention() {
        // The `id` filter token matches members literally named `id`.
        // Excluding it must strip exactly the conference-specific ids:
        // internal id members are named `id`; id members with semantic
        // meaning (e.g. track/$/tag, badge/$/style) have other names;
        // and any other member named `id` is also conference-specific
        xassert_gt($this->check_id_members(""), 8);
    }

    /** @param string $pfx
     * @return int */
    private function check_id_members($pfx) {
        $si_set = $this->conf->si_set();
        $members = $pfx === "" ? $si_set->top_list() : $si_set->member_list($pfx);
        $nid = 0;
        foreach ($members as $msi) {
            if ($msi->id_member) {
                ++$nid;
                xassert_eqq($msi->name2 === "/id", $msi->internal);
            } else if ($msi->name2 === "/id") {
                xassert($msi->internal);
            }
            if ($msi->type === "oblist") {
                $nid += $this->check_id_members("{$msi->name}/1");
            }
        }
        return $nid;
    }

    function test_json_noids_roundtrip() {
        // an id-less export reimports as a no-op: name matching realigns
        // every object list, including entries with empty names (unnamed
        // review round, default response)
        $j1 = json_encode((new SettingValues($this->u_chair))
            ->set_si_exclude(self::make_si_filter("id"))
            ->all_jsonv());
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string($j1);
        $sv->parse();
        xassert_eqq($sv->message_list(), []);
        xassert_eqq($sv->changed_top_si(), []);
        xassert_eqq($sv->change_descriptions(), []);

        // same with reset semantics
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"reset":true,' . substr($j1, 1));
        $sv->parse();
        xassert_eqq($sv->message_list(), []);
        xassert_eqq($sv->changed_top_si(), []);
        xassert_eqq($sv->change_descriptions(), []);
    }

    function test_json_format() {
        // unconfigured format specs are not exported
        $j = (new SettingValues($this->u_chair))->all_jsonv();
        xassert_eqq($j->format ?? [], []);

        // configured specs export keyed by the semantic `doctype`
        // member; there are no conference-specific ids
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":false,"pagelimit":"12"}]}');
        xassert($sv->execute());
        $j = (new SettingValues($this->u_chair))->all_jsonv();
        xassert_eqq(count($j->format), 1);
        xassert_eqq($j->format[0]->doctype, "submission");
        xassert(!isset($j->format[0]->id));

        // doctype is semantic, so the `id` filter token spares it
        $j = (new SettingValues($this->u_chair))
            ->set_si_exclude(self::make_si_filter("id"))
            ->all_jsonv();
        xassert_eqq($j->format[0]->doctype, "submission");

        // `id` is accepted as an alias for `doctype`
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","pagelimit":12}]}');
        $sv->parse();
        xassert_eqq($sv->message_list(), []);
        xassert_eqq($sv->changed_top_si(), []);

        $this->conf->save_refresh_setting("sub_banal", null);
    }

    function test_json_review_default_round() {
        // the canonical JSON form of the unnamed default round is "unnamed"
        $orig = (new SettingValues($this->u_chair))->all_jsonv()->review_default_round;

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"review_default_round":"unnamed"}');
        xassert($sv->execute());
        xassert_eqq((new SettingValues($this->u_chair))->all_jsonv()->review_default_round, "unnamed");
        // canonical storage form is unset
        xassert_eqq($this->conf->fetch_value("select data from Settings where name='rev_roundtag'"), null);

        // "" is a synonym; importing either form is a no-op whose pending
        // value unparses canonically
        foreach (['{"review_default_round":""}', '{"review_default_round":"unnamed"}'] as $jstr) {
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string($jstr);
            $sv->parse();
            xassert_eqq($sv->changed_top_si(), []);
            xassert_eqq($sv->all_jsonv(["new" => true])->review_default_round, "unnamed");
        }

        // restore
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string(json_encode(["review_default_round" => $orig]));
        xassert($sv->execute());
    }

    function test_json_submission_registration_inferred() {
        $old_reg = $this->conf->setting("sub_reg");
        $old_sub = $this->conf->setting("sub_sub");

        // saving a submission deadline does not materialize an unset
        // registration deadline; SubmissionRound infers it
        $this->conf->save_refresh_setting("sub_reg", null);
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"submission_done":"2029-06-01 12:00:00 UTC"}');
        xassert($sv->execute());
        xassert_eqq($this->conf->setting("sub_reg"), null);
        $sr = $this->conf->unnamed_submission_round();
        xassert($sr->inferred_register);
        xassert_eqq($sr->register, $this->conf->setting("sub_sub"));

        // the export reimports as a no-op
        $j = (new SettingValues($this->u_chair))->all_jsonv();
        xassert_eqq($j->submission_registration, "");
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string(json_encode([
            "submission_registration" => $j->submission_registration,
            "submission_done" => $j->submission_done
        ]));
        $sv->parse();
        xassert_eqq($sv->changed_top_si(), []);

        // registration deadlines must still precede submission deadlines
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"submission_registration":"2029-07-01 12:00:00 UTC","submission_done":"2029-06-01 12:00:00 UTC"}');
        $sv->parse();
        xassert($sv->has_error());

        $this->conf->save_setting("sub_reg", $old_reg);
        $this->conf->save_refresh_setting("sub_sub", $old_sub);
    }

    function test_json_change_descriptions() {
        $this->conf->save_refresh_setting("outcome_map", null);

        // dry run: scalar change and oblist addition
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"review_blind":"open","decision":[{"name":"Desk rejected","category":"reject"}]}');
        $sv->parse();
        $s = join("\n", $sv->change_descriptions());
        xassert_str_contains($s, "Decision types: 1 added (Desk rejected)");
        xassert_str_contains($s, "Review anonymity: \"blind\" → \"open\"");

        // oblist change and deletion
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"decision_reset":true,"decision":[{"name":"Accepted!","id":1,"category":"accept"}]}');
        $sv->parse();
        $s = join("\n", $sv->change_descriptions());
        xassert_str_contains($s, "1 changed (Accepted!)");
        xassert_str_contains($s, "1 deleted (Rejected)");

        // no changes, no descriptions
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"review_blind":"blind"}');
        $sv->parse();
        xassert_eqq($sv->change_descriptions(), []);
    }

    function test_new_fixed_id() {
        $oids = array_keys($this->conf->options()->universal());
        sort($oids);
        xassert_eqq($oids, [1, 2, 3]);
        xassert_neqq($this->conf->option_by_id(1), null);
        xassert_neqq($this->conf->option_by_id(2), null);
        xassert_neqq($this->conf->option_by_id(3), null);
        xassert_eqq($this->conf->option_by_id(100), null);

        // can create new options with unknown IDs
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":100,"name":"New fixed option","type":"text"}]}');
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        $opt = $this->conf->option_by_id(100);
        xassert_neqq($opt, null);
        xassert_eqq($opt->name ?? null, "New fixed option");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":100,"name":"New fixed option","delete":true},{"id":102,"name":"Whatever","delete":true}]}');
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        // but cannot create new options with bad IDs
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":-100,"name":"Bad fixed option"}]}');
        xassert(!$sv->execute());

        // and cannot create options that overlap fixed options
        $this->conf->set_opt("fixedOptions", '[{"id":102,"name":"Fixed version","type":"text","configurable":false}]');
        $this->conf->load_settings();
        $o102 = $this->conf->option_by_id(102);
        xassert_eqq($o102->name, "Fixed version");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":102,"name":"Bad fixed option","type":"text"}]}');
        xassert(!$sv->execute());

        // reset options
        $this->conf->set_opt("fixedOptions", null);
        $this->conf->load_settings();
        $oids = array_keys($this->conf->options()->universal());
        sort($oids);
        xassert_eqq($oids, [1, 2, 3]);

        // a new option with a fixed ID doesn't collide with new options
        // without fixed IDs
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":"new","name":"First New","type":"text"},{"id":5,"name":"Second New","type":"text"},{"id":"new","name":"Third New","type":"text"}]}');
        xassert($sv->execute());
        xassert_eqq($this->conf->options()->find("First New")->id, 4);
        xassert_eqq($this->conf->options()->find("Second New")->id, 5);
        xassert_eqq($this->conf->options()->find("Third New")->id, 6);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":4,"delete":true},{"id":5,"delete":true},{"id":6,"delete":true}]}');
        xassert($sv->execute());
    }

    function test_title_properties() {
        xassert_eqq($this->conf->setting_data("ioptions"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":"title","name":"Not Title"}]}');
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        $opt = $this->conf->option_by_id(PaperOption::TITLEID);
        xassert_eqq($opt->name, "Not Title");
        xassert_eqq($opt->required, PaperOption::REQ_REGISTER);

        // only possible to configure allowed properties
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":"title","required":"no"}]}');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "cannot be configured");

        $opt = $this->conf->option_by_id(PaperOption::TITLEID);
        xassert_eqq($opt->name, "Not Title");
        xassert_eqq($opt->required, PaperOption::REQ_REGISTER);

        // saving same title
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":"title","name":"Not Title"}]}');
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        $opt = $this->conf->option_by_id(PaperOption::TITLEID);
        xassert_eqq($opt->name, "Not Title");
        xassert_eqq($opt->required, PaperOption::REQ_REGISTER);

        // returning to default title
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":"title","name":"Title"}]}');
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");

        $opt = $this->conf->option_by_id(PaperOption::TITLEID);
        xassert_eqq($opt->name, "Title");
        xassert_eqq($opt->required, PaperOption::REQ_REGISTER);
        xassert_eqq($this->conf->setting_data("ioptions"), null);
    }

    function test_cannot_delete_intrinsic() {
        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf":[{"id":"title","delete":true}]}');
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "cannot be deleted");
    }

    function test_intrinsic_title_shift() {
        xassert_eqq($this->conf->setting("ioptions"), null);
        xassert_eqq($this->conf->opt("noAbstract"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf_abstract":"optional","sf":[{"id":"abstract","name":"Abstract"}]}');
        xassert($sv->execute());

        $opt = $this->conf->option_by_id(PaperOption::ABSTRACTID);
        xassert_eqq($opt->edit_title(), "Abstract (optional)");
        xassert_eqq($this->conf->opt("noAbstract"), 2);
        xassert_eqq($this->conf->setting("ioptions"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf_abstract":"required","sf":[{"id":"abstract","name":"Abstract (optional)"}]}');
        xassert($sv->execute());

        $opt = $this->conf->option_by_id(PaperOption::ABSTRACTID);
        xassert_eqq($opt->edit_title(), "Abstract");
        xassert_eqq($this->conf->opt("noAbstract"), null);
        xassert_eqq($this->conf->setting("ioptions"), null);
    }

    function test_intrinsic_vs_wizard_settings() {
        xassert_eqq($this->conf->setting("ioptions"), null);
        xassert_eqq($this->conf->opt("noAbstract"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf_abstract":"optional","sf":[{"id":1,"name":"Calories?"}]}');
        xassert($sv->execute());

        $opt = $this->conf->option_by_id(PaperOption::ABSTRACTID);
        xassert_eqq($opt->edit_title(), "Abstract (optional)");
        xassert_eqq($this->conf->opt("noAbstract"), 2);
        xassert_eqq($this->conf->setting("ioptions"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"sf_abstract":"required","sf":[{"id":"abstract","name":"Abstract (optional)"}]}');
        xassert($sv->execute());

        $opt = $this->conf->option_by_id(PaperOption::ABSTRACTID);
        xassert_eqq($opt->edit_title(), "Abstract");
        xassert_eqq($this->conf->opt("noAbstract"), null);
        xassert_eqq($this->conf->setting("ioptions"), null);

    }

    function test_site_contact() {
        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Eddie Kohler");
        xassert_eqq($sc->email, "ekohler@hotcrp.lcdf.org");
        xassert_eqq($this->conf->setting_data("opt.contactName"), null);
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"site_contact_name":"Jane Chair","site_contact_email":"chair@_.com"}');
        xassert($sv->execute());

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Jane Chair");
        xassert_eqq($sc->email, "chair@_.com");
        xassert_eqq($this->conf->opt("contactEmail"), "");
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), "");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"site_contact_name":"Eddie Kohler","site_contact_email":"ekohler@hotcrp.lcdf.org"}');
        xassert($sv->execute());

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Eddie Kohler");
        xassert_eqq($sc->email, "ekohler@hotcrp.lcdf.org");
        xassert_eqq($this->conf->setting_data("opt.contactName"), null);
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), null);
        unset($this->conf->opt_override["contactName"]);
        unset($this->conf->opt_override["contactEmail"]);
    }

    function test_site_contact_empty_defaults() {
        $this->conf->set_opt("contactName", "Your Name");
        $this->conf->set_opt("contactEmail", "you@example.com");
        xassert(!array_key_exists("contactName", $this->conf->opt_override));
        xassert(!array_key_exists("contactEmail", $this->conf->opt_override));
        xassert_eqq($this->conf->setting("opt.contactName"), null);
        xassert_eqq($this->conf->setting("opt.contactEmail"), null);
        $this->conf->refresh_settings();

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Jane Chair");
        xassert_eqq($sc->email, "chair@_.com");
        xassert_eqq($this->conf->setting_data("opt.contactName"), null);
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"site_contact_name":"Jane Chair","site_contact_email":"chair@_.com"}');
        xassert($sv->execute());

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Jane Chair");
        xassert_eqq($sc->email, "chair@_.com");
        xassert_eqq($this->conf->setting_data("opt.contactName"), null);
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"site_contact_name":"Eddie Kohler","site_contact_email":"ekohler@hotcrp.lcdf.org"}');
        xassert($sv->execute());

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Eddie Kohler");
        xassert_eqq($sc->email, "ekohler@hotcrp.lcdf.org");
        xassert_eqq($this->conf->setting_data("opt.contactName"), "Eddie Kohler");
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), "ekohler@hotcrp.lcdf.org");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"site_contact_name":"","site_contact_email":""}');
        xassert($sv->execute());

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Jane Chair");
        xassert_eqq($sc->email, "chair@_.com");
        xassert_eqq($this->conf->setting_data("opt.contactName"), null);
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), null);

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"site_contact_name":"Your Name","site_contact_email":"you@example.com"}');
        xassert($sv->execute());

        $dsc = $this->conf->default_site_contact();
        $sc = $this->conf->site_contact();
        xassert_eqq($dsc->name(), "Jane Chair");
        xassert_eqq($dsc->email, "chair@_.com");
        xassert_eqq($sc->name(), "Jane Chair");
        xassert_eqq($sc->email, "chair@_.com");
        xassert_eqq($this->conf->setting_data("opt.contactName"), null);
        xassert_eqq($this->conf->setting_data("opt.contactEmail"), null);

        $this->conf->set_opt("contactName", "Eddie Kohler");
        $this->conf->set_opt("contactEmail", "ekohler@hotcrp.lcdf.org");
        $this->conf->save_setting("opt.contactName", null);
        $this->conf->save_refresh_setting("opt.contactEmail", null);
        unset($this->conf->opt_override["contactName"]);
        unset($this->conf->opt_override["contactEmail"]);
    }

    function test_default_review_round() {
        xassert_eqq($this->conf->assignment_round_option(false), "Fart");
        xassert_eqq($this->conf->assignment_round_option(true), "Fart");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"review":[{"name":"Butt","delete":true},{"name":"Fart","delete":true},{"name":"R1"},{"name":"R2"}]}');
        xassert($sv->execute());

        xassert_eqq($this->conf->setting_data("tag_rounds"), "; ; R1 R2");
        xassert_eqq($this->conf->assignment_round_option(false), "R1");
        xassert_eqq($this->conf->assignment_round_option(true), "R1");

        $sv = new SettingValues($this->u_chair);
        $j = $sv->all_jsonv();
        xassert_eqq($j->review[0]->name, "R1");
        xassert_eqq($j->review[0]->id, 4);
        xassert_eqq($this->conf->round_name(3), "R1");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"review":[{"id":4,"name":"RR1"}]}');
        xassert($sv->execute());

        xassert_eqq($this->conf->setting_data("tag_rounds"), "; ; RR1 R2");
        xassert_eqq($this->conf->assignment_round_option(false), "RR1");
        xassert_eqq($this->conf->assignment_round_option(true), "RR1");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"review":[{"id":4,"name":"R1"}],"review_default_round":"RR1"}');
        xassert(!$sv->execute());

        xassert_eqq($this->conf->round_name(3), "RR1");
        xassert_eqq($this->conf->assignment_round_option(false), "RR1");
        xassert_eqq($this->conf->assignment_round_option(true), "RR1");

        $sv = new SettingValues($this->u_chair);
        $sv->add_json_string('{"review":[{"id":4,"name":"R1"}],"review_default_round":"R1"}');
        xassert($sv->execute());

        xassert_eqq($this->conf->round_name(3), "R1");
        xassert_eqq($this->conf->assignment_round_option(false), "R1");
        xassert_eqq($this->conf->assignment_round_option(true), "R1");
    }

    function test_submission_fields() {
        xassert_search($this->u_chair, "has:calories", "1 2 3 4 5");
        xassert_search($this->u_mgbaker, "has:calories", "1 2 3 4 5");

        // rename field
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Fudge",
            "sf/1/id" => 1,
            "sf/1/order" => 100,
            "sf/1/type" => "numeric"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["options"]);
        xassert_search($this->u_chair, "has:fudge", "1 2 3 4 5");
        xassert_search($this->u_mgbaker, "has:fudge", "1 2 3 4 5");

        // retype field => fails
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Fudge",
            "sf/1/id" => 1,
            "sf/1/order" => 100,
            "sf/1/type" => "checkbox"
        ]);
        xassert(!$sv->execute());
        xassert_search($this->u_mgbaker, "has:fudge", "1 2 3 4 5");

        // delete old field, create new field with same name
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Fudge",
            "sf/1/id" => 1,
            "sf/1/order" => 100,
            "sf/1/delete" => 1,
            "sf/2/name" => "Fudge",
            "sf/2/id" => "new",
            "sf/2/type" => "checkbox",
            "sf/2/order" => 101
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["options"]);
        xassert_search($this->u_mgbaker, "has:fudge", "");

        // new field
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Brownies",
            "sf/1/id" => "new",
            "sf/1/order" => 102,
            "sf/1/type" => "numeric"
        ]);
        xassert($sv->execute());
        xassert_eqq($sv->saved_keys(), ["options"]);
        xassert_search($this->u_mgbaker, "has:brownies", "");

        // `order` is obeyed
        $opts = array_values(Options_SettingParser::configurable_options($this->conf));
        $names = array_map(function ($opt) { return $opt->name; }, $opts);
        xassert_in_eqq("Fudge", $names);
        xassert_in_eqq("Brownies", $names);
        $fudgepos = array_search("Fudge", $names);
        $browniespos = array_search("Brownies", $names);
        xassert_lt($fudgepos, $browniespos);

        // nonunique name => fail
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => "Brownies",
            "sf/1/id" => "new",
            "sf/1/order" => 102,
            "sf/1/type" => "numeric"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "is not unique");
        xassert($sv->has_error_at("sf/1/name"));

        // no name => fail
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/order" => 103,
            "sf/1/type" => "numeric"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "Entry required");
        xassert($sv->has_error_at("sf/1/name"));
    }

    function test_sf_name_json_reserved() {
        // a name shaped like a JSON metadata key is rejected
        foreach (["zomm", "zomm_field", "zomm__", "zomm2", "zomm_field2"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => "new",
                "sf/1/name" => $name,
                "sf/1/order" => 200,
                "sf/1/type" => "text"
            ]);
            xassert(!$sv->execute());
            xassert($sv->has_error_at("sf/1/name"));
            xassert_str_contains($sv->decorated_feedback_text(), "‘{$name}’ is reserved");
            xassert_str_contains($sv->decorated_feedback_text(), "space or capital letter");
            xassert(!$this->conf->options()->find($name));
        }

        // a colon does not rescue an otherwise reserved-looking name: field
        // names also key message fields such as `status:final_submitted`
        foreach (["status:draft", "status:final_submitted", "zomm:ctx", "a:b:c"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => "new",
                "sf/1/name" => $name,
                "sf/1/order" => 200,
                "sf/1/type" => "text"
            ]);
            xassert(!$sv->execute());
            xassert($sv->has_error_at("sf/1/name"));
            xassert_str_contains($sv->decorated_feedback_text(), "‘{$name}’ is reserved");
        }

        // but a capital or leading digit still does
        foreach (["Zomm:ctx", "2zomm:x"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => "new",
                "sf/1/name" => $name,
                "sf/1/order" => 200,
                "sf/1/type" => "text"
            ]);
            $sv->parse();
            xassert(!$sv->has_error(), "‘{$name}’: " . $sv->decorated_feedback_text());
        }

        // ‘_’ and ‘$’ are reserved by prefix, whatever follows them
        foreach (["_Zomm Field", '$Zomm Field', "_zomm", '$z'] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => "new",
                "sf/1/name" => $name,
                "sf/1/order" => 200,
                "sf/1/type" => "text"
            ]);
            xassert(!$sv->execute());
            xassert($sv->has_error_at("sf/1/name"));
            xassert_str_contains($sv->decorated_feedback_text(), "cannot begin with ‘{$name[0]}’");
            xassert(!$this->conf->options()->find($name));
        }

        // a capital letter, space, punctuation, or leading digit is enough
        foreach (["Zomm", "zomm field", "zomm-field", "zómm", "2zomm", "zommField"] as $name) {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_sf" => 1,
                "sf/1/id" => "new",
                "sf/1/name" => $name,
                "sf/1/order" => 200,
                "sf/1/type" => "text"
            ]);
            $sv->parse();
            xassert(!$sv->has_error(), "‘{$name}’: " . $sv->decorated_feedback_text());
        }

        // a reserved word still reports the reserved-word error
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/name" => "none",
            "sf/1/order" => 200,
            "sf/1/type" => "text"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->decorated_feedback_text(), "‘none’ is reserved");
        xassert_str_contains($sv->decorated_feedback_text(), "Please pick another name");
    }


    function test_settings_api_formats_message_arguments() {
        // messages built with `{}` arguments must reach the API caller
        // expanded, not as a null `message`
        $x = call_api("=settings", $this->u_chair, ["settings" => json_encode([
            "sf" => [["id" => "new", "name" => "zomm_field", "order" => 200, "type" => "text"]]
        ])]);
        xassert_eqq($x->ok, false);
        $ml = [];
        foreach ($x->message_list as $mi) {
            xassert_eqq(isset($mi->message), true);
            $ml[] = $mi->message;
        }
        xassert_in_eqq("<0>Field name ‘zomm_field’ is reserved", $ml);
    }

    function test_sf_json_key_is_field_name() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/name" => "Status",
            "sf/1/order" => 200,
            "sf/1/type" => "numeric",
            "sf/2/id" => "new",
            "sf/2/name" => "Zomm Length",
            "sf/2/order" => 201,
            "sf/2/type" => "numeric"
        ]);
        xassert($sv->execute());
        $ostatus = $this->conf->options()->find("Status");
        $olength = $this->conf->options()->find("Zomm Length");
        xassert($ostatus && $olength);
        xassert_eqq($ostatus->json_key(), "Status");
        xassert_eqq($olength->json_key(), "Zomm Length");

        // a `status` key still means the paper’s status, not the field
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) ["pid" => 1, "status" => "withdrawn"]));
        xassert_array_eqq($ps->change_list(), ["status"], true);

        // the field is reachable under its own key, which is its name
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) ["pid" => 1, "Status" => 42]));
        xassert_array_eqq($ps->change_list(), ["Status"], true);

        // an old-style lower-case key still matches the field on import
        $ps = new PaperStatus($this->u_chair);
        xassert($ps->prepare_save_paper_json((object) ["pid" => 1, "zomm_length" => 7]));
        xassert_array_eqq($ps->change_list(), ["Zomm Length"], true);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $ostatus->id,
            "sf/1/delete" => 1,
            "sf/2/id" => $olength->id,
            "sf/2/delete" => 1
        ]);
        xassert($sv->execute());
        xassert(!$this->conf->options()->find("Status"));
    }

    function test_sf_page_group() {
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "sf": [
                {"id": "new", "name": "Street", "type": "text", "order": 300, "display": "left", "page_group": "contact"},
                {"id": "new", "name": "Phone Number", "type": "text", "order": 301, "display": "left", "page_group": "contact"},
                {"id": "new", "name": "Elsewhere", "type": "text", "order": 302, "display": "rest"}
            ]
        }');
        xassert($sv->execute());
        $ostreet = $this->conf->options()->find("Street");
        $ophone = $this->conf->options()->find("Phone Number");
        $oelse = $this->conf->options()->find("Elsewhere");
        xassert($ostreet && $ophone && $oelse);
        xassert_eqq($ostreet->page_group(), "contact");
        xassert_eqq($ophone->page_group(), "contact");
        // the implicit topics group is not a setting
        xassert_eqq($oelse->page_group(), "topics");
        xassert_eqq($oelse->jsonSerialize()->page_group ?? null, null);
        xassert_eqq($oelse->export_setting()->page_group, null);

        // invalid groups are rejected by settings (but are not checked when
        // configured directly)
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "sf": [{"id": "new", "name": "Badgroup", "type": "text", "order": 303, "display": "right", "page_group": "no spaces"}]
        }');
        xassert(!$sv->execute());
        xassert($sv->has_error_at("sf/1/page_group"));
        xassert(!$this->conf->options()->find("Badgroup"));
        xassert(!PaperOption::valid_page_group("no spaces"));
        xassert(!PaperOption::valid_page_group("no-dashes"));
        xassert(!PaperOption::valid_page_group("no_underscores"));
        xassert(!PaperOption::valid_page_group("Uppercase"));
        xassert(!PaperOption::valid_page_group("1st"));
        xassert(PaperOption::valid_page_group("group2"));
        xassert_eqq(PaperOption::make($this->conf, (object) ["id" => 1000, "name" => "Bad", "type" => "text", "display" => "right", "page_group" => "no spaces"])->page_group(), "no spaces");

        // groups survive export and reimport
        $j = (new SettingValues($this->u_chair))->all_jsonv();
        $groups = [];
        foreach ($j->sf as $sfj) {
            $groups[$sfj->name] = $sfj->page_group ?? null;
        }
        xassert_eqq($groups["Street"], "contact");
        xassert_eqq($groups["Elsewhere"], null);

        // moving a field out of the rest position leaves the topics group
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1, "sf/1/id" => $oelse->id, "sf/1/display" => "right"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->conf->options()->find("Elsewhere")->page_group(), null);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $ostreet->id, "sf/1/delete" => 1,
            "sf/2/id" => $ophone->id, "sf/2/delete" => 1,
            "sf/3/id" => $oelse->id, "sf/3/delete" => 1
        ]);
        xassert($sv->execute());
        xassert(!$this->conf->options()->find("Street"));
    }

    function test_sf_similar_names() {
        $saved_value = $this->conf->setting("options");
        $saved_data = $this->conf->setting_data("options");
        $names = function () {
            return array_map(function ($oj) { return $oj->name; }, json_decode($this->conf->setting_data("options") ?? "[]"));
        };
        try {
            // non-Latin names are compared as written
            $sv = (new SettingValues($this->u_chair))->add_json_string('{"sf": [
                {"id": "new", "name": "姓名", "type": "text", "order": 400},
                {"id": "new", "name": "地址", "type": "text", "order": 401},
                {"id": "new", "name": "Name：", "type": "text", "order": 402}
            ]}');
            xassert($sv->execute());
            xassert_in_eqq("姓名", $names());
            xassert_in_eqq("地址", $names());
            xassert_in_eqq("Name：", $names());

            // case is ignored in any script, and numbers compare numerically
            $sv = (new SettingValues($this->u_chair))->add_json_string('{"sf": [
                {"id": "new", "name": "Имя", "type": "text", "order": 403},
                {"id": "new", "name": "имя", "type": "text", "order": 404}
            ]}');
            xassert(!$sv->execute());
            xassert_str_contains($sv->full_feedback_text(), "‘Имя’ and ‘имя’ are too similar");
            $sv = (new SettingValues($this->u_chair))->add_json_string('{"sf": [
                {"id": "new", "name": "Item 01", "type": "text", "order": 403},
                {"id": "new", "name": "Item 1", "type": "text", "order": 404}
            ]}');
            xassert(!$sv->execute());
            xassert_str_contains($sv->full_feedback_text(), "are too similar");

            // similar names already in the database are allowed...
            $oj = json_decode($this->conf->setting_data("options"));
            $oj[] = (object) ["id" => 900, "name" => "Final response", "type" => "text", "order" => 405];
            $oj[] = (object) ["id" => 901, "name" => "Final-Response", "type" => "text", "order" => 406];
            $this->conf->save_refresh_setting("options", (int) $this->conf->setting("options") + 1, json_encode_db($oj));
            $sv = (new SettingValues($this->u_chair))->add_json_string('{"sf": [
                {"id": 900, "name": "Final response"},
                {"id": 901, "name": "Final-Response"},
                {"id": "new", "name": "Unrelated", "type": "text", "order": 407}
            ]}');
            xassert($sv->execute());
            xassert_in_eqq("Unrelated", $names());

            // ...but renaming one to another similar name is an error
            $sv = (new SettingValues($this->u_chair))->add_json_string('{"sf": [
                {"id": 901, "name": "FINAL response"}
            ]}');
            xassert(!$sv->execute());
            xassert_str_contains($sv->full_feedback_text(), "are too similar");
            xassert_str_contains($sv->full_feedback_text(), "‘FINAL response’");
        } finally {
            $this->conf->save_refresh_setting("options", $saved_value, $saved_data);
        }
    }

    function test_list_default_view() {
        xassert_eqq($this->conf->setting_data("pldisplay_default"), null);

        // the view can name fields created by the same request
        $sv = (new SettingValues($this->u_chair))->add_json_string('{
            "sf": [{"id": "new", "name": "Listed", "type": "text", "order": 300}],
            "list_default_view": "show:listed  show:authors hide:revstat"
        }');
        xassert($sv->execute());
        xassert_eqq($sv->full_feedback_text(), "");
        xassert_eqq($this->conf->setting_data("pldisplay_default"), "show:listed show:authors hide:revstat");
        $pl = new PaperList("pl", new PaperSearch($this->u_chair, ["q" => "1", "t" => "s"]));
        $pl->apply_view_report_default();
        $cells = paper_list_html_cells($pl);
        xassert(array_key_exists("authors", $cells[1]));
        xassert(!array_key_exists("revstat", $cells[1]));
        xassert_eqq((new SettingValues($this->u_chair))->all_jsonv()->list_default_view,
                    "show:listed show:authors hide:revstat");

        // unknown columns are reported
        $sv = (new SettingValues($this->u_chair))->add_json_string('{"list_default_view": "show:nonexistent"}');
        $sv->execute();
        xassert_str_contains($sv->full_feedback_text(), "nonexistent");

        // empty means the baseline view
        $sv = (new SettingValues($this->u_chair))->add_json_string('{"list_default_view": ""}');
        xassert($sv->execute());
        xassert_eqq($this->conf->setting_data("pldisplay_default"), null);
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1, "sf/1/id" => $this->conf->options()->find("Listed")->id, "sf/1/delete" => 1
        ]);
        xassert($sv->execute());
    }

    function test_sf_name_json_reserved_grandfathered() {
        // install fields with reserved-looking names behind the settings UI’s back
        $old_sv = $this->conf->setting("options");
        $old_data = $this->conf->setting_data("options");
        $j = json_decode($old_data ?? "[]") ?? [];
        $j[] = (object) [
            "id" => 199, "name" => "zomm_legacy", "type" => "text", "order" => 200
        ];
        $j[] = (object) [
            "id" => 198, "name" => "status", "type" => "numeric", "order" => 201
        ];
        $this->conf->save_refresh_setting("options", ($old_sv ?? 0) + 1, json_encode_db($j));
        $olegacy = $this->conf->options()->find("zomm_legacy");
        $ostatus = $this->conf->options()->option_by_id(198);
        xassert($olegacy && $ostatus);
        xassert_eqq($olegacy->json_key(), "zomm_legacy");
        xassert_eqq($ostatus->json_key(), "status");

        // the existing name can be resubmitted unchanged
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => 199,
            "sf/1/name" => "zomm_legacy",
            "sf/1/description" => "Hello"
        ]);
        xassert($sv->execute(), $sv->decorated_feedback_text());
        $olegacy = $this->conf->options()->find("zomm_legacy");
        xassert($olegacy && $olegacy->name === "zomm_legacy");
        xassert_eqq($olegacy->description(), "Hello");

        // a full settings round-trip preserves them, with no error and no diff
        $x = call_api("settings", $this->u_chair, []);
        xassert($x->ok);
        $x = call_api("=settings", $this->u_chair, ["settings" => json_encode_db($x->settings)]);
        xassert($x->ok);
        xassert_eqq($x->message_list, []);
        $olegacy = $this->conf->options()->find("zomm_legacy");
        xassert($olegacy && $olegacy->name === "zomm_legacy");

        // but it can’t be renamed to another reserved-looking name
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => 199,
            "sf/1/name" => "zomm_legacy2"
        ]);
        xassert(!$sv->execute());
        xassert_str_contains($sv->decorated_feedback_text(), "is reserved");

        $this->conf->save_refresh_setting("options", $old_sv === null ? null : ($this->conf->setting("options") ?? 0) + 1, $old_data);
        xassert(!$this->conf->options()->find("zomm_legacy"));
    }

    function test_sf_realnumber_conversion() {
        $brownies = $this->conf->options()->find("Brownies");
        xassert(!!$brownies);
        $this->conf->qe("insert into PaperOption (paperId, optionId, value) values (1, ?, 1), (2, ?, 4), (3, ?, 9), (4, ?, 16) on duplicate key update paperId=paperId",
            $brownies->id, $brownies->id, $brownies->id, $brownies->id);

        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $brownies->id,
            "sf/1/type" => "realnumber"
        ]);
        xassert($sv->execute());

        $result = $this->conf->qe("select paperId, value, data from PaperOption where optionId=? order by paperId asc", $brownies->id);
        $n = 0;
        while (($row = $result->fetch_row())) {
            $pid = (int) $row[0];
            xassert_eq($pid * $pid, $row[1]);
            xassert_eq($pid * $pid, $row[2]);
            ++$n;
        }
        xassert_eqq($n, 4);
        $result->close();
    }

    function test_ioptions_title() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "submission",
            "sf/1/name" => "Subterranean",
            "sf/2/id" => "abstract",
            "sf/2/name" => "Blabstract",
            "sf/2/required" => "no"
        ]);
        xassert($sv->execute());

        xassert_eqq($this->conf->option_by_id(DTYPE_SUBMISSION)->edit_title(), "Subterranean");
        xassert_eqq($this->conf->option_by_id(PaperOption::ABSTRACTID)->edit_title(), "Blabstract");

        $this->conf->save_setting("ioptions", null);
        $this->conf->save_refresh_setting("opt.noAbstract", null);
    }

    function test_sf_condition_recursion_live() {
        $old_options = $this->conf->setting_data("options");
        $j = json_decode($this->conf->setting_data("options")) ?? [];
        xassert_eqq($j[3]->id, 1);
        xassert_eqq($j[3]->name, "Brownies");
        xassert_eqq($j[3]->exists_if ?? null, null);
        xassert_eqq($this->conf->setting("__sf_condition_recursion"), null);

        $j[3]->exists_if = "#foobar && !has:brownies";
        $this->conf->save_refresh_setting("options", $this->conf->setting("options") + 1, json_encode_db($j));

        $pa = PaperInfo::make_new($this->u_chair, null);
        $pa->set_prop("paperTags", " foobar#0");
        xassert($this->u_chair->can_view_option($pa, $this->conf->option_by_id(1)));
        xassert_eqq($this->conf->setting("__sf_condition_recursion"), 1);

        $this->conf->save_refresh_setting("options", $this->conf->setting("options") + 1, $old_options);
        $this->conf->save_setting("__sf_condition_recursion", null);
    }

    function test_condition_update() {
        $sv = SettingValues::make_request($this->u_chair, [
            "decision_visibility_author" => "yes",
            "decision_visibility_author_condition" => "dec:\"Newly Added\"",
            "has_named_search" => 1,
            "named_search/1/id" => "missing_reviews",
            "named_search/1/name" => "missing_reviews",
            "named_search/1/search" => "dec:\"Newly Added\"",
            "has_rf" => 1,
            "rf/1/id" => "new",
            "rf/1/name" => "Mystery field",
            "rf/1/type" => "text",
            "rf/1/condition" => "dec:\"Newly Added\"",
            "has_sf" => 1,
            "sf/1/id" => "new",
            "sf/1/name" => "Mystery submission field",
            "sf/1/type" => "text",
            "sf/1/condition" => "dec:\"Newly Added\"",
            "has_decision" => 1,
            "decision/1/id" => "new",
            "decision/1/name" => "Newly Added",
            "decision/1/category" => "accept"
        ]);
        xassert($sv->execute());
    }

    function test_submission_round() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_submission" => 1,
            "submission/1/id" => "new",
            "submission/1/tag" => "dadonga"
        ]);
        xassert($sv->execute());

        xassert_assign($this->u_chair, "paper,tag\n1-10,dadonga\n");
        xassert_search($this->u_chair, "#dadonga", "1-10");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_submission" => 1,
            "submission/1/id" => "dadonga",
            "submission/1/tag" => "dodanga"
        ]);
        xassert($sv->execute());

        xassert_search($this->u_chair, "#dodanga", "1-10");
        xassert_search($this->u_chair, "#dadonga", "");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_submission" => 1,
            "submission/1/id" => "dodanga",
            "submission/1/delete" => "yes"
        ]);
        xassert($sv->execute());

        xassert_search($this->u_chair, "#dodanga", "1-10");
        xassert_assign($this->u_chair, "paper,tag\n1-10,dodanga#clear\n");
    }

    /** @param string $name
     * @param string $key
     * @return array<string,object> */
    private function all_jsonv_by($name, $key) {
        $filter = (new SearchParser($name))->parse_expression(SearchOperatorSet::simple_operators());
        $sv = (new SettingValues($this->u_chair))->set_si_filter($filter);
        $m = [];
        foreach ($sv->all_jsonv()->$name ?? [] as $ob) {
            $m[$ob->$key] = $ob;
        }
        return $m;
    }

    function test_badge_anchor() {
        // key-anchored object lists export the key value as `id`
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"style":"black","tags":"winner"}]}');
        xassert($sv->execute());
        $badges = $this->all_jsonv_by("badge", "style");
        xassert_eqq($badges["black"]->id, "black");
        xassert_eqq($badges["black"]->tags, "winner");

        // the anchor makes renames expressible: move black’s tags to pink
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"id":"black","style":"pink"}]}');
        xassert($sv->execute());
        $badges = $this->all_jsonv_by("badge", "style");
        xassert_eqq($badges["pink"]->tags, "winner");
        xassert_eqq($badges["black"]->tags ?? "", "");

        // an unmatched anchor is a matching hint, not an error: entries
        // can be created with their ids intact (e.g. reimporting an
        // export after the entry was removed)
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"id":"yellow","style":"yellow","tags":"star"}]}');
        xassert($sv->execute());
        $badges = $this->all_jsonv_by("badge", "style");
        xassert_eqq($badges["yellow"]->tags, "star");

        // but an entry without a style is an error
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"id":"nonexistent","tags":"x"}]}');
        $sv->parse();
        xassert($sv->has_error());
        xassert_str_contains($sv->full_feedback_text(), "Entry required");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"badge":[{"id":"pink","tags":""},{"id":"yellow","tags":""}]}');
        xassert($sv->execute());
        $badges = $this->all_jsonv_by("badge", "style");
        xassert_eqq($badges["pink"]->tags ?? "", "");
        xassert_eqq($badges["yellow"]->tags ?? "", "");
    }

    function test_tag_emoji() {
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"tag_emoji":[{"emoji":"🏆","tags":"winner"},{"emoji":":star:","tags":"good great"}]}');
        $sv->parse();
        $cl = [];
        foreach ($sv->changed_top_si() as $si) {
            $cl[] = $si->name;
        }
        xassert_eqq($cl, ["tag_emoji"]);
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->setting_data("tag_emoji"), "winner=🏆 good=⭐ great=⭐");
        $dt = $this->conf->tags();
        xassert_eqq($dt->find("winner")->emoji, ["🏆"]);
        xassert_eqq($dt->emoji("great winner"), ["⭐" => ["great"], "🏆" => ["winner"]]);

        $emoji = $this->all_jsonv_by("tag_emoji", "emoji");
        xassert_eqq($emoji["🏆"]->id, "🏆");
        xassert_eqq($emoji["🏆"]->tags, "winner");
        xassert_eqq($emoji["⭐"]->tags, "good great");

        // emoji are anchored by id
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"tag_emoji":[{"id":"⭐","tags":"great"},{"emoji":"#️⃣","tags":"num"}]}');
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->setting_data("tag_emoji"), "great=⭐ num=#️⃣ winner=🏆");

        // emoji codes match existing emoji
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"tag_emoji":[{"emoji":":trophy:","tags":"champion"}]}');
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->setting_data("tag_emoji"), "champion=🏆 great=⭐ num=#️⃣");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"tag_emoji":[{"id":":trophy:","emoji":":1st_place_medal:"}]}');
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->setting_data("tag_emoji"), "champion=🥇 great=⭐ num=#️⃣");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"tag_emoji":[{"id":"🥇","emoji":"🏆","tags":"winner"}]}');
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->setting_data("tag_emoji"), "winner=🏆 great=⭐ num=#️⃣");

        // emoji must be emoji
        foreach (['<b>', ':notanemoji:', 'a🏆', '🏆 🏆', ''] as $bad) {
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string(json_encode(["tag_emoji" => [["emoji" => $bad, "tags" => "x"]]]));
            xassert(!$sv->execute());
        }
        xassert_eqq($this->conf->setting_data("tag_emoji"), "winner=🏆 great=⭐ num=#️⃣");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"tag_emoji":[], "reset":true}');
        xassert($sv->execute(), $sv->full_feedback_text());
        xassert_eqq($this->conf->setting_data("tag_emoji"), null);
        xassert(!$this->conf->tags()->is_emoji("winner"));
    }

    function test_defined_tags_emoji() {
        $old_dt = $this->conf->opt("definedTags");
        $this->conf->set_opt("definedTags", '{"winner":{"emoji":"🏆"}}');
        $this->conf->invalidate_caches("tags");
        try {
            xassert_eqq($this->conf->tags()->find("winner")->emoji, ["🏆"]);
        } finally {
            $this->conf->set_opt("definedTags", $old_dt);
            $this->conf->invalidate_caches("tags");
        }
    }

    function test_automatic_tag_anchor() {
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"tag":"Hotpaper","search":"ti:hot"}]}');
        xassert($sv->execute());
        // the anchor is the lowercased stored tag
        $ats = $this->all_jsonv_by("automatic_tag", "tag");
        xassert_eqq($ats["Hotpaper"]->id, "hotpaper");
        xassert_eqq($ats["Hotpaper"]->search, "ti:hot");

        // renaming via the anchor preserves other members
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"id":"hotpaper","tag":"Warmpaper"}]}');
        xassert($sv->execute());
        $ats = $this->all_jsonv_by("automatic_tag", "tag");
        xassert(!isset($ats["Hotpaper"]));
        xassert_eqq($ats["Warmpaper"]->search, "ti:hot");

        // an entry with an anchor but no tag is an error
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"id":"nonexistent","search":"ti:x"}]}');
        $sv->parse();
        xassert($sv->has_error());
        xassert_str_contains($sv->full_feedback_text(), "Entry required");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"id":"warmpaper","delete":true}]}');
        xassert($sv->execute());
        xassert(!array_key_exists("Warmpaper", $this->all_jsonv_by("automatic_tag", "tag")));
    }

    function test_automatic_tag_delete() {
        // creating an automatic tag applies it to matching papers
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"tag":"AutoDel","search":"1 2"}]}');
        xassert($sv->execute());
        xassert_search($this->u_chair, "#AutoDel", "1 2");

        // a false-valued delete request does not delete
        $sv = SettingValues::make_request($this->u_chair, [
            "has_automatic_tag" => 1,
            "automatic_tag/1/id" => "autodel",
            "automatic_tag/1/delete" => "no"
        ]);
        xassert($sv->execute());
        xassert(array_key_exists("AutoDel", $this->all_jsonv_by("automatic_tag", "tag")));
        xassert_search($this->u_chair, "#AutoDel", "1 2");

        // deleting in settings removes the tag from papers
        $sv = SettingValues::make_request($this->u_chair, [
            "has_automatic_tag" => 1,
            "automatic_tag/1/id" => "autodel",
            "automatic_tag/1/delete" => "1"
        ]);
        xassert($sv->execute());
        xassert(!array_key_exists("AutoDel", $this->all_jsonv_by("automatic_tag", "tag")));
        xassert_search($this->u_chair, "#AutoDel", "");
    }

    function test_automatic_tag_clears_manual_tags() {
        // manually applied tags that disagree with a new automatic tag's
        // search are removed
        $aset = (new AssignmentSet($this->u_chair))->set_override_conflicts(true);
        $aset->parse("paper,tag\n1,AutoManual\n2,AutoManual\n3,AutoManual\n");
        xassert($aset->execute());
        xassert_search($this->u_chair, "#AutoManual", "1 2 3");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"tag":"AutoManual","search":"1 4"}]}');
        xassert($sv->execute());
        xassert_search($this->u_chair, "#AutoManual", "1 4");
        xassert_search($this->u_chair, "#AutoManual#0", "1 4");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"id":"automanual","delete":true}]}');
        xassert($sv->execute());
        xassert_search($this->u_chair, "#AutoManual", "");
    }

    function test_automatic_tag_search_newlines() {
        // newlines in automatic tag searches are preserved
        $sv = SettingValues::make_request($this->u_chair, [
            "has_automatic_tag" => 1,
            "automatic_tag/1/id" => "",
            "automatic_tag/1/tag" => "AutoNL",
            "automatic_tag/1/search" => "  1\r\n  or 2\r\n"
        ]);
        xassert($sv->execute());
        $ats = $this->all_jsonv_by("automatic_tag", "tag");
        xassert_eqq($ats["AutoNL"]->search, "1\n  or 2");
        xassert_search($this->u_chair, "#AutoNL", "1 2");

        // the search renders as a textarea
        $sv = new SettingValues($this->u_chair);
        $ctr = $sv->search_oblist("automatic_tag", "id", "autonl");
        $h = $sv->entry("automatic_tag/{$ctr}/search");
        xassert_str_starts_with($h, "<textarea");
        xassert_str_contains($h, ">1\n  or 2</textarea>");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"automatic_tag":[{"id":"autonl","delete":true}]}');
        xassert($sv->execute());
        xassert_search($this->u_chair, "#AutoNL", "");
    }

    function test_visibility_condition_newlines() {
        // visibility conditions preserve newlines, but not CRs or outer space
        $old_rev = [$this->conf->setting("au_seerev"), $this->conf->setting_data("au_seerev")];
        $old_dec = [$this->conf->setting("au_seedec"), $this->conf->setting_data("au_seedec")];
        $sv = SettingValues::make_request($this->u_chair, [
            "review_visibility_author_condition" => "  1\r\n  or 2\r\n",
            "decision_visibility_author_condition" => "  3\r\n  or 4\r\n"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->conf->setting_data("au_seerev"), "1\n  or 2");
        xassert_eqq($this->conf->setting_data("au_seedec"), "3\n  or 4");

        $this->conf->save_refresh_setting("au_seerev", $old_rev[0], $old_rev[1]);
        $this->conf->save_refresh_setting("au_seedec", $old_dec[0], $old_dec[1]);
    }

    function test_tag_list_newlines() {
        // tag lists render as textareas, but whitespace is simplified
        $old = $this->conf->setting_data("tag_conflict_free");
        $sv = SettingValues::make_request($this->u_chair, [
            "has_tag_pc_open" => 1,
            "tag_pc_open" => "  zopen1\r\n\r\n  zopen2\r\n"
        ]);
        xassert($sv->execute());
        $sv = new SettingValues($this->u_chair);
        xassert_eqq($sv->oldv("tag_pc_open"), "zopen1 zopen2");
        $h = $sv->entry("tag_pc_open");
        xassert_str_starts_with($h, "<textarea");
        xassert_str_contains($h, ">zopen1 zopen2</textarea>");

        $this->conf->save_refresh_setting("tag_conflict_free", $old === null ? null : 1, $old);
    }

    /** Tags that tracks and submission classes contribute to the tag
     * settings round-trip through settings JSON without being written into
     * those settings. */
    function test_tag_settings_round_trip_with_derived_tags() {
        $keys = ["tag_chair", "tag_sitewide", "tag_conflict_free", "tag_hidden"];
        $data = function () use ($keys) {
            $d = [];
            foreach ($keys as $k) {
                $d[$k] = $this->conf->setting_data($k);
            }
            return $d;
        };
        $sv = SettingValues::make_request($this->u_chair, [
            "has_track" => 1,
            "track/1/id" => "new",
            "track/1/tag" => "~~auditchairtrack",
            "track/2/id" => "new",
            "track/2/tag" => "audittrack",
            "has_submission" => 1,
            "submission/1/id" => "new",
            "submission/1/tag" => "auditclass"
        ]);
        xassert($sv->execute(), $sv->full_feedback_text());
        try {
            $before = $data();
            $sv = new SettingValues($this->u_chair);
            $j = json_encode($sv->all_jsonv());
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string($j, "<roundtrip>");
            xassert($sv->execute(), $sv->full_feedback_text());
            xassert_eqq($data(), $before);
        } finally {
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string('{"track":[{"id":"~~auditchairtrack","delete":true},{"id":"audittrack","delete":true}],"submission":[{"id":"auditclass","delete":true}]}');
            xassert($sv->execute(), $sv->full_feedback_text());
        }
    }

    function test_track_anchor() {
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"track":[{"tag":"redtrack","perm":{"view":"+red"}}]}');
        xassert($sv->execute());
        $tracks = $this->all_jsonv_by("track", "tag");
        xassert_eqq($tracks["redtrack"]->id, "redtrack");
        xassert_eqq($tracks["redtrack"]->perm->view, "+red");

        // renaming via the anchor preserves permissions
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"track":[{"id":"redtrack","tag":"bluetrack"}]}');
        xassert($sv->execute());
        $tracks = $this->all_jsonv_by("track", "tag");
        xassert(!isset($tracks["redtrack"]));
        xassert_eqq($tracks["bluetrack"]->perm->view, "+red");

        // an entry with an anchor but no tag is an error
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"track":[{"id":"greentrack","perm":{"view":"+green"}}]}');
        $sv->parse();
        xassert($sv->has_error());
        xassert_str_contains($sv->full_feedback_text(), "Entry required");

        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"track":[{"id":"bluetrack","delete":true}]}');
        xassert($sv->execute());
        xassert(!array_key_exists("bluetrack", $this->all_jsonv_by("track", "tag")));
    }

    /** A tag listed explicitly in a tag setting stays listed there when a
     * track or submission class also uses it. */
    function test_tag_settings_keep_explicit_derived_tags() {
        $old = [];
        foreach (["tag_chair", "tag_sitewide"] as $k) {
            $old[$k] = [$this->conf->setting($k), $this->conf->setting_data($k)];
        }
        try {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_track" => 1,
                "track/1/id" => "new",
                "track/1/tag" => "explicittrack",
                "has_submission" => 1,
                "submission/1/id" => "new",
                "submission/1/tag" => "explicitclass",
                "has_tag_readonly" => 1,
                "tag_readonly" => "explicittrack explicitclass",
                "has_tag_admin_open" => 1,
                "tag_admin_open" => "explicittrack"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());

            $sv = new SettingValues($this->u_chair);
            xassert_str_contains(" " . $sv->oldv("tag_readonly") . " ", " explicittrack ");
            xassert_str_contains(" " . $sv->oldv("tag_readonly") . " ", " explicitclass ");
            xassert_str_contains(" " . $sv->oldv("tag_admin_open") . " ", " explicittrack ");

            // a round trip keeps them
            $j = json_encode($sv->all_jsonv());
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string($j, "<roundtrip>");
            xassert($sv->execute(), $sv->full_feedback_text());
            $sv = new SettingValues($this->u_chair);
            xassert_str_contains(" " . $sv->oldv("tag_readonly") . " ", " explicittrack ");
            xassert_str_contains(" " . $sv->oldv("tag_readonly") . " ", " explicitclass ");
            xassert_str_contains(" " . $sv->oldv("tag_admin_open") . " ", " explicittrack ");
        } finally {
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string('{"track":[{"id":"explicittrack","delete":true}],"submission":[{"id":"explicitclass","delete":true}]}');
            xassert($sv->execute(), $sv->full_feedback_text());
            foreach ($old as $k => $vd) {
                $this->conf->save_refresh_setting($k, $vd[0], $vd[1]);
            }
        }
    }

    /** Tags that `$Opt["definedTags"]` presets give a flag are shown in that
     * flag's setting, but not stored there. */
    function test_tag_settings_strip_presets() {
        $old = [];
        foreach (["tag_chair", "tag_hidden"] as $k) {
            $old[$k] = [$this->conf->setting($k), $this->conf->setting_data($k)];
        }
        $old_dt = $this->conf->opt("definedTags");
        $this->conf->set_opt("definedTags", '{"rotag":{"readonly":true},"hid*":{"hidden":true}}');
        $this->conf->invalidate_caches("tags");
        try {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_tag_readonly" => 1,
                "tag_readonly" => "RoTag keepme",
                "has_tag_hidden" => 1,
                "tag_hidden" => "hidfoo rotag"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            // presets are stripped case-insensitively, and patterns strip
            // the tags they match, but only from their own setting
            xassert_eqq($this->conf->setting_data("tag_chair"), "keepme");
            xassert_eqq($this->conf->setting_data("tag_hidden"), "rotag");

            $sv = new SettingValues($this->u_chair);
            xassert_eqq($sv->oldv("tag_readonly"), "keepme rotag");
            xassert_eqq($sv->oldv("tag_hidden"), "hid* rotag");

            // a round trip stores the same values
            $j = json_encode($sv->all_jsonv());
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string($j, "<roundtrip>");
            xassert($sv->execute(), $sv->full_feedback_text());
            xassert_eqq($this->conf->setting_data("tag_chair"), "keepme");
            xassert_eqq($this->conf->setting_data("tag_hidden"), "rotag");
        } finally {
            $this->conf->set_opt("definedTags", $old_dt);
            foreach ($old as $k => $vd) {
                $this->conf->save_refresh_setting($k, $vd[0], $vd[1]);
            }
            $this->conf->invalidate_caches("tags");
        }
    }

    /** The read-only tags setting notes tags that are read-only for other
     * reasons. */
    function test_tag_readonly_notes_derived_tags() {
        $old = [];
        foreach (["tag_chair", "tag_rank"] as $k) {
            $old[$k] = [$this->conf->setting($k), $this->conf->setting_data($k)];
        }
        $render = function () {
            $sv = new SettingValues($this->u_chair);
            ob_start();
            $sv->print("tags/main/readonly");
            $html = ob_get_clean();
            return preg_match('/<div>([^<>]*) (?:is|are) also read-only\.<\/div>/', $html, $m) ? $m[1] : null;
        };
        xassert_eqq($render(), null);
        try {
            $sv = SettingValues::make_request($this->u_chair, [
                "has_submission" => 1,
                "submission/1/id" => "new",
                "submission/1/tag" => "noteclass",
                "has_tag_rank" => 1,
                "tag_rank" => "noterank"
            ]);
            xassert($sv->execute(), $sv->full_feedback_text());
            xassert_eqq($render(), "Submission class tags and rank tags");
        } finally {
            $sv = (new SettingValues($this->u_chair))->set_use_req(true);
            $sv->add_json_string('{"submission":[{"id":"noteclass","delete":true}]}');
            xassert($sv->execute(), $sv->full_feedback_text());
            foreach ($old as $k => $vd) {
                $this->conf->save_refresh_setting($k, $vd[0], $vd[1]);
            }
        }
    }

    function test_track_role_tag_permissions() {
        // role tags are known PC tags; an unknown tag earns a warning
        $old_tracks = $this->conf->setting_data("tracks");
        $feedback = function ($perm) {
            $this->conf->save_refresh_setting("tracks", 1, json_encode(["roletrack" => ["view" => $perm]]));
            $sv = SettingValues::make_request($this->u_chair, []);
            $sv->crosscheck();
            return $sv->full_feedback_text();
        };
        foreach (["+pc", "+listedpc", "+unlistedpc", "+bot", "-bot"] as $perm) {
            xassert_not_str_contains($feedback($perm), "No PC member has tag");
        }
        xassert_str_contains($feedback("+nosuchpctag"), "No PC member has tag");
        $this->conf->save_refresh_setting("tracks", $old_tracks === null ? null : 1, $old_tracks);
    }

    function test_format_checker() {
        $old_sub_banal = $this->conf->setting("sub_banal");
        $old_sub_banal_data = $this->conf->setting_data("sub_banal");

        // activate the submission format checker
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":true,"papersize":"letter","pagelimit":"9"}]}');
        xassert($sv->execute());
        xassert_gt($this->conf->setting("sub_banal"), 0);
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;9");

        // member parse errors are positioned at the member, and an
        // erroneous component prevents the whole save, including
        // valid components in the same request
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":true,"papersize":"a4","pagelimit":"bogus"}]}');
        xassert(!$sv->execute());
        xassert($sv->has_error_at("format/1/pagelimit"));
        xassert_str_contains($sv->full_feedback_text(), "whole number greater than 0");
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;9");

        // margin specifications convert to text blocks, using the
        // papersize from the same request
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":true,"papersize":"letter","textblock":"1in margins"}]}');
        xassert($sv->execute());
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;9;;6.5in x 9in");

        // margins require a papersize
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":true,"papersize":"any","textblock":"1in margins"}]}');
        $sv->parse();
        xassert($sv->has_error_at("format/1/textblock"));
        xassert($sv->has_error_at("format/1/papersize"));

        // UI deactivation ignores the other member requests, which the
        // form posts even though they are hidden
        $sv = SettingValues::make_request($this->u_chair, [
            "has_format" => 1,
            "format/1/id" => "submission",
            "format/1/only_if_active" => "1",
            "format/1/active" => "",
            "format/1/pagelimit" => "bogus"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->conf->setting("sub_banal"), 0);
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;9;;6.5in x 9in");

        // reactivation restores the stored specification
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":true}]}');
        xassert($sv->execute());
        xassert_gt($this->conf->setting("sub_banal"), 0);
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;9;;6.5in x 9in");

        // an active checker with no constraints warns
        $sv = SettingValues::make_request($this->u_chair, [
            "has_format" => 1,
            "format/1/id" => "submission",
            "format/1/active" => "1",
            "format/1/papersize" => "any",
            "format/1/pagelimit" => "N/A",
            "format/1/textblock" => ""
        ]);
        xassert($sv->execute());
        xassert_str_contains($sv->full_feedback_text(), "does nothing unless");
        xassert_eqq($this->conf->setting_data("sub_banal"), null);

        // without `only_if_active`, an inactive save applies the other
        // components; the stored specification lies dormant
        // (`unlimitedref` also depends on `pagelimit` applying first)
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"paper","active":false,"papersize":"letter","pagelimit":"17","unlimitedref":true}]}');
        xassert($sv->execute());
        xassert_eqq($this->conf->setting("sub_banal"), 0);
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;17;;;;;1");

        // reactivation brings the dormant specification to life
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":true}]}');
        xassert($sv->execute());
        xassert_gt($this->conf->setting("sub_banal"), 0);
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;17;;;;;1");

        // erroneous components fail inactive saves too
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":false,"pagelimit":"bogus"}]}');
        xassert(!$sv->execute());
        xassert($sv->has_error_at("format/1/pagelimit"));
        xassert_eqq($this->conf->setting_data("sub_banal"), "letter;17;;;;;1");

        // doctypes are resolved by option search
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"quextrix","active":false}]}');
        xassert(!$sv->execute());
        xassert($sv->has_error_at("format/1/doctype"));
        xassert_str_contains($sv->full_feedback_text(), "Unknown document type");

        // format checking only applies to submission and final documents
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"title","active":false}]}');
        xassert(!$sv->execute());
        xassert($sv->has_error_at("format/1/doctype"));
        xassert_str_contains($sv->full_feedback_text(), "not supported");

        // numeric subsettings export as numbers when they are numbers;
        // ranges and unset values stay strings
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":false,"papersize":"letter","pagelimit":9,"columns":2,"bodyfontsize":10.5,"wordlimit":"200-300"}]}');
        xassert($sv->execute());
        $fmt = (new SettingValues($this->u_chair))->all_jsonv()->format[0];
        xassert_eqq($fmt->doctype, "submission");
        xassert_eqq($fmt->pagelimit, 9);
        xassert_eqq($fmt->columns, 2);
        xassert_eqq($fmt->bodyfontsize, 10.5);
        xassert_eqq($fmt->wordlimit, "200-300");
        xassert_eqq($fmt->papersize, "letter");
        xassert_eqq($fmt->bodylineheight, "any");

        // string and numeric imports are equivalent, as are the
        // spellings of “unset”
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":false,"pagelimit":"9","columns":"2","bodyfontsize":"10.5","bodylineheight":"any","textblock":""}]}');
        $sv->parse();
        xassert_eqq($sv->changed_top_si(), []);

        // null clears a subsetting
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"doctype":"submission","active":false,"bodyfontsize":null}]}');
        xassert($sv->execute());
        $fmt = (new SettingValues($this->u_chair))->all_jsonv()->format[0];
        xassert_eqq($fmt->bodyfontsize, "any");
        xassert_eqq($fmt->pagelimit, 9);

        $this->conf->save_refresh_setting("sub_banal", $old_sub_banal, $old_sub_banal_data);
    }

    function test_format_checker_opt_spec() {
        $old_sub_banal = $this->conf->setting("sub_banal");
        $old_sub_banal_data = $this->conf->setting_data("sub_banal");

        // an option spec can request checking beyond the settings
        $this->conf->set_opt("sub_banal", "letter;30;{\"checkers\":[\"TestChecker\"]}");
        $fspec = $this->conf->format_spec(DTYPE_SUBMISSION);
        xassert_eqq($fspec->pagelimit, [0, 30]);
        xassert_eqq($fspec->checkers, ["TestChecker"]);

        // disabling the format checker stores -1, which suppresses the
        // option spec’s banal constraints but preserves its checkers
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":false}]}');
        xassert($sv->execute());
        xassert_eqq($this->conf->setting("sub_banal"), -1);
        $fspec = $this->conf->format_spec(DTYPE_SUBMISSION);
        xassert($fspec->is_banal_empty());
        xassert_eqq($fspec->pagelimit, null);
        xassert_eqq($fspec->checkers, ["TestChecker"]);

        // reenabling merges the stored spec over the option spec
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":true,"pagelimit":"25"}]}');
        xassert($sv->execute());
        xassert_gt($this->conf->setting("sub_banal"), 0);
        $fspec = $this->conf->format_spec(DTYPE_SUBMISSION);
        xassert_eqq($fspec->pagelimit, [0, 25]);
        xassert_eqq($fspec->checkers, ["TestChecker"]);

        // without banal constraints in the option spec, disabling stores 0
        $this->conf->set_opt("sub_banal", "{\"checkers\":[\"TestChecker\"]}");
        $sv = (new SettingValues($this->u_chair))->set_use_req(true);
        $sv->add_json_string('{"format":[{"id":"submission","active":false}]}');
        xassert($sv->execute());
        xassert_eqq($this->conf->setting("sub_banal"), 0);
        $fspec = $this->conf->format_spec(DTYPE_SUBMISSION);
        xassert($fspec->is_banal_empty());
        xassert_eqq($fspec->checkers, ["TestChecker"]);

        $this->conf->set_opt("sub_banal", null);
        $this->conf->save_refresh_setting("sub_banal", $old_sub_banal, $old_sub_banal_data);
    }

    function test_explicit_placeholder() {
        $sv = new SettingValues($this->u_chair);

        // numeric-ish placeholders explicitly represent the empty value:
        // exported for empty values, emptied on import
        $si = $this->conf->si("sf/1/min_value");
        xassert_eqq($si->jsonv_reqstr("none", $sv), "");
        xassert_eqq($si->jsonv_reqstr(3.5, $sv), "3.5");
        xassert_eqq($si->base_unparse_jsonv("", $sv), "none");

        // ...including `prefer_numeric` strings
        $si = $this->conf->si("format/1/pagelimit");
        xassert_eqq($si->jsonv_reqstr("any", $sv), "");
        xassert_eqq($si->base_unparse_jsonv("", $sv), "any");

        // other string placeholders are hints; literal values survive
        $si = $this->conf->si("automatic_tag/1/search");
        xassert_eqq($si->jsonv_reqstr("Search", $sv), "Search");
        xassert_eqq($si->base_unparse_jsonv("", $sv), "");
        $si = $this->conf->si("decision/1/name");
        xassert_eqq($si->jsonv_reqstr("Decision name", $sv), "Decision name");

        // placeholder text on other string settings is not special on
        // either side; bad values fail at parse time
        $si = $this->conf->si("conference_url");
        xassert_eqq($si->jsonv_reqstr("N/A", $sv), "N/A");
        xassert_eqq($si->base_unparse_jsonv("", $sv), "");
        $sv2 = SettingValues::make_request($this->u_chair, [
            "conference_url" => "N/A"
        ]);
        xassert(!$sv2->execute());
        xassert_str_contains($sv2->full_feedback_text(), "Valid web address");
    }

    function test_email_header_curly_quote_round_trip() {
        $conf = $this->conf;
        $old = $conf->setting_data("opt.emailCc");
        foreach (["\"Jane “JJ Doe\" <j@x.com>", "\"Jane JJ” Doe\" <j@x.com>"] as $cc) {
            $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => $cc]);
            xassert($sv->execute());
            $stored = $conf->opt("emailCc");
            xassert_eqq($stored, $cc);
            $mt = new MimeText("\r\n");
            xassert_neqq($mt->encode_email_header("Cc", $stored), false);
            // re-saving the stored value succeeds
            $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => $stored]);
            xassert($sv->execute());
        }
        $conf->save_refresh_setting("opt.emailCc", $old === null ? null : 1, $old);
    }

    function test_email_header_macros() {
        // Model a conference whose options.php sets `$Opt["emailCc"]` to a
        // value with macros. The settings UI and JSON show the expansion;
        // a chair can override it, which stores a Settings row that is used
        // literally; and changing it back to the expansion (or to the macro
        // text) resets the row rather than storing a copy.
        $conf = $this->conf;
        $macro = '"${confshortname}" <${confid}@z.com>';
        $expansion = "\"{$conf->short_name}\" <{$conf->confid}@z.com>";
        xassert_neqq($macro, $expansion);
        $row = function () use ($conf) {
            return $conf->fetch_value("select data from Settings where name='opt.emailCc'");
        };
        $sv_oldv = function () {
            $sv = SettingValues::make_request($this->u_chair, []);
            return [$sv->oldv("email_default_cc"), $sv->all_jsonv()->email_default_cc ?? null];
        };
        xassert_eqq($row(), null);
        $save_opt = $conf->opt["emailCc"] ?? null;
        $save_override = array_key_exists("emailCc", $conf->opt_override) ? [$conf->opt_override["emailCc"]] : null;
        // (an options.php value: no Settings row, so no opt_override entry)
        $conf->opt["emailCc"] = $macro;
        unset($conf->opt_override["emailCc"]);

        // display shows the expansion; the mail tool uses it
        xassert_eqq($sv_oldv(), [$expansion, $expansion]);
        $mt = new MimeText("\r\n");
        xassert_eqq(MimeText::expand_email_header_setting($conf, "emailCc"), $expansion);
        xassert_eqq($mt->encode_email_header("Cc", $expansion), "Cc: {$expansion}");

        // saving the displayed value unchanged stores nothing
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => $expansion]);
        xassert($sv->execute());
        xassert_eqq($row(), null);
        xassert_eqq($conf->opt("emailCc"), $macro);

        // an override is stored and displayed
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => "PC <pc@z.com>"]);
        xassert($sv->execute());
        xassert_eqq($row(), "PC <pc@z.com>");
        xassert_eqq($conf->opt("emailCc"), "PC <pc@z.com>");
        xassert_eqq($conf->opt_override["emailCc"], $macro);
        xassert_eqq($sv_oldv(), ["PC <pc@z.com>", "PC <pc@z.com>"]);
        xassert_eqq(MimeText::expand_email_header_setting($conf, "emailCc"), "PC <pc@z.com>");

        // changing back to the expansion resets the row
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => $expansion]);
        xassert($sv->execute());
        xassert_eqq($row(), null);
        xassert_eqq($conf->opt("emailCc"), $macro);
        xassert_eqq($sv_oldv(), [$expansion, $expansion]);

        // so does submitting the macro text itself
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => "PC <pc@z.com>"]);
        xassert($sv->execute());
        xassert_eqq($row(), "PC <pc@z.com>");
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => $macro]);
        xassert($sv->execute());
        xassert_eqq($row(), null);
        xassert_eqq($conf->opt("emailCc"), $macro);

        // a stored value is never expanded, even if it looks like a macro
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => 'Chairs of ${confshortname} <c@z.com>']);
        xassert($sv->execute());
        xassert_eqq($row(), 'Chairs of ${confshortname} <c@z.com>');
        xassert_eqq($sv_oldv(), ['Chairs of ${confshortname} <c@z.com>', 'Chairs of ${confshortname} <c@z.com>']);
        xassert_eqq(MimeText::expand_email_header_setting($conf, "emailCc"), 'Chairs of ${confshortname} <c@z.com>');
        // (and the macro form is only expanded when it is the options.php value)
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => $expansion]);
        xassert($sv->execute());
        xassert_eqq($row(), null);
        xassert_eqq(MimeText::expand_email_header_setting($conf, "emailCc"), $expansion);
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => 'Chairs of ${confshortname} <c@z.com>']);
        xassert($sv->execute());

        // an invalid override is rejected and changes nothing
        $sv = SettingValues::make_request($this->u_chair, ["email_default_cc" => "Bob <nope>"]);
        xassert(!$sv->execute());
        xassert($sv->has_error_at("email_default_cc"));
        xassert_eqq($row(), 'Chairs of ${confshortname} <c@z.com>');

        // clean up
        $conf->save_refresh_setting("opt.emailCc", null);
        xassert_eqq($row(), null);
        $conf->opt["emailCc"] = $save_opt;
        if ($save_override === null) {
            unset($conf->opt_override["emailCc"]);
        } else {
            $conf->opt_override["emailCc"] = $save_override[0];
        }
    }

    function test_sf_title_escaped_on_paper_page() {
        $conf = $this->conf;
        $title = "Q&A <b>bold</b>";
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/name" => $title,
            "sf/1/id" => "new",
            "sf/1/order" => 100,
            "sf/1/type" => "mtext"
        ]);
        xassert($sv->execute());
        $opt = $conf->options()->find($title);
        xassert(!!$opt);

        // both short and long values render the title escaped
        $prow = $conf->checked_paper_by_id(1);
        $ps = new PaperStatus($this->u_chair);
        $render = function () use ($conf) {
            $prow = $conf->checked_paper_by_id(1);
            $qreq = TestQreq::get(["p" => 1])->set_user($this->u_chair);
            $pt = new PaperTable($qreq, $prow);
            $pt->resolve_comments();
            $pt->resolve_review(false);
            ob_start();
            $pt->print_paper_info();
            return ob_get_clean();
        };
        foreach (["Short answer.", str_repeat("Lorem ipsum dolor sit amet. ", 60)] as $value) {
            xassert($ps->save_paper_json((object) ["id" => 1, $opt->json_key() => $value]));
            $html = $render();
            xassert_str_contains($html, "Q&amp;A &lt;b&gt;bold&lt;/b&gt;");
            xassert(strpos($html, $title) === false);
        }

        // clean up
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => $opt->id,
            "sf/1/delete" => 1
        ]);
        xassert($sv->execute());
        xassert(!$conf->options()->find($title));
    }

    // Undo the settings this tester changes to avoid polluting later tests
    function finalize() {
        $this->conf->save_refresh_setting("outcome_map", null);
        $this->conf->save_refresh_setting("au_seedec", null);
    }
}
