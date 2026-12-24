<?php
// t_formulas.php -- HotCRP tests
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

#[RequireDb("fresh")]
class Formulas_Tester {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $u_chair;
    /** @var Contact
     * @readonly */
    public $u_lixia;
    /** @var Contact
     * @readonly */
    public $u_mjh;
    /** @var Contact
     * @readonly */
    public $u_floyd;
    /** @var ?string
     * @readonly */
    public $saved_options;

    function __construct(Conf $conf) {
        $this->conf = $conf;
        Conf::$blocked_time = 0.0;
        $this->u_chair = $conf->checked_user_by_email("chair@_.com");
        $this->u_lixia = $conf->checked_user_by_email("lixia@cs.ucla.edu");
        $this->u_mjh = $conf->checked_user_by_email("mjh@isi.edu");
        $this->u_floyd = $conf->checked_user_by_email("floyd@ee.lbl.gov");
        $conf->save_refresh_setting("rev_open", 1);

        // Install the submission fields used by the option-visibility tests,
        // with values stored on paper 1. Individual tests adjust the fields'
        // presence and visibility; `finalize` removes them.
        $this->saved_options = $conf->setting_data("options");
        $this->install_option_fields();
        $ps = new PaperStatus($conf->root_user());
        xassert($ps->save_paper_json(json_decode('{"id":1,"calories":350,"weight":72.5,"vegan":true}')));
        xassert_paper_status($ps);
    }

    /** Define the Calories (numeric), Weight (real-number), and Vegan
     * (checkbox) submission fields, merging $extra into each definition.
     * @param array<string,mixed> $extra */
    private function install_option_fields($extra = []) {
        $defs = [
            ["id" => 1, "name" => "Calories", "abbr" => "calories", "type" => "numeric", "position" => 1, "display" => "default"],
            ["id" => 2, "name" => "Weight", "abbr" => "weight", "type" => "realnumber", "position" => 2, "display" => "default"],
            ["id" => 3, "name" => "Vegan", "abbr" => "vegan", "type" => "checkbox", "position" => 3, "display" => "default"]
        ];
        foreach ($defs as &$d) {
            $d += $extra;
        }
        unset($d);
        $this->conf->save_refresh_setting("options", 1, json_encode($defs));
    }

    function finalize() {
        // papers 19 and 20 had no reviews before these tests
        $this->conf->qe("delete from PaperReview where paperId in (19,20)");
        $this->conf->qe("delete from PaperReviewHistory where paperId in (19,20)");
        $this->conf->qe("delete from PaperOption where paperId=1 and optionId in (1,2,3)");
        if ($this->saved_options === null) {
            $this->conf->save_refresh_setting("options", null);
        } else {
            $this->conf->save_refresh_setting("options", 1, $this->saved_options);
        }
    }

    /** @param string $expr
     * @return Formula */
    private function formula($expr) {
        $f = Formula::make($this->u_chair, $expr);
        if ($f && $f->ok()) {
            $f->prepare()->prepare_json();
        }
        return $f;
    }

    /** @param string $expr
     * @return Formula */
    private function formula_as(Contact $user, $expr) {
        $f = Formula::make($user, $expr);
        xassert($f && $f->ok());
        return $f->prepare();
    }

    /** @param array<string,string> $exprs
     * @return array{bool,array<string,Formula>} */
    private function formula_set($exprs) {
        $names = array_keys($exprs);
        $formulas = [];
        foreach ($exprs as $name => $expr) {
            $config = (new FormulaConfig)->set_deferred(true);
            $formulas[$name] = Formula::make($this->u_chair, $expr, $config);
        }

        $deps = [];
        foreach ($formulas as $name => $f) {
            $deps[$name] = $f->param_names();
        }
        $order = Toposort::sort($deps);
        $ok = count($order) === count($formulas);

        $fmap = $formats = [];
        foreach ($order as $name) {
            $f = $formulas[$name];
            foreach ($fmap as $pname => $pf) {
                $f->set_param_format($pname, $pf->format(), $pf->format_detail());
            }
            $f->finalize();
            if ($f->ok()) {
                $f->prepare()->prepare_json();
                $fmap[$name] = $f;
            } else {
                $ok = false;
            }
        }
        return [$ok, $fmap];
    }

    function test_invalid_utf8_formula_is_sanitized() {
        $f = Formula::make($this->u_chair, "1 + \xFF");
        xassert(is_valid_utf8($f->expression));
        xassert(!$f->ok());
        foreach ($f->message_list() as $mi) {
            xassert($mi->context === null || is_valid_utf8($mi->context));
        }
    }

    function test_numeric_constants() {
        $f = $this->formula("3");
        xassert($f->ok());
        $f = $this->formula("3.5");
        xassert($f->ok());
        $f = $this->formula(".5");
        xassert($f->ok());
        $f = $this->formula("0");
        xassert($f->ok());
    }

    function test_numeric_constant_values() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        $f = $this->formula("3");
        xassert_eqq($f->eval($prow, null), 3);
        $f = $this->formula("3.5");
        xassert_eqq($f->eval($prow, null), 3.5);
        $f = $this->formula(".5");
        xassert_eqq($f->eval($prow, null), 0.5);
    }

    function test_boolean_null_constants() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        $f = $this->formula("true");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), true);
        $f = $this->formula("false");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), false);
        $f = $this->formula("null");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), null);
    }

    function test_arithmetic() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        xassert_eqq($this->formula("3 + 5")->prepare()->eval($prow, null), 8);
        xassert_eqq($this->formula("10 - 3")->prepare()->eval($prow, null), 7);
        xassert_eqq($this->formula("2 * 4")->prepare()->eval($prow, null), 8);
        xassert_eqq($this->formula("9 / 3")->prepare()->eval($prow, null), 3);
        xassert_eqq($this->formula("3+5")->prepare()->eval($prow, null), 8);
    }

    function test_number_not_split_from_alpha() {
        // "3x" should NOT parse as number 3 then identifier x;
        // the whole token should be treated as a single unknown identifier
        $f = $this->formula("3x");
        xassert(!$f->ok());
        $f = $this->formula("3.5x");
        xassert(!$f->ok());
        $f = $this->formula(".5x");
        xassert(!$f->ok());
        $f = $this->formula("10abc");
        xassert(!$f->ok());
    }

    function test_number_space_separation() {
        // Numbers separated from identifiers by space/operator should work
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        $f = $this->formula("3 + 5");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), 8);
    }

    function test_setup_reviews() {
        // Use papers 19 and 20 which have no pre-existing assignments
        save_review(19, $this->u_lixia, [
            "ovemer" => 4, "revexp" => 2, "ready" => true
        ]);
        save_review(19, $this->u_mjh, [
            "ovemer" => 5, "revexp" => 3, "ready" => true
        ]);
        save_review(19, $this->u_floyd, [
            "ovemer" => 3, "revexp" => 1, "ready" => true
        ]);
        save_review(20, $this->u_lixia, [
            "ovemer" => 2, "revexp" => 1, "ready" => true
        ]);
        save_review(20, $this->u_mjh, [
            "ovemer" => 5, "revexp" => 3, "ready" => true
        ]);
    }

    function test_field_reference() {
        // ovemer is the search keyword for "Overall merit" (s01)
        $f = $this->formula("avg(ovemer)");
        xassert($f->ok());
        $prow = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Paper 19 ovemer scores: 4, 5, 3 => avg 4.0
        xassert_eqq($f->eval($prow, null), 4.0);
    }

    function test_aggregate_functions() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $p20 = $this->conf->checked_paper_by_id(20, $this->u_chair);

        // avg: paper 19 scores 4,5,3 => 4.0
        xassert_eqq($this->formula("avg(ovemer)")->prepare()->eval($p19, null), 4.0);

        // max: 5
        xassert_eqq($this->formula("max(ovemer)")->prepare()->eval($p19, null), 5);

        // min: 3
        xassert_eqq($this->formula("min(ovemer)")->prepare()->eval($p19, null), 3);

        // count: 3
        xassert_eqq($this->formula("count(ovemer)")->prepare()->eval($p19, null), 3);

        // paper 20 scores 2,5 => avg 3.5, count 2
        xassert_eqq($this->formula("avg(ovemer)")->prepare()->eval($p20, null), 3.5);
        xassert_eqq($this->formula("count(ovemer)")->prepare()->eval($p20, null), 2);
    }

    function test_formula_arithmetic_with_aggregates() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // avg(ovemer) + 1 => 4.0 + 1.0 = 5.0
        xassert_eqq($this->formula("avg(ovemer) + 1")->prepare()->eval($p19, null), 5.0);

        // max(ovemer) - min(ovemer) => 5 - 3 = 2
        xassert_eqq($this->formula("max(ovemer) - min(ovemer)")->prepare()->eval($p19, null), 2);

        // avg(ovemer) * 2 => 4.0 * 2 = 8.0
        xassert_eqq($this->formula("avg(ovemer) * 2")->prepare()->eval($p19, null), 8.0);
    }

    function test_count_with_condition() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Paper 19 ovemer scores: 4, 5, 3. Scores >= 4: two (4 and 5)
        $f = $this->formula("count(ovemer >= 4)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2);
    }

    function test_let_binding() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        $f = $this->formula("let x = avg(ovemer) in x + 1");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 5.0);

        $f = $this->formula("let y = max(ovemer) in let z = min(ovemer) in y - z");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2);

        // Multiple bindings with comma
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        $f = $this->formula("let x = 2, y = 3 in x + y");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), 5);

        $f = $this->formula("let x = 2, y = 3 in x * y");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), 6);

        // Later bindings can reference earlier ones
        $f = $this->formula("let x = 2, y = x + 1 in x * y");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), 6);

        // Multiple bindings with aggregates
        $f = $this->formula("let a = max(ovemer), b = min(ovemer) in a - b");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2);

        // Three bindings
        $f = $this->formula("let x = 1, y = 2, z = 3 in x + y + z");
        xassert($f->ok());
        xassert_eqq($f->eval($prow, null), 6);
    }

    function test_ternary() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $p20 = $this->conf->checked_paper_by_id(20, $this->u_chair);

        // avg(ovemer)=4.0 >= 4 => true => 1
        xassert_eqq($this->formula("avg(ovemer) >= 4 ? 1 : 0")->prepare()->eval($p19, null), 1);
        // avg(ovemer)=3.5 >= 4 => false => 0
        xassert_eqq($this->formula("avg(ovemer) >= 4 ? 1 : 0")->prepare()->eval($p20, null), 0);
    }

    function test_xor_operator() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);

        // ^^ returns null when both truthy, the truthy value when one is truthy,
        // false when both falsy
        xassert_eqq($this->formula("true ^^ false")->eval($prow, null), true);
        xassert_eqq($this->formula("false ^^ true")->eval($prow, null), true);
        xassert_eqq($this->formula("false ^^ false")->eval($prow, null), false);
        xassert_eqq($this->formula("true ^^ true")->eval($prow, null), null);

        // "xor" keyword works the same as ^^
        xassert_eqq($this->formula("true xor false")->eval($prow, null), true);
        xassert_eqq($this->formula("false xor true")->eval($prow, null), true);
        xassert_eqq($this->formula("false xor false")->eval($prow, null), false);
        xassert_eqq($this->formula("true xor true")->eval($prow, null), null);

        // With numeric values: returns the truthy one, null if both truthy
        xassert_eqq($this->formula("1 ^^ 0")->eval($prow, null), 1);
        xassert_eqq($this->formula("0 ^^ 1")->eval($prow, null), 1);
        xassert_eqq($this->formula("0 ^^ 0")->eval($prow, null), 0);
        xassert_eqq($this->formula("1 ^^ 1")->eval($prow, null), null);

        // In expressions
        xassert_eqq($this->formula("(3 > 2) ^^ (1 > 2)")->eval($prow, null), true);
        xassert_eqq($this->formula("(3 > 2) ^^ (1 < 2)")->eval($prow, null), null);
    }

    function test_bitwise_operators() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        xassert_eqq($this->formula("5 & 3")->eval($prow, null), 1);
        xassert_eqq($this->formula("5 | 2")->eval($prow, null), 7);
        xassert_eqq($this->formula("6 ^ 3")->eval($prow, null), 5);
        xassert_eqq($this->formula("1 << 3")->eval($prow, null), 8);
        xassert_eqq($this->formula("16 >> 2")->eval($prow, null), 4);

        // float operands truncate
        xassert_eqq($this->formula("5.5 & 3")->eval($prow, null), 1);
        xassert_eqq($this->formula("5 | 2.9")->eval($prow, null), 7);
        xassert_eqq($this->formula("1.9 << 3")->eval($prow, null), 8);
        xassert_eqq($this->formula("1 << 3.0")->eval($prow, null), 8);
        xassert_eqq($this->formula("16 >> 2.5")->eval($prow, null), 4);

        // non-integer-representable operands and negative shifts are null
        xassert_eqq($this->formula("(2 ** 100) & 1")->eval($prow, null), null);
        xassert_eqq($this->formula("1 | (2 ** 1024)")->eval($prow, null), null);
        xassert_eqq($this->formula("(2 ** 100) << 1")->eval($prow, null), null);
        xassert_eqq($this->formula("1 << (2 ** 100)")->eval($prow, null), null);
        xassert_eqq($this->formula("1 << -1")->eval($prow, null), null);
        xassert_eqq($this->formula("true & 1")->eval($prow, null), null);
    }

    function test_unary_operators() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        xassert_eqq($this->formula("-3")->prepare()->eval($prow, null), -3);
        xassert_eqq($this->formula("+3")->prepare()->eval($prow, null), 3);
        xassert_eqq($this->formula("!true")->prepare()->eval($prow, null), false);
        xassert_eqq($this->formula("not true")->prepare()->eval($prow, null), false);
    }

    function test_parenthesized_expressions() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        xassert_eqq($this->formula("(3 + 5) * 2")->prepare()->eval($prow, null), 16);
    }

    function test_identifier_separator_rules() {
        // Trailing dots: "ovemer." should parse as "ovemer" then "."
        // causing a parse error
        $f = $this->formula("avg(ovemer.)");
        xassert(!$f->ok());

        // Consecutive dots should not form a valid identifier
        $f = $this->formula("avg(ove..mer)");
        xassert(!$f->ok());
    }

    function test_review_keywords() {
        // Review keywords handled by early branches in the parser
        $f = $this->formula("count(revtype)");
        xassert($f->ok());
    }

    function test_let_binding_various_names() {
        $prow = $this->conf->checked_paper_by_id(1, $this->u_chair);
        // Single letter
        xassert_eqq($this->formula("let x = 3 in x + 2")->prepare()->eval($prow, null), 5);
        // Multi-letter
        xassert_eqq($this->formula("let abc = 3 in abc + 2")->prepare()->eval($prow, null), 5);
        // Alphanumeric
        xassert_eqq($this->formula("let x1 = 10 in x1 * 2")->prepare()->eval($prow, null), 20);
        // Underscored
        xassert_eqq($this->formula("let my_var = 7 in my_var - 1")->prepare()->eval($prow, null), 6);
        // Nested let
        xassert_eqq($this->formula("let a = 1 in let b = 2 in a + b")->prepare()->eval($prow, null), 3);
    }

    function test_let_binding_with_aggregates() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Bind an aggregate result
        $f = $this->formula("let m = avg(ovemer) in m * 10");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 40.0);
    }

    function test_number_in_expressions() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Number followed by operator then function call
        xassert_eqq($this->formula("3 + avg(ovemer)")->prepare()->eval($p19, null), 7.0);
        xassert_eqq($this->formula("3+avg(ovemer)")->prepare()->eval($p19, null), 7.0);
        xassert_eqq($this->formula("10 - avg(ovemer)")->prepare()->eval($p19, null), 6.0);
        // Decimal in expression
        xassert_eqq($this->formula(".5 * avg(ovemer)")->prepare()->eval($p19, null), 2.0);
        xassert_eqq($this->formula("3.5 + .5")->prepare()->eval($p19, null), 4.0);
    }

    function test_dot_hyphen_separator() {
        // Dot followed by hyphen should not be valid within an identifier
        $f = $this->formula("avg(foo.-bar)");
        xassert(!$f->ok());
    }

    function test_quoted_field_reference() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $f = $this->formula("avg(\"Overall merit\")");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 4.0);
    }

    function test_any_all_aggregates() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Paper 19 scores: 4, 5, 3. All >= 3? yes. All >= 4? no.
        $f = $this->formula("all(ovemer >= 3)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), true);

        $f = $this->formula("all(ovemer >= 4)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), false);

        // Any >= 5? yes (score 5).
        $f = $this->formula("any(ovemer >= 5)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), true);

        // Any >= 6? no.
        $f = $this->formula("any(ovemer >= 6)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), false);
    }

    function test_all_aggregate_counts_valueless_elements() {
        // `all` counts an element with no value against the result: most PC
        // members express no preference, so `all.pc(pref > 0)` is false. That
        // must not depend on where the valueless elements fall in the loop --
        // an accumulator that stays null until the first element with a value
        // silently skips every null ahead of it.
        $conf = $this->conf;
        $cids = array_keys($conf->viewable_pc_members($this->u_chair));
        xassert_gt(count($cids), 2);
        $vs = [];
        foreach ([$cids[0], $cids[count($cids) - 1]] as $cid) {
            $conf->qe("delete from PaperReviewPreference where paperId=1");
            $conf->qe("insert into PaperReviewPreference set paperId=1, contactId=?, preference=5", $cid);
            $p1 = $conf->checked_paper_by_id(1, $this->u_chair);
            $vs[] = $this->formula_as($this->u_chair, "all.pc(pref > 0)")->eval($p1, null);
        }
        // sole preference first in the loop, then last: same answer
        xassert_eqq($vs[0], $vs[1]);
        xassert_eqq($vs[0], false);

        // ...while over the preference collection every element has a value
        $p1 = $conf->checked_paper_by_id(1, $this->u_chair);
        xassert_eqq($this->formula_as($this->u_chair, "all.pref(pref > 0)")->eval($p1, null), true);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_sum_aggregate() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Paper 19 scores: 4, 5, 3 => sum 12
        $f = $this->formula("sum(ovemer)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 12);
    }

    function test_second_review_field() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // revexp scores: 2, 3, 1 => avg 2.0
        $f = $this->formula("avg(revexp)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2.0);
    }

    function test_camelcase_field_reference() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // OveMer is the CamelCase search keyword
        $f = $this->formula("avg(OveMer)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 4.0);
    }

    function test_expression_annotations() {
        // A formula graph heading tags each field reference with an <abbr>
        // tooltip naming the field. Regression: the annotations were always
        // empty because the top-level expression now parses with a root string
        // context, not a null one.
        $f = $this->formula("avg(OveMer) + 1");
        xassert($f->ok());
        $annos = $f->expression_annotations();
        xassert_eqq(count($annos), 1);
        xassert_eqq($annos[0]->description, "Overall merit");
        xassert_str_contains($f->annotated_expression_h(),
            'avg(<abbr title="Overall merit">OveMer</abbr>) + 1');
    }

    function test_no_reviews() {
        // Paper 21 has no reviews
        $p21 = $this->conf->checked_paper_by_id(21, $this->u_chair);
        $f = $this->formula("avg(ovemer)");
        xassert($f->ok());
        xassert_eqq($f->eval($p21, null), null);
        xassert_eqq($this->formula("count(ovemer)")->prepare()->eval($p21, null), 0);
    }

    function test_my_review_values() {
        // `my(X)` compiles the IDX_MY path, which resolves the viewer's own
        // review row directly rather than by iterating the review collection.
        $conf = $this->conf;
        $p19 = $conf->checked_paper_by_id(19, $this->u_lixia);
        xassert_eqq($this->formula_as($this->u_lixia, "my(re)")->eval($p19, null), true);
        xassert_eqq($this->formula_as($this->u_lixia, "my(cre)")->eval($p19, null), true);
        xassert_eqq($this->formula_as($this->u_lixia, "my(revround)")->eval($p19, null), 0);
        xassert_eqq($this->formula_as($this->u_lixia, "my(rewords)")->eval($p19, null), 0);

        // With no review of one's own the result is null, not some other
        // reviewer's value: paper 19 has three reviews, none of them the
        // chair's, and paper 21 has none at all.
        $p19c = $conf->checked_paper_by_id(19, $this->u_chair);
        xassert_eqq($this->formula_as($this->u_chair, "my(re)")->eval($p19c, null), false);
        xassert_eqq($this->formula_as($this->u_chair, "my(rewords)")->eval($p19c, null), null);
        $p21 = $conf->checked_paper_by_id(21, $this->u_lixia);
        xassert_eqq($this->formula_as($this->u_lixia, "my(re)")->eval($p21, null), false);
        xassert_eqq($this->formula_as($this->u_lixia, "my(revround)")->eval($p21, null), null);
        xassert_eqq($this->formula_as($this->u_lixia, "my(rewords)")->eval($p21, null), null);
    }

    function test_my_preference() {
        // `my(pref)` is the viewer's own preference, so it needs neither
        // aggregate nor individual preference rights.
        $conf = $this->conf;
        $this->seed_paper1_preferences();     // lixia 5, estrin 4
        $u_estrin = $conf->checked_user_by_email("estrin@usc.edu");
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p1l = $conf->checked_paper_by_id(1, $this->u_lixia);
        $p1e = $conf->checked_paper_by_id(1, $u_estrin);
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        xassert_eqq($this->formula_as($this->u_lixia, "my(pref)")->eval($p1l, null), 5);
        // ...including for a PC member conflicted with the paper, who has no
        // aggregate preference right at all
        xassert(!$u_estrin->can_view_preference($p1e, true));
        xassert_eqq($this->formula_as($u_estrin, "my(pref)")->eval($p1e, null), 4);
        // ...and 0 for someone who expressed none
        xassert_eqq($this->formula_as($u_marina, "my(pref)")->eval($p1m, null), 0);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_my_private_tag() {
        // `my(#_~TAG)` is the viewer's own value for a private tag
        $u = $this->u_lixia;
        $p1 = $this->conf->checked_paper_by_id(1, $u);
        foreach (["my(#_~fmyptag)", "my(tagval:_~fmyptag)", "count(#_~fmyptag)", "count.pc(my(#_~fmyptag))"] as $expr) {
            xassert(!$this->formula_as($u, $expr)->eval($p1, null));
        }

        xassert_assign($u, "paper,action,tag\n1,tag,~fmyptag#3");
        $p1 = $this->conf->checked_paper_by_id(1, $u);
        xassert_eqq($this->formula_as($u, "my(#_~fmyptag)")->eval($p1, null), 3.0);
        xassert_eqq($this->formula_as($u, "my(#_~fmyptag) + 1")->eval($p1, null), 4.0);
        xassert_eqq($this->formula_as($u, "my(tagval:_~fmyptag)")->eval($p1, null), 3.0);
        xassert_eqq($this->formula_as($u, "count(#_~fmyptag)")->eval($p1, null), 1);
        xassert_eqq($this->formula_as($this->u_chair, "my(#_~fmyptag)")->eval($p1, null), false);

        xassert_assign($u, "paper,action,tag\n1,tag,~fmyptag#clear");
    }

    function test_colon_reviewer_decoration() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // OveMer:reviewer filters to a specific reviewer's score
        // lixia gave score 4, mjh gave 5, floyd gave 3
        $f = $this->formula("OveMer:lixia");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 4);

        $f = $this->formula("OveMer:mjh");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 5);

        $f = $this->formula("OveMer:floyd");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 3);

        // Nonexistent reviewer returns null
        $f = $this->formula("OveMer:nobody");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), null);
    }

    function test_colon_reviewer_in_aggregate() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        $f = $this->formula("count(OveMer:lixia)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 1);

        $f = $this->formula("avg(OveMer:lixia)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 4.0);
    }

    function test_colon_score_value() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $p21 = $this->conf->checked_paper_by_id(21, $this->u_chair);

        // OveMer:5 — colon followed by a number is a reviewer decoration
        // (no reviewer matches "5"), so evaluates to null
        $f = $this->formula("OveMer:5");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), null);
        xassert_eqq($f->eval($p21, null), null);
    }

    function test_setup_tags() {
        // Add tags for tag formula tests
        $this->conf->qe("insert into PaperTag (paperId, tag, tagIndex) values (19,'testtag',0), (20,'testtag',1), (19,'scored',7), (20,'scored',3)");
    }

    function test_tag_formula() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $p20 = $this->conf->checked_paper_by_id(20, $this->u_chair);
        $p21 = $this->conf->checked_paper_by_id(21, $this->u_chair);

        // tag:TAGNAME returns truthy/falsy for tag presence
        $f = $this->formula("tag:testtag");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), true);
        xassert_eqq($f->eval($p20, null), 1.0);
        xassert_eqq($f->eval($p21, null), false);

        // Nonexistent tag
        $f = $this->formula("tag:nonexistent");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), false);

        // #tagname returns the tag value (tagIndex)
        $f = $this->formula("#scored");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 7.0);
        xassert_eqq($f->eval($p20, null), 3.0);
        xassert_eqq($f->eval($p21, null), false);
    }

    function test_hyphenated_field_aggregates() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $p20 = $this->conf->checked_paper_by_id(20, $this->u_chair);

        // "overall-merit" is the hyphenated form of "Overall merit" (s01)
        $f = $this->formula("avg(overall-merit)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 4.0);
        xassert_eqq($f->eval($p20, null), 3.5);

        xassert_eqq($this->formula("max(overall-merit)")->eval($p19, null), 5);
        xassert_eqq($this->formula("min(overall-merit)")->eval($p19, null), 3);
        xassert_eqq($this->formula("count(overall-merit)")->eval($p19, null), 3);
        xassert_eqq($this->formula("sum(overall-merit)")->eval($p19, null), 12);
    }

    function test_hyphenated_field_with_condition() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Scores 4, 5, 3: two >= 4
        $f = $this->formula("count(overall-merit >= 4)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2);
    }

    function test_hyphenated_field_arithmetic() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // max - min using hyphenated field name
        $f = $this->formula("max(overall-merit) - min(overall-merit)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2);

        // Ternary with hyphenated field
        $f = $this->formula("avg(overall-merit) >= 4 ? 1 : 0");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 1);
    }

    function test_hyphenated_field_let_binding() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        $f = $this->formula("let x = avg(overall-merit) in x + 1");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 5.0);
    }

    function test_hyphenated_field_reviewer_decoration() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // overall-merit:reviewer filters to a specific reviewer
        $f = $this->formula("overall-merit:lixia");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 4);

        $f = $this->formula("overall-merit:mjh");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 5);
    }

    function test_setup_alpha_scores() {
        // Change OveMer to alphabetical symbols: E=1, D=2, C=3, B=4, A=5
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01",
            "rf/1/values_text" => "E. Reject\nD. Weak reject\nC. Weak accept\nB. Accept\nA. Strong accept\n"
        ]);
        xassert($sv->execute());
    }

    function test_alpha_score_equality() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // Paper 19 scores: lixia=B(4), mjh=A(5), floyd=C(3)
        // count(OveMer == B) should find 1 review (lixia's score of 4=B)
        $f = $this->formula("count(OveMer == B)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 1);

        // count(OveMer == A) should find 1 review (mjh's score of 5=A)
        $f = $this->formula("count(OveMer == A)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 1);

        // count(OveMer == C) should find 1 review (floyd's score of 3=C)
        $f = $this->formula("count(OveMer == C)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 1);

        // count(OveMer == E) should find 0 reviews
        $f = $this->formula("count(OveMer == E)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 0);
    }

    function test_alpha_score_unknown_value() {
        // XYZ is not a valid score symbol — should error
        $f = $this->formula("count(OveMer == XYZ)");
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "XYZ");
    }

    function test_alpha_score_inequality() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // With alpha symbols (A=5 best, E=1 worst), this field has flip_relation
        // so OveMer >= B means score >= 4, i.e. lixia(4) and mjh(5)
        $f = $this->formula("count(OveMer >= B)");
        xassert($f->ok());
        xassert_eqq($f->param_names(), []);
        xassert_eqq($f->eval($p19, null), 2);

        // OveMer < C means score < 3, i.e. nobody (scores are 3,4,5)
        $f = $this->formula("count(OveMer < C)");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 0);

        // Quoted symbols work too
        $f = $this->formula("count(OveMer >= \"B\")");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 2);

        // OveMer < C means score < 3, i.e. nobody (scores are 3,4,5)
        $f = $this->formula("count(OveMer < \"C\")");
        xassert($f->ok());
        xassert_eqq($f->eval($p19, null), 0);
    }

    function test_alpha_score_aggregates() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        // avg/min/max still return numeric values
        xassert_eqq($this->formula("avg(OveMer)")->prepare()->eval($p19, null), 4.0);
        xassert_eqq($this->formula("max(OveMer)")->prepare()->eval($p19, null), 5);
        xassert_eqq($this->formula("min(OveMer)")->prepare()->eval($p19, null), 3);
    }

    function test_restore_numeric_scores() {
        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01",
            "rf/1/values_text" => "1. Reject\n2. Weak reject\n3. Weak accept\n4. Accept\n5. Strong accept\n"
        ]);
        xassert($sv->execute());
    }

    function test_toposort_independent() {
        // No dependencies: all nodes in sorted order
        $order = Toposort::sort([
            "a" => [], "b" => [], "c" => []
        ]);
        xassert_eqq($order, ["a", "b", "c"]);
    }

    function test_toposort_chain() {
        // a depends on b, b depends on c => order: c, b, a
        $order = Toposort::sort([
            "a" => ["b"], "b" => ["c"], "c" => []
        ]);
        xassert_eqq($order, ["c", "b", "a"]);
    }

    function test_toposort_diamond() {
        // d depends on b and c; b and c depend on a
        $order = Toposort::sort([
            "a" => [], "c" => ["a"], "b" => ["a"], "d" => ["b", "c"]
        ]);
        xassert_eqq($order, ["a", "c", "b", "d"]);
    }

    function test_toposort_cycle() {
        // a -> b -> a is a cycle
        $order = Toposort::sort([
            "a" => ["b"], "b" => ["a"]
        ]);
        xassert_eqq($order, []);
    }

    function test_toposort_partial_cycle() {
        // c is independent, a and b form a cycle
        $order = Toposort::sort([
            "a" => ["b"], "b" => ["a"], "c" => []
        ]);
        xassert_eqq($order, ["c"]);
    }

    function test_toposort_external_dep() {
        // dependency on name not in the graph is ignored
        $order = Toposort::sort([
            "a" => ["external"], "b" => []
        ]);
        xassert_eqq($order, ["a", "b"]);
    }

    function test_param_basic() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // Create a formula with a param
        $config = (new FormulaConfig)
            ->add_param("x", Fexpr::FNUMERIC);
        $f = Formula::make($this->u_chair, "x + 1", $config);
        xassert($f->ok());
        $f->bind("x", 10);
        $f->prepare();
        xassert_eqq($f->eval($p19, null), 11);

        // Change param value
        $f->bind("x", 20);
        xassert_eqq($f->eval($p19, null), 21);
    }

    function test_deferred_formula() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // Create a deferred formula
        $config = (new FormulaConfig)->set_deferred(true);
        $f = Formula::make($this->u_chair, "x + 1", $config);
        // Before finalize, format is unknown
        xassert_eqq($f->format(), Fexpr::FUNKNOWN);

        // Finalize with numeric format
        $f->set_param_format("x", Fexpr::FNUMERIC);
        $f->finalize();
        xassert($f->ok());
        xassert_eqq($f->format(), Fexpr::FNUMERIC);

        // Set param and eval
        $f->bind("x", 5);
        $f->prepare();
        xassert_eqq($f->eval($p19, null), 6);
    }

    function test_formulaset_basic() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // x = avg(OveMer) (no deps)
        // z = x ** 2      (depends on x)
        // y = z + 1       (depends on z)
        list($ok, $fmap) = $this->formula_set([
            "x" => "avg(OveMer)",
            "y" => "z + 1",
            "z" => "x ** 2"
        ]);
        xassert($ok);
        // Eval order: x first (no deps), then z (depends on x), then y (depends on z)
        xassert_eqq(array_keys($fmap), ["x", "z", "y"]);

        // Evaluate in order, threading results
        $x = $fmap["x"]->eval($p19, null);
        xassert_eqq($x, 4.0);

        $fmap["z"]->bind("x", $x);
        $z = $fmap["z"]->eval($p19, null);
        xassert_eqq($z, 16.0);

        $fmap["y"]->bind("z", $z);
        $y = $fmap["y"]->eval($p19, null);
        xassert_eqq($y, 17.0);
    }

    function test_formulaset_cycle() {
        // a depends on b, b depends on a => cycle
        list($ok, $fmap) = $this->formula_set([
            "a" => "b + 1",
            "b" => "a + 1"
        ]);
        xassert(!$ok);
        xassert_eqq(array_keys($fmap), []);
    }

    function test_formulaset_independent() {
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);

        // All independent formulas
        list($ok, $fmap) = $this->formula_set([
            "a" => "avg(OveMer)",
            "b" => "max(OveMer)",
            "c" => "3 + 5"
        ]);
        xassert($ok);
        xassert_eqq($fmap["a"]->eval($p19, null), 4.0);
        xassert_eqq($fmap["b"]->eval($p19, null), 5);
        xassert_eqq($fmap["c"]->eval($p19, null), 8);
    }

    function test_formulaset_different_paper() {
        $p20 = $this->conf->checked_paper_by_id(20, $this->u_chair);

        list($ok, $fmap) = $this->formula_set([
            "x" => "avg(OveMer)",
            "y" => "x * 2"
        ]);
        xassert($ok);

        $x = $fmap["x"]->eval($p20, null);
        xassert_eqq($x, 3.5);

        $fmap["y"]->bind("x", $x);
        xassert_eqq($fmap["y"]->eval($p20, null), 7.0);
    }

    function test_graph_parse_datasets_t() {
        // a global `t` applies to every series
        $ds = FormulaGraph::parse_datasets(TestQreq::get(["q" => "1", "t" => "s"]));
        xassert_eqq(count($ds), 1);
        xassert_eqq($ds[0]->t, "s");

        // a per-series `t{i}` overrides the global `t`; series without one fall
        // back to the global value
        $ds = FormulaGraph::parse_datasets(TestQreq::get([
            "q1" => "1", "t1" => "all", "q2" => "2", "t" => "s"
        ]));
        xassert_eqq(count($ds), 2);
        xassert_eqq($ds[0]->t, "all");
        xassert_eqq($ds[1]->t, "s");

        // no `t` leaves the collection unset (null), so PaperSearch picks its default
        $ds = FormulaGraph::parse_datasets(TestQreq::get(["q" => "1"]));
        xassert_eqq($ds[0]->t, null);
    }

    /** @param string $gtype
     * @param ?string $fy
     * @param string $style
     * @return string */
    private function graph_style_json($gtype, $fy, $style) {
        $fg = new FormulaGraph($this->u_chair, $gtype, "pid", $fy);
        $fg->add_dataset(new FormulaGraphDataset("1-10", "s", $style, ""));
        $j = $fg->graph_json([]);
        xassert(!empty($j["data"]));
        return json_encode($j["data"], JSON_UNESCAPED_SLASHES);
    }

    function test_graph_dataset_style() {
        foreach ([["scatter", "pid"], ["cdf", null], ["bar", "sum(1)"], ["box", "pid"]] as list($gt, $fy)) {
            // known background styles are canonicalized
            xassert_str_contains($this->graph_style_json($gt, $fy, "tag-red"), "\"tag-red\"");
            xassert_str_contains($this->graph_style_json($gt, $fy, "tag-grey"), "\"tag-gray\"");
            xassert_str_contains($this->graph_style_json($gt, $fy, "tag-RGB-0f0"), "\"tag-rgb-00ff00\"");

            // other styles act like `default`
            $default = $this->graph_style_json($gt, $fy, "default");
            foreach (["tag-weight-1,html{background:url(//example.com/x)}/*",
                      "tag-font-x{}", "tag-weight-700", "tag-bold",
                      "tag-red tag-blue", "tag-red\n", "red", "hidden"] as $style) {
                xassert_eqq($this->graph_style_json($gt, $fy, $style), $default);
            }
        }
    }

    /** @param string $fx
     * @param string $fy
     * @param ?string $t
     * @return int number of plotted values */
    private function graph_point_count($fx, $fy, $t) {
        $fg = new FormulaGraph($this->u_chair, "scatter", $fx, $fy);
        $fg->add_dataset(new FormulaGraphDataset("", $t, "", ""));
        $fg->prepare();
        $data = $fg->graph_json([])["data"];
        $n = 0;
        array_walk_recursive($data, function () use (&$n) { ++$n; });
        return $n;
    }

    /** @return int number of plotted submissions */
    private function graph_pid_count($t) {
        return $this->graph_point_count("pid", "pid", $t);
    }

    function test_graph_t_filters_results() {
        // Unsubmit paper 1 so it leaves the `s` (submitted) collection but stays
        // in `all`; the plotted set then differs by exactly that paper, proving
        // the dataset's `t` reaches the underlying search.
        $saved = $this->conf->fetch_ivalue("select timeSubmitted from Paper where paperId=1");
        $this->conf->qe("update Paper set timeSubmitted=0 where paperId=1");

        $all = $this->graph_pid_count("all");
        $submitted = $this->graph_pid_count("s");
        xassert($submitted > 0);
        xassert_eqq($submitted, $all - 1);

        $this->conf->qe("update Paper set timeSubmitted=? where paperId=1", $saved);
    }

    function test_graph_type_prefix() {
        foreach (["dot", "dots", "dotplot"] as $s) {
            xassert_eqq(FormulaGraph::graph_type_prefix($s), [FormulaGraph::GT_DOT, $s]);
        }
        foreach (["ldot", "ldots", "ldotplot", "dotlabel", "dotlabels",
                  "dotlabelplot", "numdot", "numdots", "numdotplot"] as $s) {
            xassert_eqq(FormulaGraph::graph_type_prefix($s), [FormulaGraph::GTS_LDOT, $s]);
        }
        // `ldot` is a distinct type, but shares DOT's bit so that everything
        // keyed on DOT (highlighting, for one) applies to it too
        xassert_neqq(FormulaGraph::GTS_LDOT, FormulaGraph::GT_DOT);
        xassert(FormulaGraph::GTS_LDOT & FormulaGraph::GT_DOT);
        xassert_eqq(FormulaGraph::GTS_LDOT & (FormulaGraph::GT_CDF | FormulaGraph::GT_BARCHART | FormulaGraph::GT_BOXPLOT | FormulaGraph::GT_SCATTER), 0);
        xassert_eqq(FormulaGraph::graph_type_prefix("ldotty"), null);
        xassert_eqq(FormulaGraph::graph_type_prefix("numdotty"), null);
    }

    /** A formula that mixes review and PC data graphs per PC member, as two
     * such formulas do together. */
    function test_graph_mixed_index_formula() {
        $mixed = Fexpr::IDX_PC | Fexpr::IDX_REVIEW;
        xassert_eqq(Formula::combine_index_types($this->u_chair, $mixed), Fexpr::IDX_PC);
        xassert_eqq(Formula::combine_index_types($this->u_chair, Fexpr::IDX_PC, Fexpr::IDX_REVIEW), Fexpr::IDX_PC);
        foreach (["cdf", "scatter"] as $gt) {
            foreach (["re + 0*pcconf", "re + pcconf"] as $fx) {
                $fg = new FormulaGraph($this->u_chair, $gt, $fx, $gt === "scatter" ? "pid" : null);
                $fg->add_dataset(new FormulaGraphDataset("", "s", "", ""));
                xassert($fg->prepare(), "{$gt} {$fx}");
                $j = $fg->graph_json([]);
                $n = 0;
                array_walk_recursive($j["data"], function () use (&$n) { ++$n; });
                xassert($n > 0, "{$gt} {$fx}");
            }
        }
    }

    function test_graph_combined_variance_keeps_precision() {
        // a per-review X axis combines Y values per X; variance is
        // shift-invariant there too
        foreach (["var", "var_samp", "stddev", "stddev_samp"] as $fn) {
            $ys = [];
            foreach (["OveMer", "OveMer + 1000000000.5"] as $arg) {
                $fg = new FormulaGraph($this->u_chair, "scatter", "OveMer * 0", "{$fn}({$arg})");
                $fg->add_dataset(new FormulaGraphDataset("", "s", "", ""));
                xassert($fg->prepare(), "{$fn}({$arg})");
                $data = json_decode(json_encode($fg->graph_json([])["data"]));
                xassert_eqq(count($data), 1, "{$fn}({$arg})");
                $ys[] = $data[0][1] ?? null;
            }
            xassert(is_numeric($ys[0]) && $ys[0] > 0, "{$fn}: " . json_encode($ys));
            xassert(is_numeric($ys[1]) && abs($ys[1] - $ys[0]) < 1e-6, "{$fn}: " . json_encode($ys));
        }
    }

    function test_graph_ldot() {
        // `ldot` plots like `dot`; the JS labels each dot with its pid.
        // `numdot` is the old spelling and still works
        foreach ([["dot", "dot"], ["ldot", "ldot"], ["ldots", "ldot"],
                  ["dotlabel", "ldot"], ["numdot", "ldot"]] as $st) {
            $fg = new FormulaGraph($this->u_chair, $st[0], "pid", "pid");
            $fg->add_dataset(new FormulaGraphDataset("", "all", "", ""));
            $fg->prepare();
            $j = $fg->graph_json([]);
            xassert_eqq($j["gtype"], $st[1]);
            xassert_eqq($j["data_format"], "style_xyi");
            $n = 0;
            array_walk_recursive($j["data"], function () use (&$n) { ++$n; });
            xassert($n > 0);
        }

        // the type may also arrive as a prefix on the Y axis formula
        $fg = new FormulaGraph($this->u_chair, null, "pid", "ldot pid");
        $fg->add_dataset(new FormulaGraphDataset("", "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->graph_json([])["gtype"], "ldot");
        xassert_eqq($fg->fy->expression, "pid");
    }

    function test_graph_x_formula_split() {
        // `x` splits into formulas at top-level semicolons
        foreach ([
            ["pid", "pid"], ["pid; OveMer", "pid; OveMer"],
            ["  pid ;; OveMer ; ", "pid ; OveMer "], ["pid; ; OveMer", "pid; ; OveMer"],
            ["max(pid; 1); OveMer", "max(pid; 1); OveMer"]
        ] as $t) {
            $fg = new FormulaGraph($this->u_chair, "cdf", $t[0], null);
            xassert_eqq(html_entity_decode(strip_tags($fg->annotated_fx_expression_h())), $t[1], $t[0]);
        }

        // the number of formulas is limited
        $fg = new FormulaGraph($this->u_chair, "cdf", str_repeat("pid; ", FormulaGraph::MAX_FX + 10), null);
        xassert_eqq(html_entity_decode(strip_tags($fg->annotated_fx_expression_h())), join("; ", array_fill(0, FormulaGraph::MAX_FX, "pid")));
        xassert_str_contains($fg->full_feedback_text(), "Too many formulas");

        // stray separators and closers are errors in their formula
        foreach (["pid,", ",", ")", "]", "}", "pid, OveMer", "pid); OveMer"] as $fx) {
            $fg = new FormulaGraph($this->u_chair, "cdf", $fx, null);
            xassert($fg->has_error(), $fx);
            xassert_le(count(explode("; ", html_entity_decode(strip_tags($fg->annotated_fx_expression_h())))), 2, $fx);
        }
    }

    function test_graph_types_have_renderers() {
        // every graph type the server sends names a grapher in graph.js
        $js = file_get_contents(SiteLoader::resolve("scripts/graph.js"));
        foreach ([["scatter", "pid", "pid"], ["dot", "pid", "pid"], ["ldot", "pid", "pid"],
                  ["cdf", "pid", ""], ["ogive", "pid", ""], ["cdffreq", "pid", ""], ["bar", "pid", "count"],
                  ["fraction", "pid", "count"], ["box", "pid", "pid"]] as $t) {
            $fg = new FormulaGraph($this->u_chair, $t[0], $t[1], $t[2]);
            $fg->add_dataset(new FormulaGraphDataset("", "all", "", ""));
            $fg->prepare();
            $gtype = $fg->graph_json([])["gtype"] ?? null;
            xassert(is_string($gtype) && $gtype !== "blank", $t[0]);
            xassert(preg_match('/^    ' . preg_quote($gtype) . ': \{$/m', $js) === 1, "{$t[0]} → {$gtype}");
        }
        foreach (["ogive", "cumfreq", "cdffreq", "cumulativefrequency"] as $name) {
            xassert_eqq(FormulaGraph::graph_type_prefix($name)[0] ?? null, FormulaGraph::GTS_OGIVE, $name);
        }
        xassert_eqq(FormulaGraph::graph_type_prefix("cdf")[0] ?? null, FormulaGraph::GT_CDF);
    }

    /** @param string $gtype
     * @param string $fx
     * @param string $fy
     * @return array */
    private function graph_json_array($gtype, $fx, $fy) {
        $fg = new FormulaGraph($this->u_chair, $gtype, $fx, $fy);
        $fg->add_dataset(new FormulaGraphDataset("", "all", "", ""));
        xassert($fg->prepare());
        return json_decode(json_encode($fg->graph_json([])), true);
    }

    /** @param string $fx
     * @param string $fy
     * @return array<int|string,list> bar `[x, y, ids]` triples indexed by x */
    private function bars_by_x($fx, $fy) {
        $bars = [];
        foreach ($this->graph_json_array("bars", $fx, $fy)["data"] as $bar) {
            $bars[$bar[0]] = $bar;
        }
        return $bars;
    }

    function test_graph_bars_combine_aggregates() {
        // A bar chart splits the Y formula into a per-review extractor and a
        // combiner. The chart must iterate over reviews even when the formula
        // is an expression over aggregates rather than a single aggregate.
        // Paper 19 ovemer scores: 4, 5, 3; paper 20: 2, 5.
        $bars = $this->bars_by_x("pid", "sum(ovemer)/count(ovemer)");
        xassert_eqq($bars[19][1], 4);
        xassert_eqq($bars[19][2], ["19A", "19B", "19C"]);
        xassert_eqq($bars[20][1], 3.5);
        xassert_eqq($bars[20][2], ["20A", "20B"]);

        $bars = $this->bars_by_x("pid", "sum(ovemer)");
        xassert_eqq($bars[19][1], 12);
        xassert_eqq($bars[20][1], 7);
    }

    function test_graph_bars_mixed_index_types() {
        // lixia, mjh, floyd reviewed paper 19; lixia and mjh reviewed paper 20
        $conf = $this->conf;
        foreach (["lixia@cs.ucla.edu" => 2, "mjh@isi.edu" => -1, "floyd@ee.lbl.gov" => 3] as $email => $pref) {
            $cid = $conf->checked_user_by_email($email)->contactId;
            $conf->qe("insert into PaperReviewPreference (paperId, contactId, preference) values (19, ?, ?), (20, ?, ?)",
                $cid, $pref, $cid, -$pref);
        }

        // Aggregates over reviews and over preferences in one Y formula:
        // paper 19 = (4+5+3) + (2-1+3), paper 20 = (2+5) + (-2+1-3)
        $bars = $this->bars_by_x("pid", "sum(ovemer)+sum(pref)");
        xassert_eqq($bars[19][1], 16);
        xassert_eqq($bars[20][1], 3);

        // X indexed by PC member, Y by review: the extractor must be compiled
        // against the chart's index type (PC members), not the aggregate's own
        $bars = $this->bars_by_x("pref", "sum(ovemer)");
        xassert_eqq($bars[2][1], 4);      // lixia on paper 19
        xassert_eqq($bars[-2][1], 2);     // lixia on paper 20
        xassert_eqq($bars[-1][1], 5);     // mjh on paper 19
        xassert_eqq($bars[1][1], 5);      // mjh on paper 20
        xassert_eqq($bars[3][1], 3);      // floyd on paper 19
        xassert_eqq($bars[-3][1], null);  // floyd did not review paper 20

        $conf->qe("delete from PaperReviewPreference where paperId in (19, 20)");
    }

    function test_graph_bars_xorder() {
        // `sort F` orders the X axis by F. For a bar chart with no review
        // index, F is evaluated per paper, not through the extractor/combiner.
        $j = $this->graph_json_array("bars", "sort -pid", "sum(1)");
        $order = $j["x"]["order"];
        $values = $j["x"]["order_values"];
        xassert_eqq(count($order), count($values));
        xassert(count($order) > 1);
        for ($i = 0; $i !== count($order); ++$i) {
            xassert_eqq($values[$i], -$order[$i]);
            xassert($i === 0 || $order[$i] < $order[$i - 1]);
        }

        // An aggregate order formula works too: papers with scores sort after
        // papers without, in increasing score order
        $j = $this->graph_json_array("bars", "sort avg(ovemer)", "sum(1)");
        $vmap = array_combine($j["x"]["order"], $j["x"]["order_values"]);
        xassert_eqq($vmap[20], 3.5);
        xassert_eqq($vmap[19], 4);
        $last = null;
        foreach ($j["x"]["order_values"] as $v) {
            xassert($v === null ? $last === null : $last === null || $v >= $last);
            $last = $v;
        }
        xassert_eqq(array_slice($j["x"]["order"], -2), [20, 19]);
    }

    /** @param FormulaGraph $fg
     * @return array{array,list<string>} graph JSON plus any PHP warnings raised */
    private function graph_json_and_warnings($fg) {
        $warnings = [];
        set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$warnings) {
            $warnings[] = "{$errstr} @ " . basename($errfile) . ":{$errline}";
            return true;
        });
        try {
            $j = json_decode(json_encode($fg->graph_json([])), true);
        } finally {
            restore_error_handler();
        }
        '@phan-var-force array $j';
        return [$j, $warnings];
    }

    function test_graph_count_function_is_not_a_graph_type() {
        // `count` names the bar-chart type only when it stands alone;
        // `count(...)` is the formula function
        xassert_eqq(FormulaGraph::graph_type_prefix("count(ovemer)"), null);
        xassert_eqq(FormulaGraph::graph_type_prefix("count ovemer"), [FormulaGraph::GT_BARCHART, "count "]);
        xassert_eqq(FormulaGraph::graph_type_prefix("bars(ovemer)"), null);

        $fg = new FormulaGraph($this->u_chair, null, "pid", "count(ovemer)");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->gtype_json(), "scatter");
        xassert_eqq($fg->fy->expression, "count(ovemer)");
        [$j, $warnings] = $this->graph_json_and_warnings($fg);
        xassert_eqq($warnings, []);
        xassert_eqq($j["data"], ["none" => [[19, 3, 19], [20, 2, 20]]]);
    }

    function test_graph_bars_error_with_noncombinable_y() {
        // An X-axis error must not leave a bar chart's Y formula in the
        // combining path, where a per-review formula has no extractor
        foreach ([["", "ovemer"], ["", "reviewer"], ["ovemer", "bogus"], ["bogus", "pref"]] as [$fx, $fy]) {
            $fg = new FormulaGraph($this->u_chair, "bars", $fx, $fy);
            $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
            xassert(!$fg->prepare());
            [$j, $warnings] = $this->graph_json_and_warnings($fg);
            xassert_eqq($warnings, []);
            xassert_eqq($j["gtype"], "blank");
            xassert_eqq($j["data"], []);
        }
    }

    function test_graph_bare_review_value_cannot_combine() {
        // A formula that reads a per-review value outside any aggregate has
        // nothing to extract, so it must not claim combiner support (even
        // when it never touches the paper, as `reviewer` does not)
        foreach (["reviewer", "pref", "ovemer", "re:pc", "revtype"] as $e) {
            xassert(!Formula::make_indexed($this->u_chair, $e)->support_combiner());
        }
        foreach (["count(ovemer)", "sum(pref)", "avg(ovemer)/count(ovemer)", "1"] as $e) {
            xassert(Formula::make_indexed($this->u_chair, $e)->support_combiner());
        }

        // so a scatterplot of one review value against another stays a
        // per-review scatterplot
        $fg = new FormulaGraph($this->u_chair, null, "ovemer", "reviewer");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->gtype_json(), "scatter");
        [$j, $warnings] = $this->graph_json_and_warnings($fg);
        xassert_eqq($warnings, []);
        $ids = array_map(function ($pt) { return $pt[2]; }, $j["data"]["none"]);
        sort($ids);
        xassert_eqq($ids, ["19A", "19B", "19C", "20A", "20B"]);
        $u_lixia_point = array_values(array_filter($j["data"]["none"], function ($pt) { return $pt[2] === "19A"; }));
        xassert_eqq($u_lixia_point[0][0], 4);
        xassert_eqq($u_lixia_point[0][1], $this->u_lixia->contactId);

        // and a bar chart of it is rejected rather than evaluated
        $fg = new FormulaGraph($this->u_chair, "bars", "pid", "reviewer");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert(!$fg->prepare());
        xassert_str_contains($fg->full_feedback_text(), "Y axis formula incompatible with this chart type");
    }

    function test_graph_review_type_under_pc_index() {
        // `re:pc` (review type ≥ PC) looks up the current PC member's review
        // when evaluated under a PC index; the review must be looked up
        // before its metadata visibility is tested
        $f = Formula::make_indexed($this->u_chair, "re:pc");
        $f->set_external_index_type(Fexpr::IDX_PC);
        $f->prepare();
        $p19 = $this->conf->checked_paper_by_id(19, $this->u_chair);
        $warnings = [];
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            $warnings[] = $errstr;
            return true;
        });
        try {
            $v_lixia = $f->eval($p19, $this->u_lixia);
            $v_chair = $f->eval($p19, $this->u_chair);
        } finally {
            restore_error_handler();
        }
        xassert_eqq($warnings, []);
        '@phan-var-force mixed $v_lixia';
        '@phan-var-force mixed $v_chair';
        xassert_eqq($v_lixia, true);      // lixia reviewed paper 19
        xassert_eqq($v_chair, null);      // the chair did not

        // the same lookup happens when a PC-indexed chart uses the formula:
        // lixia 2 / mjh -1 / floyd 3 on paper 19, lixia -2 / mjh 1 on 20
        $conf = $this->conf;
        foreach (["lixia@cs.ucla.edu" => 2, "mjh@isi.edu" => -1, "floyd@ee.lbl.gov" => 3] as $email => $pref) {
            $cid = $conf->checked_user_by_email($email)->contactId;
            $conf->qe("insert into PaperReviewPreference (paperId, contactId, preference) values (19, ?, ?), (20, ?, ?)",
                $cid, $pref, $cid, -$pref);
        }
        $fg = new FormulaGraph($this->u_chair, "bars", "re:pc", "sum(pref)");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert($fg->prepare());
        [$j, $warnings] = $this->graph_json_and_warnings($fg);
        xassert_eqq($warnings, []);
        $bars = [];
        foreach ($j["data"] as $bar) {
            $bars[json_encode($bar[0])] = $bar[1];
        }
        xassert_eqq($bars["true"], 3);
        $conf->qe("delete from PaperReviewPreference where paperId in (19, 20)");
    }

    function test_graph_pc_index_hides_review_identity() {
        // A PC-indexed graph drops a PC member's element from a dataset its
        // review fails. A viewer who may not see who reviews a paper must not
        // learn it that way: hide the identity and the element behaves like
        // "no review", so it stays in every dataset.
        $conf = $this->conf;
        $p19 = $conf->checked_paper_by_id(19, $conf->root_user());
        $revcids = [];
        foreach ($p19->reviews_as_list() as $rrow) {
            $revcids[$rrow->contactId] = true;
        }
        // two unconflicted non-chair PC members who do not review #19
        $extra = [];
        foreach ($conf->pc_members() as $p) {
            if (!$p->privChair
                && !$p19->has_conflict($p)
                && !isset($revcids[$p->contactId])) {
                $extra[] = $p;
            }
            if (count($extra) === 2) {
                break;
            }
        }
        xassert_eqq(count($extra), 2);
        [$drafter, $viewer] = $extra;

        // #19 already has complete reviews; assign one more, left unsubmitted
        xassert_assign($this->u_chair, "paper,action,user\n19,review,{$drafter->email}\n");
        $old_viewrevid = $conf->setting("viewrevid");
        $conf->save_refresh_setting("viewrevid", Conf::VIEWREV_AFTERREVIEW);

        // a `reviewer`-indexed `re:complete` bar chart drops the member whose
        // review of #19 is not complete; does the drafter still cover #19?
        $drafter_covers_19 = function (Contact $user) use ($drafter) {
            $fg = new FormulaGraph($user, "bars", "reviewer", "sum.pc(1)");
            $fg->add_dataset(new FormulaGraphDataset("19 re:complete", "s", "", ""));
            xassert($fg->prepare());
            // each bar serializes as [x, y, ids, ...]
            [$j] = $this->graph_json_and_warnings($fg);
            foreach ($j["data"] as $bar) {
                if ($bar[0] == $drafter->contactId
                    && in_array(19, array_map("intval", $bar[2] ?? []), true)) {
                    return true;
                }
            }
            return false;
        };

        // the chair sees the drafter's review is incomplete, so #19 leaves the
        // drafter's bar
        xassert(!$drafter_covers_19($this->u_chair));
        // the hidden viewer must not learn that: with the review's author
        // hidden, the drafter's element behaves like "no review" and keeps #19
        xassert($drafter_covers_19($viewer));

        $conf->save_refresh_setting("viewrevid", $old_viewrevid);
        xassert_assign($this->u_chair, "paper,action,user\n19,clearreview,{$drafter->email}\n");
    }

    function test_graph_explains_empty_data() {
        // A search that matches nothing plots nothing; say so rather than
        // rendering a blank chart.
        $fg = new FormulaGraph($this->u_chair, "scatter", "pid", "pid");
        $fg->add_dataset(new FormulaGraphDataset("12345", "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->graph_json([])["data"], []);
        xassert_eqq($fg->full_feedback_text(), "No data to graph\n");
    }

    function test_graph_explains_axes_that_never_coexist() {
        // Split the scored reviews between rounds R1 and R2, then restrict
        // OveMer to R1 and RevExp to R2. No review is in both rounds, so a
        // scatterplot of one field against the other is necessarily empty --
        // the situation a conference hits when it reviews in rounds with
        // different forms. Restricting a field also clears its out-of-round
        // scores, so save the review rows and put them back afterwards.
        $saved = Dbl::fetch_rows($this->conf->dblink,
            "select reviewId, reviewRound, s01, s02 from PaperReview");
        $scored = array_values(array_filter($saved, function ($row) {
            return $row[2] !== "0" && $row[3] !== "0";
        }));
        xassert(count($scored) >= 2);
        $rids = array_map(function ($row) { return (int) $row[0]; }, $scored);
        $half = intdiv(count($rids), 2);
        $this->conf->qe("update PaperReview set reviewRound=1 where reviewId?a", array_slice($rids, 0, $half));
        $this->conf->qe("update PaperReview set reviewRound=2 where reviewId?a", array_slice($rids, $half));

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01",
            "rf/1/presence" => "round:R1",
            "rf/2/id" => "s02",
            "rf/2/presence" => "round:R2"
        ]);
        xassert($sv->execute());

        // each field has values on its own
        xassert($this->graph_point_count("OveMer", "OveMer", "all") > 0);
        xassert($this->graph_point_count("RevExp", "RevExp", "all") > 0);

        // but never on the same review, and the graph explains why it is empty
        $fg = new FormulaGraph($this->u_chair, "scatter", "OveMer", "RevExp");
        $fg->add_dataset(new FormulaGraphDataset("", "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->graph_json([])["data"], []);
        xassert_eqq($fg->full_feedback_text(),
            "No review has values for both ‘OveMer’ and ‘RevExp’\n    Try ‘avg(OveMer)’ and ‘avg(RevExp)’ to compare per-submission averages.\n");

        $sv = SettingValues::make_request($this->u_chair, [
            "has_rf" => 1,
            "rf/1/id" => "s01",
            "rf/1/presence" => "all",
            "rf/2/id" => "s02",
            "rf/2/presence" => "all"
        ]);
        xassert($sv->execute());
        xassert_eqq($this->conf->checked_review_field("s01")->exists_condition(), null);
        xassert_eqq($this->conf->checked_review_field("s02")->exists_condition(), null);

        foreach ($saved as $row) {
            $this->conf->qe("update PaperReview set reviewRound=?, s01=?, s02=? where reviewId=?",
                (int) $row[1], (int) $row[2], (int) $row[3], (int) $row[0]);
        }
    }

    /** @param Contact $user
     * @param int $pid
     * @return mixed */
    private function pagecount_eval($user, $pid) {
        $f = Formula::make($user, "pagecount");
        $f->prepare();
        return $f->eval($this->conf->checked_paper_by_id($pid, $user), null);
    }

    function test_pagecount_respects_option_visibility() {
        // A user who cannot view the submission document must not be able to
        // learn its page count, either through the `pagecount` formula or the
        // `pages:` search keyword.
        $u_mgbaker = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");

        // Give paper 1 a 50-page submission PDF and cache its page count.
        $ps = new PaperStatus($this->conf->root_user());
        $ps->on_document_import(function ($dj, $dt, $pstatus) {
            if (is_string($dj->content_file ?? null) && !($dj instanceof DocumentInfo)) {
                $dj->content_file = SiteLoader::$root . "/" . $dj->content_file;
            }
        });
        xassert($ps->save_paper_json(json_decode("{\"id\":1,\"submission\":{\"content_file\":\"test/sample50pg.pdf\",\"type\":\"application/pdf\"}}")));
        xassert_paper_status($ps);
        $paper1 = $this->conf->checked_paper_by_id(1, $u_mgbaker);
        xassert_eqq($paper1->document(DTYPE_SUBMISSION)->npages(), 50);

        // mgbaker is a non-conflicted PC member, so she can normally read the
        // page count.
        xassert_eqq($this->pagecount_eval($u_mgbaker, 1), 50);
        xassert_search($u_mgbaker, "pages:>40", "1");
        xassert_search($u_mgbaker, "formula:(pagecount>40)", "1");

        // Hide the submission field behind a presence condition that paper 1
        // does not satisfy. mgbaker can still view the paper’s PDF in general,
        // but the submission option is no longer visible to her.
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "submission",
            "sf/1/presence" => "custom",
            "sf/1/condition" => "#secret"
        ]);
        xassert($sv->execute());

        $subopt = $this->conf->option_by_id(DTYPE_SUBMISSION);
        $paper1 = $this->conf->checked_paper_by_id(1, $u_mgbaker);
        xassert($u_mgbaker->can_view_pdf($paper1));
        xassert(!$u_mgbaker->can_view_option($paper1, $subopt));

        // The page count must no longer leak, through the formula...
        xassert_eqq($this->pagecount_eval($u_mgbaker, 1), null);
        // ...or through search.
        xassert_search($u_mgbaker, "pages:>40", "");
        xassert_search($u_mgbaker, "formula:(pagecount>40)", "");

        // The document and its page count still exist; they are merely hidden.
        xassert_eqq($paper1->document(DTYPE_SUBMISSION)->npages(), 50);

        // Restore the submission field and paper 1’s original document.
        $sv = SettingValues::make_request($this->u_chair, [
            "has_sf" => 1,
            "sf/1/id" => "submission",
            "sf/1/presence" => "all"
        ]);
        xassert($sv->execute());
        $ps = new PaperStatus($this->conf->root_user());
        xassert($ps->save_paper_json(json_decode('{"id":1,"submission":{"content":"%PDF-whatever"}}')));
        xassert_paper_status($ps);
    }

    function test_pdfsize_hides_final_version() {
        // Once a final version is uploaded, `Paper.size` tracks it. A viewer
        // who can read the submission PDF but not the decision (here, an
        // external reviewer whose reviews are not yet submitted) cannot view
        // the final version, so `pdfsize` -- like `pagecount` -- must report
        // the submission's size, and no other route should reveal that a
        // final version exists (i.e., that the paper was accepted).
        $conf = $this->conf;
        $old_final_open = $conf->setting("final_open");
        $old_au_seedec = $conf->setting("au_seedec");
        $old_seedec = $conf->setting("seedec");
        $old_sub_banal = $conf->setting("sub_banal");
        $old_sub_banal_data = $conf->setting_data("sub_banal");
        $conf->save_refresh_setting("final_open", 1);
        $conf->save_refresh_setting("au_seedec", 2);
        $conf->save_refresh_setting("seedec", 0);

        // Configure a submission format checker, give papers 2-4 identical
        // real PDF submissions, and check their formats while those are the
        // papers' primary documents, as viewing the paper page would: the
        // result is cached both on the document and, for a primary
        // document, on the paper row. (This test assumes papers 2-4 start
        // with no final versions.) NB The spec timestamp is never less
        // than that of `src/banal` (`FormatSpec::merge_banal`).
        $spects = max(Conf::$now - 10, (int) @filemtime(SiteLoader::resolve("src/banal")));
        $conf->save_refresh_setting("sub_banal", $spects, "letter;30");
        xassert_eqq($conf->format_spec(DTYPE_SUBMISSION)->timestamp, $spects);
        $ps = new PaperStatus($conf->root_user());
        $ps->on_document_import(function ($dj, $dt, $pstatus) {
            if (is_string($dj->content_file ?? null) && !($dj instanceof DocumentInfo)) {
                $dj->content_file = SiteLoader::$root . "/" . $dj->content_file;
            }
        });
        $cf = new CheckFormat($conf, CheckFormat::RUN_IF_NECESSARY);
        foreach ([2, 3, 4] as $pid) {
            xassert($conf->checked_paper_by_id($pid)->finalPaperStorageId <= 0);
            xassert($ps->save_paper_json(json_decode("{\"id\":{$pid},\"submission\":{\"content_file\":\"etc/sample.pdf\",\"type\":\"application/pdf\"}}")));
            xassert_paper_status($ps);
            $cf->check_document($conf->checked_paper_by_id($pid)->document(DTYPE_SUBMISSION));
            xassert($cf->check_ok());
            xassert(!$cf->has_problem());
            xassert(!$cf->need_recheck());
            xassert_eq($conf->checked_paper_by_id($pid)->pdfFormatStatus, $spects);
        }

        // Accept papers 2 and 3, leaving 4 undecided; the contact author of
        // paper 2 (only) submits a final version whose size differs from the
        // submission's.
        xassert_assign($this->u_chair, "paper,action,decision\n2,decision,accept\n3,decision,accept\n");
        $author = $conf->checked_user_by_email("micke@cdt.luth.se");
        $p2a = $conf->checked_paper_by_id(2, $author);
        xassert($p2a->has_author($author));
        xassert($author->can_view_decision($p2a));
        $ps = new PaperStatus($author);
        xassert($ps->save_paper_json(json_decode('{"id":2,"status":{"final_submitted":true},"final":{"content":"%PDF-final version of 2\n","type":"application/pdf"}}')));
        xassert_paper_status($ps);
        $p2 = $conf->checked_paper_by_id(2);
        xassert($p2->finalPaperStorageId > 1);
        xassert($p2->timeFinalSubmitted > 0);
        xassert_eq($p2->pdfFormatStatus, 0); // now describes the final version
        $sub_size = $p2->document(DTYPE_SUBMISSION)->size();
        $final_size = $p2->document(DTYPE_FINAL)->size();
        xassert_eqq($sub_size, filesize(SiteLoader::resolve("etc/sample.pdf")));
        xassert_eqq($conf->checked_paper_by_id(3)->document(DTYPE_SUBMISSION)->size(), $sub_size);
        xassert_eqq($final_size, 24);

        // An external reviewer with unsubmitted reviews can read the
        // submissions but not the decisions or the final version.
        xassert_assign($this->u_chair, "paper,action,user\n2,review,external@_.com\n3,review,external@_.com\n4,review,external@_.com\n");
        $reviewer = $conf->checked_user_by_email("external@_.com");
        xassert(!$reviewer->isPC);
        $p2 = $conf->checked_paper_by_id(2, $reviewer);
        xassert($reviewer->can_view_pdf($p2));
        xassert(!$reviewer->can_view_decision($p2));
        xassert(!$reviewer->can_view_option($p2, $conf->option_by_id(DTYPE_FINAL)));
        xassert_eqq($p2->viewable_primary_document($reviewer)->documentType, DTYPE_SUBMISSION);
        xassert_search($reviewer, ["t" => "r", "q" => ""], "2 3 4");
        xassert_search($reviewer, ["t" => "r", "q" => "dec:yes"], "");
        xassert_search($reviewer, ["t" => "r", "q" => "has:final"], "");

        // `pdfsize` reflects the submission for them...
        xassert_eqq($this->formula_as($reviewer, "pdfsize")->eval($p2, null), $sub_size);
        xassert_search($reviewer, ["t" => "r", "q" => "formula:(pdfsize={$sub_size})"], "2 3 4");
        xassert_search($reviewer, ["t" => "r", "q" => "formula:(pdfsize!={$sub_size})"], "");
        xassert_search($reviewer, ["t" => "r", "q" => "formula:(pdfsize={$final_size})"], "");

        // ...and the final version for those who can see it.
        $p2c = $conf->checked_paper_by_id(2, $this->u_chair);
        xassert_eqq($this->formula_as($this->u_chair, "pdfsize")->eval($p2c, null), $final_size);
        xassert_search($this->u_chair, "2-4 formula:(pdfsize={$final_size})", "2");
        $p2a = $conf->checked_paper_by_id(2, $author);
        xassert_eqq($this->formula_as($author, "pdfsize")->eval($p2a, null), $final_size);

        // The paper page likewise links only the submission for the reviewer.
        $pt = new PaperTable(TestQreq::get_page("paper/2")->set_user($reviewer), $p2);
        $fr = new FieldRender(FieldRender::CFHTML | FieldRender::CFPAGE, $reviewer);
        $pt->render_submission($fr, $conf->option_by_id(DTYPE_SUBMISSION));
        xassert_str_contains($fr->value, "Submission");
        xassert_not_str_contains($fr->value, "Final version");
        xassert_not_str_contains($fr->value, "final");

        // So does the title column's PDF icon on their review list: every
        // paper links its submission, indistinguishably, whether the
        // submissions pass the format checker (as cached above), fail it
        // (on the first listing, that is recomputed for each paper from
        // the checker output cached on the documents; by the second, it has
        // been cached on paper rows 3 and 4, but cannot be on 2's), or none
        // is configured...
        foreach (["letter;30", "letter;1", "letter;1", null] as $i => $spec) {
            if ($spec === null) {
                $spects = 0;
                $conf->save_refresh_setting("sub_banal", null);
            } else if ($spec !== $conf->setting_data("sub_banal")) {
                ++$spects;
                $conf->save_refresh_setting("sub_banal", $spects, $spec);
            }
            xassert_eqq($conf->format_spec(DTYPE_SUBMISSION)->timestamp, $spects);
            $pl = new PaperList("empty", new PaperSearch($reviewer, ["t" => "r", "q" => ""]));
            $pl->parse_view("title", ViewCommand::ORIGIN_MAX);
            $data = paper_list_html_cells($pl);
            $titles = [];
            foreach ([2, 3, 4] as $pid) {
                xassert_str_contains($data[$pid]["title"], "-paper{$pid}.pdf\"");
                preg_match('/<a class="ptitle.*?<\/a>(.*)/s', $data[$pid]["title"], $m);
                $titles[] = str_replace("paper{$pid}.", "paperN.", $m[1] ?? "");
            }
            xassert_eqq($titles[1], $titles[0]);
            xassert_eqq($titles[2], $titles[0]);
            $img = $i === 1 || $i === 2 ? "pdfx24.svg" : "pdf24.svg";
            xassert_str_contains($titles[0], "/images/{$img}\"");
            xassert_not_str_contains($titles[0], "need-format-check");
            if ($i === 2) {
                xassert_eq($conf->checked_paper_by_id(2)->pdfFormatStatus, 0);
                xassert_eq($conf->checked_paper_by_id(3)->pdfFormatStatus, -$spects);
                xassert_eq($conf->checked_paper_by_id(4)->pdfFormatStatus, -$spects);
            }
            // ...while the chair's list links the final version.
            $pl = new PaperList("empty", new PaperSearch($this->u_chair, "2 3"));
            $pl->parse_view("title", ViewCommand::ORIGIN_MAX);
            $data = paper_list_html_cells($pl);
            xassert_str_contains($data[2]["title"], "-final2.pdf\"");
            xassert_str_contains($data[3]["title"], "-paper3.pdf\"");
        }
        $conf->save_refresh_setting("sub_banal", $old_sub_banal, $old_sub_banal_data);

        // api/paper does not report the final version or its submission
        // time to the reviewer...
        foreach ([2, 3, 4] as $pid) {
            $prow = $conf->checked_paper_by_id($pid, $reviewer);
            $j = call_api("paper", $reviewer, ["p" => (string) $pid], $prow);
            xassert($j->ok);
            xassert(!isset($j->paper->decision));
            xassert(!isset($j->paper->final));
            xassert(!isset($j->paper->final_submitted));
            xassert(!isset($j->paper->final_submitted_at));
            xassert_eqq($j->paper->status, "submitted");
        }
        // ...but does to the chair and the author.
        foreach ([$this->u_chair, $author] as $u) {
            $j = call_api("paper", $u, ["p" => "2"], $conf->checked_paper_by_id(2, $u));
            xassert($j->ok);
            xassert_eqq($j->paper->final_submitted, true);
            xassert_eqq($j->paper->final->size, $final_size);
        }

        // Requests for the final version fail for the reviewer whether or
        // not it exists...
        foreach ([2, 3, 4] as $pid) {
            $prow = $conf->checked_paper_by_id($pid, $reviewer);
            $j = call_api("document", $reviewer, ["p" => (string) $pid, "dt" => "final"], $prow);
            xassert(!$j->ok);
        }
        // ...while the chair can download it.
        $jr = call_api_result("document", $this->u_chair, ["p" => "2", "dt" => "final"], $p2c);
        xassert_eqq($jr->response_code(), 200);

        // Restore final-submitted status, the original submissions,
        // reviews, decisions and settings. NB Paper 2 keeps its final
        // version (a required document cannot be deleted through
        // PaperStatus), now at outcome 0, as
        // `PaperStatus_Tester::test_paper_replace_document` also leaves it;
        // later tests should not depend on paper 2's primary document.
        $ps = new PaperStatus($conf->root_user());
        xassert($ps->save_paper_json(json_decode('{"id":2,"status":{"final_submitted":false}}')));
        xassert_paper_status($ps);
        xassert_eqq($conf->checked_paper_by_id(2)->timeFinalSubmitted, 0);
        xassert_assign($this->u_chair, "paper,action,user\n2,clearreview,external@_.com\n3,clearreview,external@_.com\n4,clearreview,external@_.com\n");
        xassert_assign($this->u_chair, "paper,action\n2,cleardecision\n3,cleardecision\n");
        $conf->save_refresh_setting("final_open", $old_final_open);
        $conf->save_refresh_setting("au_seedec", $old_au_seedec);
        $conf->save_refresh_setting("seedec", $old_seedec);
        foreach ([2, 3, 4] as $pid) {
            xassert($ps->save_paper_json(json_decode("{\"id\":{$pid},\"submission\":{\"content\":\"%PDF-whatever{$pid}\"}}")));
            xassert_paper_status($ps);
        }
    }

    function test_formulas_respect_option_presence() {
        // The formula terms that read submission-field values must not leak a
        // value the viewer cannot see: OptionValue_Fexpr (numeric fields),
        // RealNumberOption_Fexpr (real-number fields), and OptionPresent_Fexpr
        // (checkbox fields).
        $u_mgbaker = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        $f_calories = Formula::make($u_mgbaker, "opt:calories")->prepare();
        $f_weight = Formula::make($u_mgbaker, "opt:weight")->prepare();
        $f_vegan = Formula::make($u_mgbaker, "opt:vegan")->prepare();

        // Baseline: with the fields present on every submission, mgbaker (a
        // non-conflicted PC member) can read the values through all three terms.
        $this->install_option_fields();
        $paper1 = $this->conf->checked_paper_by_id(1, $u_mgbaker);
        xassert($u_mgbaker->can_view_option($paper1, $this->conf->option_by_id(1)));
        xassert_eqq($f_calories->eval($paper1, null), 350); // OptionValue_Fexpr
        xassert_eqq($f_weight->eval($paper1, null), 72.5);  // RealNumberOption_Fexpr
        xassert_eqq($f_vegan->eval($paper1, null), true);   // OptionPresent_Fexpr

        // Hide all three behind a presence condition paper 1 does not satisfy.
        $this->install_option_fields(["exists_if" => "#shown"]);

        // The fields remain generally visible — so they still resolve in
        // formulas — but they are no longer present on paper 1 for mgbaker.
        $paper1 = $this->conf->checked_paper_by_id(1, $u_mgbaker);
        foreach ([1, 2, 3] as $oid) {
            $opt = $this->conf->option_by_id($oid);
            xassert($u_mgbaker->can_view_some_option($opt));
            xassert(!$u_mgbaker->can_view_option($paper1, $opt));
        }

        // The stored values must no longer leak through any of the three terms.
        xassert_eqq($f_calories->eval($paper1, null), null); // OptionValue_Fexpr
        xassert_eqq($f_weight->eval($paper1, null), null);   // RealNumberOption_Fexpr
        xassert_eqq($f_vegan->eval($paper1, null), false);   // OptionPresent_Fexpr
    }

    function test_formulas_respect_option_visibility() {
        // The same three formula terms must also honor a field's `visibility`
        // setting, as opposed to a presence condition. Here the fields are
        // restricted to reviewers who can see a paper's reviews; an
        // administrator can still read them.
        $u_mgbaker = $this->conf->checked_user_by_email("mgbaker@cs.stanford.edu");
        $f_calories = Formula::make($u_mgbaker, "opt:calories")->prepare();
        $f_weight = Formula::make($u_mgbaker, "opt:weight")->prepare();
        $f_vegan = Formula::make($u_mgbaker, "opt:vegan")->prepare();

        // Baseline: with the fields visible to everyone who can see the paper,
        // mgbaker can read the values through all three terms.
        $this->install_option_fields();
        $paper1 = $this->conf->checked_paper_by_id(1);
        xassert_eqq($f_calories->eval($paper1, null), 350); // OptionValue_Fexpr
        xassert_eqq($f_weight->eval($paper1, null), 72.5);  // RealNumberOption_Fexpr
        xassert_eqq($f_vegan->eval($paper1, null), true);   // OptionPresent_Fexpr

        // Restrict all three to reviewers who can view a paper's reviews.
        $this->install_option_fields(["visibility" => "review"]);

        // mgbaker is a reviewer (so the fields still resolve in formulas) but
        // cannot see paper 1's reviews, so the fields are not visible to her
        // on paper 1.
        $paper1 = $this->conf->checked_paper_by_id(1, $u_mgbaker);
        foreach ([1, 2, 3] as $oid) {
            $opt = $this->conf->option_by_id($oid);
            xassert($u_mgbaker->can_view_some_option($opt));
            xassert(!$u_mgbaker->can_view_option($paper1, $opt));
        }

        // The values must not leak to mgbaker through any of the three terms.
        xassert_eqq($f_calories->eval($paper1, null), null); // OptionValue_Fexpr
        xassert_eqq($f_weight->eval($paper1, null), null);   // RealNumberOption_Fexpr
        xassert_eqq($f_vegan->eval($paper1, null), false);   // OptionPresent_Fexpr

        // The administrator can read the values: a `visibility` restriction,
        // unlike a presence condition, does not hide the field from admins.
        $paper1c = $this->conf->checked_paper_by_id(1, $this->u_chair);
        foreach ([1, 2, 3] as $oid) {
            xassert($this->u_chair->can_view_option($paper1c, $this->conf->option_by_id($oid)));
        }
        $f_calories = Formula::make($this->u_chair, "opt:calories")->prepare();
        $f_weight = Formula::make($this->u_chair, "opt:weight")->prepare();
        $f_vegan = Formula::make($this->u_chair, "opt:vegan")->prepare();
        xassert_eqq($f_calories->eval($paper1c, null), 350); // OptionValue_Fexpr
        xassert_eqq($f_weight->eval($paper1c, null), 72.5);  // RealNumberOption_Fexpr
        xassert_eqq($f_vegan->eval($paper1c, null), true);   // OptionPresent_Fexpr
    }

    function test_review_meta_hidden_from_pc_author() {
        // A PC member who authors a paper may read that paper's submitted
        // reviews (au_seerev), but a review's *type* and *round* are metadata
        // gated by can_view_review_meta — false for a conflicted PC-author. So
        // `revtype`/`reround` must not let them recover it, even though the
        // formulas compile (they are is_reviewer() globally).
        $conf = $this->conf;
        $mjh = $this->u_mjh;        // PC, contact-author of paper 17
        $lixia = $this->u_lixia;    // PC reviewer on paper 17 (round 1)
        $p17 = $conf->checked_paper_by_id(17);
        xassert($mjh->isPC && $mjh->is_reviewer());
        xassert_ge($p17->conflict_type($mjh), CONFLICT_AUTHOR);

        $old_ausr = $conf->setting("au_seerev");
        $conf->save_refresh_setting("au_seerev", Conf::AUSEEREV_YES);

        // submit lixia's review with author-visible content (Overall merit +
        // Comments for authors), so the author can see the review itself
        $text = "==+== Paper #17\n\n==+== Review Readiness\nReady\n\n"
            . "==+== A. Overall merit\n4\n\n==+== B. Reviewer expertise\n2\n\n"
            . "==+== D. Comments for authors\nGood work.\n";
        $tf = (new ReviewValues($lixia))->set_text($text, "r17.txt");
        xassert($tf->parse_text());
        xassert($tf->check_and_save(null));

        $p17 = $conf->checked_paper_by_id(17);
        $rrow = $p17->fresh_review_by_user($lixia);
        xassert_gt($rrow->reviewType, 0);

        // precondition — the author CAN see the review content but NOT its
        // metadata, so a null formula result means "gated," not "invisible"
        xassert($mjh->can_view_review($p17, $rrow));
        xassert(!$mjh->can_view_review_meta($p17, $rrow));

        // the leak: neither type nor round may be recovered
        xassert_eqq($this->formula_as($mjh, "max(revtype)")->eval($p17, null), null);
        xassert_eqq($this->formula_as($mjh, "max(reround)")->eval($p17, null), null);
        xassert_eqq($this->formula_as($mjh, "count(revtype>0)")->eval($p17, null), 0);

        // ...while an administrator, who may view review metadata, sees them —
        // proving the data is present and only the gate hides it
        $maxtype = $maxround = 0;
        foreach ($p17->viewable_reviews_as_display($this->u_chair) as $rr) {
            $maxtype = max($maxtype, $rr->reviewType);
            $maxround = max($maxround, $rr->reviewRound);
        }
        xassert_gt($maxtype, 0);
        xassert_eqq($this->formula_as($this->u_chair, "max(revtype)")->eval($p17, null), $maxtype);
        xassert_eqq($this->formula_as($this->u_chair, "max(reround)")->eval($p17, null), $maxround);

        $conf->save_refresh_setting("au_seerev", $old_ausr);
    }

    /** @param list<string> $ids
     * @return list<string> */
    static private function ordinal_ids($ids) {
        $x = [];
        foreach ($ids as $id) {
            if (!ctype_digit($id)) {
                $x[] = $id;
            }
        }
        sort($x);
        return $x;
    }

    /** @param Contact $user
     * @param string $fx
     * @param string $fy
     * @param string $q
     * @return list<string> */
    private function graph_point_ids($user, $fx, $fy, $q) {
        $fg = new FormulaGraph($user, "scatter", $fx, $fy);
        $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        xassert($fg->prepare());
        $ids = [];
        foreach ($fg->graph_json([])["data"] as $points) {
            '@phan-var-force list<object> $points';
            foreach ($points as $pt) {
                $ids[] = (string) $pt->id;
            }
        }
        return $ids;
    }

    function test_graph_hides_review_ids_from_unprivileged() {
        // A review-indexed scatterplot plots one point per review and labels it
        // with the review's ordinal; a PC-indexed one plots one point per PC
        // member, and those points are people, not reviews. Neither may tell a
        // viewer who cannot see a paper's reviews how many there are or --
        // since the points arrive in pc_members() order -- who wrote them.
        $conf = $this->conf;
        $p19 = $conf->checked_paper_by_id(19);

        // control: the chair's review-indexed plot is labeled, so the ordinals
        // exist and the labeling path is live
        xassert_eqq(count($p19->viewable_reviews_as_display($this->u_chair)), 3);
        xassert_eqq($this->graph_point_ids($this->u_chair, "ovemer", "ovemer", "19"),
                    ["19A", "19B", "19C"]);
        // ...while the same plot is empty for a non-PC author of paper 19
        $u_suvo = $conf->checked_user_by_email("suvo@cs.stanford.edu");
        xassert(!$u_suvo->isPC);
        xassert_ge($p19->conflict_type($u_suvo), CONFLICT_AUTHOR);
        xassert_eqq(count($p19->viewable_reviews_as_display($u_suvo)), 0);
        xassert_eqq($this->graph_point_ids($u_suvo, "ovemer", "ovemer", "19"), []);

        // `conf` is PC-indexed and uncensored, so it plots a point per PC
        // member for any viewer. No point may carry a review ordinal: not for
        // an author...
        $ids = $this->graph_point_ids($u_suvo, "conf", "conf", "19");
        xassert(count($ids) > 0);
        xassert_eqq(self::ordinal_ids($ids), []);

        // ...not for a conflicted PC member who is not an administrator...
        xassert_assign($this->u_chair, "paper,action,user\n19,conflict,marina@poema.ru\n");
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        xassert(!$u_marina->privChair);
        $ids = $this->graph_point_ids($u_marina, "conf", "conf", "19");
        xassert(count($ids) > 0);
        xassert_eqq(self::ordinal_ids($ids), []);
        xassert_assign($this->u_chair, "paper,action,user\n19,noconflict,marina@poema.ru\n");

        // ...and not for the chair either, who may see every review: a
        // person-indexed point is not a review, whatever the viewer may read.
        $ids = $this->graph_point_ids($this->u_chair, "conf", "conf", "19");
        xassert(count($ids) > 0);
        xassert_eqq(self::ordinal_ids($ids), []);
    }

    /** @param list<string> $qs
     * @return array{list,?array} */
    private function graph_axis_buckets(Contact $user, $fx, $qs) {
        $fg = new FormulaGraph($user, "bars", $fx, "");
        foreach ($qs as $i => $q) {
            $fg->add_dataset(new FormulaGraphDataset($q, "all", "", (string) ($i + 1)));
        }
        xassert($fg->prepare());
        $j = $fg->graph_json([]);
        $buckets = [];
        foreach ($j["data"] as $bar) {
            $buckets[] = [$bar->x, $bar->ids];
        }
        $range = $j["x"]->ticks
            ? array_map(function ($t) { return $t->text; }, $j["x"]->ticks)
            : null;
        return [$buckets, $range];
    }

    function test_graph_tag_and_query_axes() {
        // `tag` and `query` name an axis rather than a formula: each compiles
        // to a constant whose format has nothing to do with the axis's own
        // units, so the "same units" check must not be applied to it.
        $conf = $this->conf;

        // one bar per tag, holding the papers that carry it
        [$buckets, $range] = $this->graph_axis_buckets($this->u_chair, "tag", ["19 20"]);
        xassert_eqq($range, ["scored", "testtag"]);
        xassert_eqq($buckets, [["scored", [19, 20]], ["testtag", [19, 20]]]);

        // one bar per dataset search, holding that search's papers
        [$buckets, $range] = $this->graph_axis_buckets($this->u_chair, "query", ["19", "20"]);
        xassert_eqq($range, ["19", "20"]);
        xassert_eqq($buckets, [[0, [19]], [1, [20]]]);

        // Neither axis escapes the usual gates: a non-PC author sees no tags
        // at all, and only their own paper in a search.
        $u_van = $conf->checked_user_by_email("van@ee.lbl.gov");
        xassert(!$u_van->isPC);
        [$buckets, $range] = $this->graph_axis_buckets($u_van, "tag", ["19 20"]);
        xassert_eqq($range, null);
        xassert_eqq($buckets, []);
        [$buckets, ] = $this->graph_axis_buckets($u_van, "query", ["19", "20"]);
        xassert_eqq($buckets, []);
    }

    /** @param Contact $user
     * @param string $fx
     * @param string $q
     * @return list<array{mixed,list<int|string>}> */
    private function graph_bar_buckets($user, $fx, $q) {
        // an empty Y axis makes this a `sum(1)` bar chart, so each bar's `ids`
        // list names the data that landed in the bucket
        $fg = new FormulaGraph($user, "bars", $fx, "");
        $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        xassert($fg->prepare());
        $buckets = [];
        foreach ($fg->graph_json([])["data"] as $bar) {
            $buckets[] = [$bar->x, $bar->ids];
        }
        return $buckets;
    }

    function test_graph_bar_ids_carry_review_ordinals() {
        // A review-indexed bar chart buckets one datum per review, so the ids
        // that identify a bucket's contents name reviews, not just papers.
        // Papers 19 and 20 have OveMer 4/5/3 and 2/5.
        xassert_eqq($this->graph_bar_buckets($this->u_chair, "ovemer", "19 20"), [
            [2, ["20A"]], [3, ["19C"]], [4, ["19A"]], [5, ["19B", "20B"]]
        ]);

        // A PC-indexed bar chart buckets one datum per PC member. Those data
        // are people, not reviews, so their ids stay paper ids -- this is the
        // rule that keeps review ordinals out of a chart indexed by person.
        $buckets = $this->graph_bar_buckets($this->u_chair, "pcconf", "19");
        xassert_eqq(count($buckets), 1);
        xassert_eqq(self::ordinal_ids(array_map("strval", $buckets[0][1])), []);

        // an author of paper 19 cannot see its scores, so the review-indexed
        // chart has nothing to bucket
        $u_suvo = $this->conf->checked_user_by_email("suvo@cs.stanford.edu");
        xassert_eqq($this->graph_bar_buckets($u_suvo, "ovemer", "19"), []);
    }

    function test_graphdata_api() {
        $j = call_api("graphdata", $this->u_chair, ["x" => "pid", "y" => "pid", "q" => "1-5"]);
        xassert($j->ok);
        xassert_eqq($j->gtype, "scatter");
        xassert_eqq($j->data_format, "style_xyi");
        xassert_eqq($j->id_format, "pid");

        // the graph type can lead the Y formula
        $j = call_api("graphdata", $this->u_chair, ["x" => "pid", "y" => "cdf", "q" => "1-5"]);
        xassert($j->ok);
        xassert_eqq($j->gtype, "cdf");
        xassert_eqq($j->data_format, "cdf");
        xassert_eqq($j->message_list, []);

        $j = call_api("graphdata", $this->u_chair, ["x" => "pid", "y" => "cdf", "gtype" => "bar"]);
        xassert($j->ok);
        xassert_eqq($j->gtype, "bar");
        xassert_eqq($j->message_list[0]->field, "gtype");

        $j = call_api("graphdata", $this->u_chair, ["y" => "cdf"]);
        xassert(!$j->ok);
        $j = call_api("graphdata", $this->u_chair, ["x" => "pid", "gtype" => "pie"]);
        xassert(!$j->ok);
        xassert_eqq($j->message_list[0]->field, "gtype");

        $u_author = $this->conf->checked_user_by_email("puneet@catarina.usc.edu");
        $j = call_api("graphdata", $u_author, ["x" => "pid", "y" => "cdf"]);
        xassert(!$j->ok);
    }

    /** @param string $fx
     * @param string ...$qs
     * @return list<?string> */
    private function graph_cdf_labels($fx, ...$qs) {
        $fg = new FormulaGraph($this->u_chair, "cdf", $fx, "");
        foreach ($qs as $q) {
            $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        }
        xassert($fg->prepare());
        return array_map(function ($d) { return $d->label ?? null; }, $fg->graph_json([])["data"]);
    }

    function test_graph_cdf_line_labels() {
        xassert_eqq($this->graph_cdf_labels("pid", "1-5"), [null]);
        xassert_eqq($this->graph_cdf_labels("pid+1; pid+2", "1-5"), ["pid+1", "pid+2"]);
        xassert_eqq($this->graph_cdf_labels("pid", "1-5", "6-9"), ["1-5", "6-9"]);
        xassert_eqq($this->graph_cdf_labels("pid+1; pid+2", "1-5", "6-9"),
                    ["pid+1 1-5", "pid+1 6-9", "pid+2 1-5", "pid+2 6-9"]);
    }

    /** @param Contact $user
     * @param string $fx
     * @param string $q
     * @return list<mixed> */
    private function graph_cdf_values($user, $fx, $q) {
        $fg = new FormulaGraph($user, "cdf", $fx, "");
        $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        xassert($fg->prepare());
        $vs = [];
        foreach ($fg->graph_json([])["data"] as $d) {
            foreach ($d->d as $v) {
                $vs[] = $v;
            }
        }
        sort($vs);
        return $vs;
    }

    /** @return array<string,list<int|float>> label => sorted values */
    private function multicdf_lines(Contact $user, $fx, $split, $q) {
        $fg = new FormulaGraph($user, null, $fx, "multicdf {$split}");
        $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->gtype_json(), "cdf");
        $lines = [];
        foreach ($fg->graph_json([])["data"] as $d) {
            $vs = $d->d;
            sort($vs);
            $lines[$d->label] = $vs;
        }
        return $lines;
    }

    function test_graph_multicdf_splits_by_formula() {
        // `multicdf <formula>` draws one CDF line per value of the split
        // formula (per dataset), the way a plain cdf draws one line per
        // dataset. The split formula rides in the Y field.
        $conf = $this->conf;
        $conf->save_refresh_setting("rev_open", 1);
        // give lixia and mjh known overall-merit scores on papers 19 and 20
        // (test_setup_reviews may also have left a third reviewer on 19; the
        // assertions below name the two we control rather than a total count)
        save_review(19, $this->u_lixia, ["ovemer" => 4, "revexp" => 2, "ready" => true]);
        save_review(19, $this->u_mjh, ["ovemer" => 5, "revexp" => 3, "ready" => true]);
        save_review(20, $this->u_lixia, ["ovemer" => 2, "revexp" => 1, "ready" => true]);
        save_review(20, $this->u_mjh, ["ovemer" => 5, "revexp" => 3, "ready" => true]);

        // one line per reviewer, each holding that reviewer's scores
        $lines = $this->multicdf_lines($this->u_chair, "ovemer", "reviewer", "19 20");
        xassert_ge(count($lines), 2);
        xassert_eqq($lines[$this->u_chair->name_text_for($this->u_lixia)], [2, 4]);
        xassert_eqq($lines[$this->u_chair->name_text_for($this->u_mjh)], [5, 5]);

        // The y axis is the cumulative fraction, exactly as a plain cdf -- the
        // split formula must not turn it into a (reviewer) ordinal axis with
        // blank ticks. So the y axis carries no scale.
        $fg = new FormulaGraph($this->u_chair, null, "ovemer", "multicdf reviewer");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert($fg->prepare());
        $yj = $fg->graph_json([])["y"];
        xassert_eqq($yj->label, "CDF of reviews");
        xassert_eqq($yj->scale_class, "linear");

        // splitting preferences by reviewer needs to attribute them, so it
        // follows individual preference access: it works for the chair and
        // gives an aggregate-only PC member nothing.
        $conf->qe("delete from PaperReviewPreference where paperId in (19, 20)");
        foreach ([19 => 3, 20 => 7] as $pid => $pv) {
            $conf->qe("insert into PaperReviewPreference set paperId=?, contactId=?, preference=?",
                $pid, $this->u_lixia->contactId, $pv);
        }
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p19m = $conf->checked_paper_by_id(19, $u_marina);
        xassert($u_marina->can_view_preference($p19m, true));    // aggregate: yes
        xassert(!$u_marina->can_view_preference($p19m, false));  // individual: no

        $clines = $this->multicdf_lines($this->u_chair, "pref", "reviewer", "19 20");
        xassert_eqq($clines[$this->u_chair->name_text_for($this->u_lixia)], [3, 7]);
        xassert_eqq($this->multicdf_lines($u_marina, "pref", "reviewer", "19 20"), []);

        $conf->qe("delete from PaperReviewPreference where paperId in (19, 20)");
    }

    /** @return array{list<array{?string,list<float>}>,string} */
    private function graph_cdf_lines($fx, $q, $gtype = "cdf") {
        $fg = new FormulaGraph($this->u_chair, $gtype, $fx, "");
        $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        xassert($fg->prepare(), $fg->full_feedback_text());
        $j = $fg->graph_json([]);
        $lines = [];
        foreach ($j["data"] as $d) {
            $vs = array_map("floatval", $d->d);
            sort($vs);
            $lines[] = [$d->label ?? null, $vs];
        }
        return [$lines, $j["y"]->label];
    }

    function test_graph_cdf_mixes_review_and_paper_formulas() {
        // each CDF line is indexed by its own formula: per review for
        // `ovemer`, per paper for `avg(ovemer)`, in either order
        $f = $this->conf->find_review_field("ovemer");
        $scores = $avgs = [];
        foreach ($this->u_chair->paper_set(["paperId" => [19, 20]]) as $prow) {
            $ps = [];
            foreach ($prow->reviews_as_list() as $r) {
                if ($r->reviewSubmitted > 0 && ($v = $r->fval($f)) !== null)
                    $ps[] = (float) $v;
            }
            $scores = array_merge($scores, $ps);
            if (!empty($ps)) {
                $avgs[] = array_sum($ps) / count($ps);
            }
        }
        sort($scores);
        sort($avgs);
        xassert_gt(count($scores), count($avgs));

        [$lines, $ylabel] = $this->graph_cdf_lines("ovemer; avg(ovemer)", "19 20");
        xassert_eqq($lines, [["ovemer", $scores], ["avg(ovemer)", $avgs]]);
        xassert_eqq($ylabel, "CDF");
        [$lines, $ylabel] = $this->graph_cdf_lines("avg(ovemer); ovemer", "19 20");
        xassert_eqq($lines, [["avg(ovemer)", $avgs], ["ovemer", $scores]]);
        xassert_eqq($ylabel, "CDF");
        [$lines, $ylabel] = $this->graph_cdf_lines("avg(ovemer); ovemer", "19 20", "cumfreq");
        xassert_eqq($ylabel, "Cumulative count");

        // unmixed lines name what they count
        xassert_eqq($this->graph_cdf_lines("ovemer", "19 20")[1], "CDF of reviews");
        xassert_eqq($this->graph_cdf_lines("ovemer; ovemer", "19 20")[1], "CDF of reviews");
        xassert_eqq($this->graph_cdf_lines("avg(ovemer)", "19 20")[1], "CDF of {$this->conf->snouns[1]}");

        // a multicdf split is per review, so mixed lines are refused
        $fg = new FormulaGraph($this->u_chair, null, "ovemer; avg(ovemer)", "multicdf reviewer");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert(!$fg->prepare());
        xassert($fg->has_error_at("x"));
    }

    function test_graph_cdf_respects_review_visibility() {
        // The CDF path indexes by review just as the scatter path does. Whether
        // a review contributes its score must follow can_view_review, not
        // can_view_review_identity: an anonymous review still has a score.
        $conf = $this->conf;
        $old_ausr = $conf->setting("au_seerev");
        $conf->save_refresh_setting("au_seerev", Conf::AUSEEREV_YES);

        // lixia's review of paper 17 was submitted by
        // test_review_meta_hidden_from_pc_author; mjh, a PC member, is a
        // contact author of that paper, so may read the review but not
        // identify its author
        $p17 = $conf->checked_paper_by_id(17, $this->u_mjh);
        $rrow = $p17->fresh_review_by_user($this->u_lixia);
        xassert($this->u_mjh->can_view_review($p17, $rrow));
        xassert(!$this->u_mjh->can_view_review_identity($p17, $rrow));

        // control: the score is there
        xassert_eqq($this->graph_cdf_values($this->u_chair, "ovemer", "17"), [4]);
        // and blind reviewing does not remove it from the author's own CDF
        xassert_eqq($this->graph_cdf_values($this->u_mjh, "ovemer", "17"), [4]);

        // a conflicted PC member, who may not read the review at all,
        // contributes nothing
        xassert_assign($this->u_chair, "paper,action,user\n17,conflict,marina@poema.ru\n");
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        xassert_eqq($this->graph_cdf_values($u_marina, "ovemer", "17"), []);
        xassert_assign($this->u_chair, "paper,action,user\n17,noconflict,marina@poema.ru\n");

        $conf->save_refresh_setting("au_seerev", $old_ausr);
    }


    /** @param Contact $user
     * @param string $fx
     * @param string $fy
     * @param string $q
     * @return array<int|string,mixed> */
    private function graph_bar_values($user, $fx, $fy, $q) {
        $fg = new FormulaGraph($user, "bars", $fx, $fy);
        $fg->add_dataset(new FormulaGraphDataset($q, "all", "", ""));
        xassert($fg->prepare());
        $bars = [];
        foreach ($fg->graph_json([])["data"] as $bar) {
            $bars[$bar->x] = $bar->y;
        }
        return $bars;
    }

    function test_graph_bar_with_boolean_y_axis() {
        // A bar chart whose Y axis is boolean is rewritten to `sum(...)`, and
        // the rewritten formula must be able to answer `extractor_indexed()`
        // before the data pass prepares it. The X axis must be unindexed, or
        // `_indexed()` short-circuits before it consults Y.
        $p1 = $this->conf->checked_paper_by_id(1);
        $nconf = 0;
        foreach ($this->conf->pc_members() as $p) {
            if ($p1->has_conflict($p)) {
                ++$nconf;
            }
        }
        xassert_gt($nconf, 0);

        xassert_eqq($this->graph_bar_values($this->u_chair, "pid", "conf", "1 19"),
                    [1 => $nconf, 19 => 0]);
    }


    function test_graph_bar_respects_review_visibility() {
        // The bar path evaluates Y through an extractor compiled against the
        // external index type. A stale extractor resolves reviews the strict
        // way, so an identity-blind viewer's review drops out of the aggregate
        // while the same review still reaches the CDF and scatter paths.
        $conf = $this->conf;
        $old_ausr = $conf->setting("au_seerev");
        $conf->save_refresh_setting("au_seerev", Conf::AUSEEREV_YES);

        // mjh is a PC member and a contact author of paper 17, so he may read
        // lixia's review but not identify her (test_review_meta_hidden_from_pc_author
        // submits that review)
        $p17 = $conf->checked_paper_by_id(17, $this->u_mjh);
        $rrow = $p17->fresh_review_by_user($this->u_lixia);
        xassert($this->u_mjh->can_view_review($p17, $rrow));
        xassert(!$this->u_mjh->can_view_review_identity($p17, $rrow));

        // the score reaches the bar aggregate for both viewers...
        xassert_eqq($this->graph_bar_values($this->u_chair, "pid", "avg(ovemer)", "17"), [17 => 4.0]);
        xassert_eqq($this->graph_bar_values($this->u_mjh, "pid", "avg(ovemer)", "17"), [17 => 4.0]);
        // ...and agrees with the other two data paths
        xassert_eqq($this->graph_cdf_values($this->u_mjh, "ovemer", "17"), [4]);
        xassert_eqq($this->graph_point_ids($this->u_mjh, "ovemer", "ovemer", "17"), ["17A"]);

        $conf->save_refresh_setting("au_seerev", $old_ausr);
    }


    function test_graph_bar_with_nonaggregate_combiner_y() {
        // `sum(x)/count(x)` combines per-review values, but its root is not an
        // aggregate, so the formula carries an index type only on its
        // extractor. The graph's index type must come from there.
        // Papers 19 and 20 have OveMer 4/5/3 and 2/5.
        xassert_eqq($this->graph_bar_values($this->u_chair, "pid", "sum(ovemer)/count(ovemer)", "19 20"),
                    [19 => 4, 20 => 3.5]);
    }

    /** @param ?string $gtype
     * @param string $fx
     * @param string $fy
     * @return string */
    private function graph_blank_feedback($gtype, $fx, $fy) {
        $fg = new FormulaGraph($this->u_chair, $gtype, $fx, $fy);
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert(!$fg->prepare());
        // the page computes the graph and decorates its messages before it
        // learns the graph is erroneous
        $j = $fg->graph_json([]);
        xassert_eqq($j["gtype"], "blank");
        xassert_eqq($j["data"], []);
        $fg->decorated_message_list();
        return $fg->full_feedback_text();
    }

    function test_graph_erroneous_input_graphs_blank() {
        // An erroneous graph is still computed -- the page calls graph_json
        // before it inspects the message list -- so an error must leave a
        // graph that can be walked without touching what failed to parse.

        // Y axis has no combiner, and neither does its replacement
        xassert_str_contains($this->graph_blank_feedback("bars", "pid", "my(ovemer)"),
                             "Y axis formula incompatible with this chart type");
        // X axis fails, so Y's combiner is never compiled at all
        xassert_str_contains($this->graph_blank_feedback("bars", "bogusformula", "sum(ovemer)/count(ovemer)"),
                             "not found");
        // a multi-formula CDF with one bad formula has no single `fx`
        xassert_str_contains($this->graph_blank_feedback("cdf", "ovemer; bogusformula", ""),
                             "not found");
        // an X axis with no formula at all
        xassert_str_contains($this->graph_blank_feedback("cdf", ";", ""), "Entry required");
        xassert_str_contains($this->graph_blank_feedback("cdf", "", ""), "Entry required");
    }

    function test_graph_xorder_noninteger_x() {
        // Ordering data is bucketed by X value; a non-integer X must keep its
        // own bucket rather than collapse into the neighboring integer's.
        // Papers 19 and 20 have OveMer 4/5/3 and 2/5, so `ovemer/2` takes the
        // values 1, 1.5, 2, and 2.5; ordering by `-avg(ovemer)` reverses them.
        $fg = new FormulaGraph($this->u_chair, "bars", "ovemer/2", "sum(1)");
        $fg->set_xorder("-avg(ovemer)");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert($fg->prepare());
        $j = $fg->graph_json([]);
        xassert_eqq($j["x"]->order, [2.5, 2, 1.5, 1]);
    }

    function test_graph_xorder_missing_order_data() {
        // An ordered graph whose search matches nothing collects no ordering
        // data at all
        $fg = new FormulaGraph($this->u_chair, "scatter", "pid", "pid");
        $fg->set_xorder("ovemer");
        $fg->add_dataset(new FormulaGraphDataset("12345", "all", "", ""));
        xassert($fg->prepare());
        xassert_eqq($fg->graph_json([])["data"], []);

        // ...and an ordinal axis may hold ticks that no ordering value covers
        $fg = new FormulaGraph($this->u_chair, "bars", "tag", "sum(1)");
        $fg->set_xorder("ovemer");
        $fg->add_dataset(new FormulaGraphDataset("19 20", "all", "", ""));
        xassert($fg->prepare());
        $j = $fg->graph_json([]);
        xassert_eqq(array_map(function ($t) { return $t->text; }, $j["x"]->ticks),
                    ["scored", "testtag"]);
    }


    function test_graph_pref_dataset_filtering() {
        // A preference-indexed graph splits its data across datasets like any
        // other graph. `_filter_queries` must resolve each preference element
        // to its preferrer's review -- via `Formula::indexer_to_rrow` -- so a
        // per-review dataset search can refine which preferences it contains.
        // Regression: the element arrives as a `[cid, preference]` pair, so a
        // raw `review_by_user()` saw an array, every review lookup returned
        // null, and every dataset matched every preference.
        $conf = $this->conf;
        // Reviews on paper 19 score 4 (lixia), 5 (mjh), 3 (floyd); give each of
        // those reviewers a preference on the same paper. (Created here so the
        // test stands alone, not only after test_setup_reviews.)
        save_review(19, $this->u_lixia, ["ovemer" => 4, "revexp" => 2, "ready" => true]);
        save_review(19, $this->u_mjh, ["ovemer" => 5, "revexp" => 3, "ready" => true]);
        save_review(19, $this->u_floyd, ["ovemer" => 3, "revexp" => 1, "ready" => true]);
        $conf->qe("delete from PaperReviewPreference where paperId=19");
        foreach (["lixia@cs.ucla.edu" => 1, "mjh@isi.edu" => 2, "floyd@ee.lbl.gov" => 3] as $email => $pv) {
            $conf->qe("insert into PaperReviewPreference set paperId=19, contactId=?, preference=?",
                $conf->checked_user_by_email($email)->contactId, $pv);
        }

        // total preference count per dataset group (bar `sx`)
        $totals = function ($q1, $q2) {
            $fg = new FormulaGraph($this->u_chair, "bars", "pref", "sum(1)");
            $fg->add_dataset(new FormulaGraphDataset($q1, null, "", "1"));
            $fg->add_dataset(new FormulaGraphDataset($q2, null, "", "2"));
            xassert($fg->prepare());
            $t = [];
            foreach ($fg->graph_json([])["data"] as $bar) {
                $sx = $bar->sx ?? 0;
                $t[$sx] = ($t[$sx] ?? 0) + $bar->y;
            }
            ksort($t);
            return array_values($t);
        };

        // dataset 1 holds every preference on paper 19; dataset 2 restricts to
        // preferences whose preferrer's review scores 5 -- mjh alone. Under the
        // bug both datasets held all three.
        xassert_eqq($totals("19", "19 ovemer:5"), [3, 1]);

        // and two disjoint papers partition their preferences by paper
        $conf->qe("delete from PaperReviewPreference where paperId=20");
        $conf->qe("insert into PaperReviewPreference set paperId=20, contactId=?, preference=9",
            $conf->checked_user_by_email("lixia@cs.ucla.edu")->contactId);
        xassert_eqq($totals("19", "20"), [3, 1]);

        $conf->qe("delete from PaperReviewPreference where paperId in (19, 20)");
    }

    function test_pref_aggregate_hides_individual_preferences() {
        // `can_view_preference` splits two ways: any unconflicted PC member may
        // compute *aggregate* preference statistics, but only an administrator
        // may see who holds which preference. An aggregate that carries the
        // loop's contact id out of the loop -- `argmax(reviewer, pref)` -- must
        // not bridge the two.
        $conf = $this->conf;
        $conf->qe("delete from PaperReviewPreference where paperId=1");
        $prefs = ["lixia@cs.ucla.edu" => 5, "mgbaker@cs.stanford.edu" => -7,
                  "jj@cse.ucsc.edu" => 3, "estrin@usc.edu" => 4];
        foreach ($prefs as $email => $pv) {
            $conf->qe("insert into PaperReviewPreference set paperId=1, contactId=?, preference=?",
                $conf->checked_user_by_email($email)->contactId, $pv);
        }

        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p1 = $conf->checked_paper_by_id(1, $u_marina);
        xassert($u_marina->isPC && !$u_marina->privChair);
        xassert(!$p1->has_conflict($u_marina));
        xassert($u_marina->can_view_preference($p1, true));    // aggregates: yes
        xassert(!$u_marina->can_view_preference($p1, false));  // individuals: no

        // the chair may attribute a preference to a person...
        $lixia = $conf->checked_user_by_email("lixia@cs.ucla.edu");
        xassert_eqq($this->formula_as($this->u_chair, "argmax.pc(reviewer, pref)")->eval($p1, null),
                    $lixia->contactId);
        // ...an ordinary PC member may not, in either direction
        xassert_eqq($this->formula_as($u_marina, "argmax.pc(reviewer, pref)")->eval($p1, null), null);
        xassert_eqq($this->formula_as($u_marina, "argmin.pc(reviewer, pref)")->eval($p1, null), null);
        // ...though the aggregates themselves still work for them
        xassert_eqq($this->formula_as($u_marina, "max(pref)")->eval($p1, null), 5);
        xassert_eqq($this->formula_as($u_marina, "min(pref)")->eval($p1, null), -7);
        xassert_eqq($this->formula_as($u_marina, "count(pref)")->eval($p1, null), 4);
        xassert_eqq($this->formula_as($u_marina, "max.pc(pref)")->eval($p1, null), 5);
        xassert_eqq($this->formula_as($u_marina, "min.pc(pref)")->eval($p1, null), -7);
        xassert_eqq($this->formula_as($u_marina, "count.pc(pref)")->eval($p1, null), 4);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }


    function test_topicscore_respects_column_visibility() {
        // Topicscore_PaperColumn shows another user's topic score only to a
        // manager. The formula must agree -- and because a per-person score
        // partitions the PC, it must also mark the loop as identifying, or an
        // ordinary PC member can select a single person out of an aggregate
        // and read that person's review preference.
        $conf = $this->conf;
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $u_lixia = $this->u_lixia;
        xassert($u_marina->isPC && !$u_marina->is_manager());

        $old_has_topics = $conf->setting("has_topics");
        $conf->qe("insert into TopicArea set topicName='Formula Test Topic'");
        $topicid = $conf->dblink->insert_id;
        $conf->qe("insert into PaperTopic set paperId=1, topicId=?", $topicid);
        $conf->qe("insert into TopicInterest set contactId=?, topicId=?, interest=2", $u_lixia->contactId, $topicid);
        $conf->qe("delete from PaperReviewPreference where paperId=1");
        $conf->qe("insert into PaperReviewPreference set paperId=1, contactId=?, preference=5", $u_lixia->contactId);
        $conf->save_refresh_setting("has_topics", 1);

        $p1c = $conf->checked_paper_by_id(1, $this->u_chair);
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        $lixia_ts = $p1c->topic_interest_score($u_lixia);
        xassert_gt($lixia_ts, 0);
        xassert_eqq($p1c->topic_interest_score($u_marina), 0);

        // a manager sees another PC member's topic score; an ordinary PC
        // member sees only their own
        xassert_eqq($this->formula_as($this->u_chair, "max.pc(topicscore)")->eval($p1c, null), $lixia_ts);
        xassert_eqq($this->formula_as($u_marina, "max.pc(topicscore)")->eval($p1m, null), 0);

        // and the score cannot be used to pick one person out of the
        // preference aggregate
        $sel = "max.pc(topicscore == {$lixia_ts} ? pref : null)";
        xassert_eqq($this->formula_as($this->u_chair, $sel)->eval($p1c, null), 5);
        xassert_eqq($this->formula_as($u_marina, $sel)->eval($p1m, null), null);
        // ...though the aggregate itself still works
        xassert_eqq($this->formula_as($u_marina, "max.pc(pref)")->eval($p1m, null), 5);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
        $conf->qe("delete from TopicInterest where topicId=?", $topicid);
        $conf->qe("delete from PaperTopic where topicId=?", $topicid);
        $conf->qe("delete from TopicArea where topicId=?", $topicid);
        $conf->save_refresh_setting("has_topics", $old_has_topics);
    }

    /** The `topics` paper column, as JSON, for one viewer and search.
     * @param string $t
     * @param string $q
     * @return string */
    private function topics_column_json(Contact $user, $t, $q) {
        $pl = new PaperList("empty", new PaperSearch($user, ["t" => $t, "q" => $q]));
        $pl->parse_view("topics", ViewCommand::ORIGIN_MAX);
        return json_encode(paper_list_html_cells($pl));
    }

    /** The text a `get/...` list action produces for one viewer.
     * @param string $name
     * @param string $pids
     * @return string */
    private function list_action_text(Contact $user, $name, $pids) {
        $qreq = TestQreq::get(["p" => $pids]);
        $ssel = SearchSelection::make_papers($qreq, $user);
        $la = ListAction::lookup($name, $user, $qreq, $ssel);
        xassert($la instanceof ListAction);
        $csvg = $la->run($user, $qreq, $ssel);
        xassert($csvg instanceof CsvGenerator);
        return $csvg->unparse();
    }

    /** One paper's row from a list showing marina's topic-score column.
     * @param int $pid
     * @return array<string,mixed> */
    private function topicscore_column(Contact $user, $pid) {
        $pl = new PaperList("empty", new PaperSearch($user, ["t" => "s", "q" => (string) $pid]));
        $pl->parse_view("topicscore:marina@poema.ru", ViewCommand::ORIGIN_MAX);
        return paper_list_html_cells($pl)[$pid] ?? [];
    }

    /** Set the intrinsic Topics field's presence through the settings path.
     * @param string $presence
     * @param ?string $condition */
    private function set_topics_presence($presence, $condition) {
        $req = ["has_sf" => 1, "sf/1/id" => "topics", "sf/1/presence" => $presence];
        if ($condition !== null) {
            $req["sf/1/condition"] = $condition;
        }
        $sv = SettingValues::make_request($this->u_chair, $req);
        xassert($sv->execute());
    }

    function test_topics_respect_presence_condition() {
        // The intrinsic Topics field can be gated on a presence condition,
        // and every route that reads a paper's topics must honor it: the
        // `topic` and `topicscore` formula terms, the `topics` paper column,
        // and the `get/topics` and `get/abstract` list actions. The tests
        // above cover custom fields; an intrinsic field is a separate code
        // path, since its option id is negative.
        //
        // Two conditions are exercised, because they hide the field from
        // different people. `phase:final` -- a stock settings choice -- hides
        // it from anyone who cannot see decisions, and since only accepted
        // papers reach that phase, a reader that ignores it leaks the
        // decision as well as the field. A tag condition hides it from
        // everyone the tag does not match, PC members included, which is
        // what `topicscore` needs: a PC member still sees decisions here.
        $conf = $this->conf;
        $old_final_open = $conf->setting("final_open");
        $old_au_seedec = $conf->setting("au_seedec");
        $old_seedec = $conf->setting("seedec");
        $old_has_topics = $conf->setting("has_topics");
        $old_ioptions = $conf->setting_data("ioptions");
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        xassert($u_marina->isPC && !$u_marina->is_manager());

        // Two topics on paper 5 and none on paper 6, with marina interested
        // in one of them, so that a leaked topic score is nonzero.
        $tids = [];
        foreach (["Tvis Networking", "Tvis Security"] as $tn) {
            $conf->qe("insert into TopicArea set topicName=?", $tn);
            $tids[] = (int) $conf->dblink->insert_id;
        }
        foreach ($tids as $tid) {
            $conf->qe("insert into PaperTopic set paperId=5, topicId=?", $tid);
        }
        $conf->qe("insert into TopicInterest set contactId=?, topicId=?, interest=2",
                  $u_marina->contactId, $tids[0]);
        // `pc_members()` bulk-loads topic interests and caches them, and a
        // formula resolves its loop uid through that cache; without this the
        // interest just written would be invisible there.
        $conf->invalidate_caches("pc");
        $conf->save_refresh_setting("has_topics", 1);

        // Paper 5 is accepted and paper 6 rejected; reviewers cannot see
        // decisions; Topics exists only in the final-version phase.
        $conf->save_refresh_setting("final_open", 1);
        $conf->save_refresh_setting("au_seedec", 2);
        $conf->save_refresh_setting("seedec", 0);
        xassert_assign($this->u_chair, "paper,action,decision\n5,decision,accept\n6,decision,reject\n");
        xassert_assign($this->u_chair, "paper,action,user\n5,review,external@_.com\n6,review,external@_.com\n");
        $this->set_topics_presence("custom", "phase:final");

        $topics = $conf->option_by_id(PaperOption::TOPICSID);
        xassert(!$topics->always_visible());
        $reviewer = $conf->checked_user_by_email("external@_.com");
        xassert(!$reviewer->isPC);
        $p5r = $conf->checked_paper_by_id(5, $reviewer);
        $p5c = $conf->checked_paper_by_id(5, $this->u_chair);
        xassert($this->u_chair->can_view_option($p5c, $topics));
        xassert(!$reviewer->can_view_decision($p5r));
        xassert(!$reviewer->can_view_option($p5r, $topics));

        // `topic` tells the reviewer nothing, and cannot be searched to
        // separate the accepted paper from the rejected one.
        xassert_eqq($this->formula_as($this->u_chair, "topic")->eval($p5c, null), 2);
        xassert_eqq($this->formula_as($reviewer, "topic")->eval($p5r, null), 0);
        xassert_search($reviewer, ["t" => "r", "q" => "formula:(topic>0)"], "");
        xassert_search($reviewer, ["t" => "r", "q" => "topic:\"Tvis Networking\""], "");

        // Nor does the `topics` column...
        xassert_str_contains($this->topics_column_json($this->u_chair, "s", "5 6"), "Tvis Networking");
        xassert_not_str_contains($this->topics_column_json($reviewer, "r", "5 6"), "Tvis Networking");

        // ...nor either list action that renders topics. `get/topics` prints
        // `<none>`, which is exactly what a paper with no topics prints, so
        // the row says nothing about whether the field was hidden.
        xassert_str_contains($this->list_action_text($this->u_chair, "get/topics", "5 6"), "Tvis Networking");
        $latopics = $this->list_action_text($reviewer, "get/topics", "5 6");
        xassert_not_str_contains($latopics, "Tvis Networking");
        xassert_eqq(substr_count($latopics, "<none>"), 2);
        xassert_str_contains($this->list_action_text($this->u_chair, "get/abstract", "5 6"), "Tvis Networking");
        xassert_not_str_contains($this->list_action_text($reviewer, "get/abstract", "5 6"), "Tvis Networking");

        // A tag condition paper 5 does not satisfy hides the field from an
        // ordinary PC member, who can see decisions and so was unaffected
        // above. Her own topic score is real, but reading it would disclose
        // the hidden field, so `topicscore` must decline to report it.
        $this->set_topics_presence("custom", "#secret");
        $topics = $conf->option_by_id(PaperOption::TOPICSID);
        $p5m = $conf->checked_paper_by_id(5, $u_marina);
        xassert(!$u_marina->can_view_option($p5m, $topics));
        xassert_gt($p5m->topic_interest_score($u_marina), 0);
        xassert_eqq($this->formula_as($u_marina, "max.pc(topicscore)")->eval($p5m, null), null);
        xassert_eqq($this->formula_as($u_marina, "topic")->eval($p5m, null), 0);
        xassert_not_str_contains($this->topics_column_json($u_marina, "s", "5 6"), "Tvis Networking");
        // The topicscore *column* is manager-gated, and a manager can always
        // see decisions, so no principal distinguishes its `can_view_option`
        // check from the `test_exists` check it replaced. These two assertions
        // therefore pin behavior rather than cover a reachable leak: a hidden
        // field must produce no column value at all.
        xassert(!isset($this->topicscore_column($this->u_chair, 5)["topicscore:marina@poema.ru"]));

        // With no condition every route reports the topics again, so none of
        // the assertions above passed by simply denying everything.
        $this->set_topics_presence("all", null);
        xassert($conf->option_by_id(PaperOption::TOPICSID)->always_visible());
        $p5r = $conf->checked_paper_by_id(5, $reviewer);
        $p5m = $conf->checked_paper_by_id(5, $u_marina);
        xassert_eqq($this->formula_as($reviewer, "topic")->eval($p5r, null), 2);
        xassert_search($reviewer, ["t" => "r", "q" => "formula:(topic>0)"], "5");
        xassert_gt($this->formula_as($u_marina, "max.pc(topicscore)")->eval($p5m, null), 0);
        xassert(isset($this->topicscore_column($this->u_chair, 5)["topicscore:marina@poema.ru"]));
        xassert_str_contains($this->topics_column_json($reviewer, "r", "5 6"), "Tvis Networking");
        xassert_str_contains($this->list_action_text($reviewer, "get/topics", "5 6"), "Tvis Networking");
        xassert_str_contains($this->list_action_text($reviewer, "get/abstract", "5 6"), "Tvis Networking");

        xassert_assign($this->u_chair, "paper,action,decision\n5,decision,none\n6,decision,none\n");
        xassert_assign($this->u_chair, "paper,action,user\n5,clearreview,external@_.com\n6,clearreview,external@_.com\n");
        foreach ($tids as $tid) {
            $conf->qe("delete from TopicInterest where topicId=?", $tid);
            $conf->qe("delete from PaperTopic where topicId=?", $tid);
            $conf->qe("delete from TopicArea where topicId=?", $tid);
        }
        $conf->save_refresh_setting("has_topics", $old_has_topics);
        $conf->save_refresh_setting("ioptions", $old_ioptions === null ? null : 1, $old_ioptions);
        $conf->save_refresh_setting("final_open", $old_final_open);
        $conf->save_refresh_setting("au_seedec", $old_au_seedec);
        $conf->save_refresh_setting("seedec", $old_seedec);
    }

    /** Seed distinct review preferences on paper 1, including one from a PC
     * member who is conflicted with the paper.
     * @return array<string,int> */
    private function seed_paper1_preferences() {
        $prefs = ["lixia@cs.ucla.edu" => 5, "mgbaker@cs.stanford.edu" => -7,
                  "jj@cse.ucsc.edu" => 3, "estrin@usc.edu" => 4];
        $this->conf->qe("delete from PaperReviewPreference where paperId=1");
        foreach ($prefs as $email => $pv) {
            $this->conf->qe("insert into PaperReviewPreference set paperId=1, contactId=?, preference=?",
                $this->conf->checked_user_by_email($email)->contactId, $pv);
        }
        return $prefs;
    }

    function test_pref_aggregate_requires_unconflicted_pc() {
        // Aggregate preference access is `can_view_preference($prow, true)`,
        // which requires an *unconflicted* PC member. A conflicted PC member
        // must see only their own preference, however the aggregate is spelled.
        $conf = $this->conf;
        $this->seed_paper1_preferences();

        $u_estrin = $conf->checked_user_by_email("estrin@usc.edu");
        $p1e = $conf->checked_paper_by_id(1, $u_estrin);
        xassert($u_estrin->isPC);
        xassert($p1e->has_conflict($u_estrin));
        xassert(!$u_estrin->can_view_preference($p1e, true));
        xassert(!$u_estrin->can_view_preference($p1e, false));

        // control: an unconflicted PC member sees the whole distribution
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        xassert($u_marina->can_view_preference($p1m, true));
        xassert_eqq($this->formula_as($u_marina, "max.pref(pref)")->eval($p1m, null), 5);
        xassert_eqq($this->formula_as($u_marina, "count.pref(1)")->eval($p1m, null), 4);

        // the conflicted PC member sees only their own preference of 4
        xassert_eqq($this->formula_as($u_estrin, "max.pref(pref)")->eval($p1e, null), 4);
        xassert_eqq($this->formula_as($u_estrin, "min.pref(pref)")->eval($p1e, null), 4);
        xassert_eqq($this->formula_as($u_estrin, "count.pref(1)")->eval($p1e, null), 1);
        xassert_eqq($this->formula_as($u_estrin, "max.pc(pref)")->eval($p1e, null), 4);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_pref_aggregate_hides_membership() {
        // Aggregate rights cover the preference multiset and its size. They do
        // not cover *whose* preference it is: an ordinary PC member must not be
        // able to learn which PC members expressed a preference, even without
        // reading any preference value.
        $conf = $this->conf;
        $this->seed_paper1_preferences();
        $old_pcconfvis = $conf->setting("sub_pcconfvis");
        $conf->save_refresh_setting("sub_pcconfvis", 2);   // conflicts visible to all PC

        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $u_lixia = $this->u_lixia;                                     // has a preference (5)
        $u_vera = $conf->checked_user_by_email("vera@bombay.com");     // has none
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        $p1c = $conf->checked_paper_by_id(1, $this->u_chair);
        xassert($u_marina->can_view_preference($p1m, true));
        xassert(!$u_marina->can_view_preference($p1m, false));
        xassert($u_marina->can_view_conflicts($p1m));

        // control: the aggregate itself still works for marina...
        xassert_eqq($this->formula_as($u_marina, "max.pref(pref)")->eval($p1m, null), 5);
        xassert_eqq($this->formula_as($u_marina, "count.pref(1)")->eval($p1m, null), 4);
        // ...and an administrator may attribute preferences to people
        xassert_eqq($this->formula_as($this->u_chair, "argmax.pref(reviewer, pref)")->eval($p1c, null),
                    $u_lixia->contactId);
        xassert_eqq($this->formula_as($this->u_chair, "count.pref(reviewer == {$u_lixia->contactId})")->eval($p1c, null), 1);
        xassert_eqq($this->formula_as($this->u_chair, "max.pref(conf ? pref : null)")->eval($p1c, null), 4);

        // marina may not, in any spelling: not by naming the extreme...
        xassert_eqq($this->formula_as($u_marina, "argmax.pref(reviewer, pref)")->eval($p1m, null), null);
        xassert_eqq($this->formula_as($u_marina, "argmin.pref(reviewer, pref)")->eval($p1m, null), null);
        xassert_eqq($this->formula_as($u_marina, "argmax.pref(reviewer, 1)")->eval($p1m, null), null);
        // ...not by testing membership, which needs no preference value at all...
        xassert_eqq($this->formula_as($u_marina, "count.pref(reviewer == {$u_lixia->contactId})")->eval($p1m, null), 0);
        xassert_eqq($this->formula_as($u_marina, "count.pref(reviewer == {$u_vera->contactId})")->eval($p1m, null), 0);
        // ...and not by selecting a subpopulation with another per-person value
        xassert_eqq($this->formula_as($u_marina, "max.pref(conf ? pref : null)")->eval($p1m, null), null);
        xassert_eqq($this->formula_as($u_marina, "count.pref(conf)")->eval($p1m, null), 0);

        $conf->save_refresh_setting("sub_pcconfvis", $old_pcconfvis);
        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_pref_graph_order_hides_membership() {
        // Graphs over the preference collection list one point per
        // preference. Viewers with only aggregate rights get them in value
        // order, which says nothing about whose preference is whose.
        $conf = $this->conf;
        $prefs = $this->seed_paper1_preferences();
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        xassert($u_marina->can_view_preference($p1m, true));
        xassert(!$u_marina->can_view_preference($p1m, false));

        $uid_order = [];
        foreach ($prefs as $email => $pv) {
            $uid_order[$conf->checked_user_by_email($email)->contactId] = $pv;
        }
        ksort($uid_order);
        $value_order = array_values($prefs);
        sort($value_order);
        xassert_neqq(array_values($uid_order), $value_order);

        $graph_xs = function (Contact $user) {
            $fg = new FormulaGraph($user, "scatter", "pref", "pid");
            $fg->add_dataset(new FormulaGraphDataset("1", "s", "", ""));
            xassert($fg->prepare());
            $j = json_decode(json_encode($fg->graph_json([])), true);
            '@phan-var-force array $j';
            $xs = [];
            foreach ($j["data"] as $points) {
                foreach ($points as $pt) {
                    $xs[] = $pt[0];
                }
            }
            return $xs;
        };
        xassert_eqq($graph_xs($u_marina), $value_order);
        // an administrator sees every preference
        $chair_xs = $graph_xs($this->u_chair);
        sort($chair_xs);
        xassert_eqq($chair_xs, $value_order);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_pref_aggregate_pc_relaxes_when_pref_controls_null() {
        // `AGG.pc(body)` may iterate the preference collection instead of the
        // PC when a null preference nulls the whole body: the two populations
        // then agree, so the rewrite cannot change an answer -- and it gives an
        // ordinary PC member the aggregate that is theirs by right.
        $conf = $this->conf;
        $this->seed_paper1_preferences();   // lixia 5, mgbaker -7, jj 3, estrin 4
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p1c = $conf->checked_paper_by_id(1, $this->u_chair);
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        xassert($u_marina->can_view_preference($p1m, true));
        xassert(!$u_marina->can_view_preference($p1m, false));

        // The relaxation fires only where the populations agree, so `.pc` and
        // `.pref` must give the same answer for every such body -- to a viewer
        // who sees every preference as much as to one who sees none.
        $pairs = [["max.pc(pref * 2)", "max.pref(pref * 2)"],
                  ["min.pc(pref + 1)", "min.pref(pref + 1)"],
                  ["count.pc(pref == 5)", "count.pref(pref == 5)"],
                  ["sum.pc(pref > 0)", "sum.pref(pref > 0)"],
                  ["avg.pc(round(pref))", "avg.pref(round(pref))"],
                  ["max.pc(greatest(pref, 0))", "max.pref(greatest(pref, 0))"],
                  ["max.pc(sqrt(pref))", "max.pref(sqrt(pref))"],
                  ["argmax.pc(1, pref)", "argmax.pref(1, pref)"]];
        foreach ($pairs as $pr) {
            xassert_eqq($this->formula_as($this->u_chair, $pr[0])->eval($p1c, null),
                        $this->formula_as($this->u_chair, $pr[1])->eval($p1c, null));
            xassert_eqq($this->formula_as($u_marina, $pr[0])->eval($p1m, null),
                        $this->formula_as($u_marina, $pr[1])->eval($p1m, null));
        }

        // ...and those answers are the real aggregate, not a vacuous null:
        // `max.pc(pref * 2)` used to be null for an ordinary PC member, since
        // only a literal `pref` reached the preference collection.
        xassert_eqq($this->formula_as($u_marina, "max.pc(pref * 2)")->eval($p1m, null), 10);
        xassert_eqq($this->formula_as($u_marina, "min.pc(pref + 1)")->eval($p1m, null), -6);
        xassert_eqq($this->formula_as($u_marina, "count.pc(pref == 5)")->eval($p1m, null), 1);
        xassert_eqq($this->formula_as($u_marina, "sum.pc(pref > 0)")->eval($p1m, null), 3);
        xassert_eqq($this->formula_as($u_marina, "avg.pc(round(pref))")->eval($p1m, null), 1.25);

        // A body that names a second collection is not a pure preference body,
        // so it keeps the PC population -- and with it the *individual*
        // preference gate, which is what stops a selector from bridging.
        xassert_eqq($this->formula_as($this->u_chair, "count.pc(pref == 5 || conf)")->eval($p1c, null), 5);
        xassert_eqq($this->formula_as($u_marina, "count.pc(pref == 5 || conf)")->eval($p1m, null), 0);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_pref_aggregate_pc_keeps_pc_when_pref_absorbed() {
        // When a null preference does *not* null the body -- the body supplies
        // a value for the members who expressed none -- `.pc` must iterate the
        // whole PC. Rewriting to `.pref` would silently drop those members.
        $conf = $this->conf;
        $this->seed_paper1_preferences();
        $u_marina = $conf->checked_user_by_email("marina@poema.ru");
        $p1c = $conf->checked_paper_by_id(1, $this->u_chair);
        $p1m = $conf->checked_paper_by_id(1, $u_marina);
        $npc = count($conf->viewable_pc_members($this->u_chair));
        xassert_gt($npc, 4);
        xassert_eqq(count($conf->viewable_pc_members($u_marina)), $npc);

        // one datum per PC member, not one per preference
        foreach (["count.pc(coalesce(pref, 2))", "count.pc(pref ? 1 : 0)",
                  "count.pc(-pref)", "count.pc(isnull(pref) ? 1 : 0)"] as $expr) {
            xassert_eqq($this->formula_as($this->u_chair, $expr)->eval($p1c, null), $npc);
            xassert_eqq($this->formula_as($u_marina, $expr)->eval($p1m, null), $npc);
        }
        // ...while the `.pref` spelling still names the smaller population
        xassert_eqq($this->formula_as($this->u_chair, "count.pref(coalesce(pref, 2))")->eval($p1c, null), 4);
        xassert_eqq($this->formula_as($u_marina, "count.pref(coalesce(pref, 2))")->eval($p1m, null), 4);

        // The PC population applies the *individual* preference gate, so these
        // bodies tell an ordinary PC member only that they may see nothing.
        xassert_eqq($this->formula_as($this->u_chair, "max.pc(coalesce(pref, 2))")->eval($p1c, null), 5);
        xassert_eqq($this->formula_as($u_marina, "max.pc(coalesce(pref, 2))")->eval($p1m, null), 2);
        xassert_eqq($this->formula_as($this->u_chair, "count.pc(!pref)")->eval($p1c, null), $npc - 4);
        xassert_eqq($this->formula_as($u_marina, "count.pc(!pref)")->eval($p1m, null), $npc);
        xassert_eqq($this->formula_as($this->u_chair, "sum.pc(isnull(pref))")->eval($p1c, null), 4);
        xassert_eqq($this->formula_as($u_marina, "sum.pc(isnull(pref))")->eval($p1m, null), 0);

        // `all` is never rewritten, whatever its body: a valueless element
        // counts against it, so the two populations give different answers.
        xassert_eqq($this->formula_as($this->u_chair, "all.pc(pref)")->eval($p1c, null), false);
        xassert_eqq($this->formula_as($this->u_chair, "all.pref(pref)")->eval($p1c, null), true);
        xassert_eqq($this->formula_as($u_marina, "all.pref(pref)")->eval($p1m, null), true);

        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_aggregate_pc_collection_not_discarded() {
        // `.pc` means "over the PC" even when the body mentions no one in
        // particular; the `.pc` -> `.pref` convenience must not fire on an
        // expression that has no preference in it.
        $conf = $this->conf;
        $npc = count($conf->viewable_pc_members($this->u_chair));
        xassert_gt($npc, 1);
        $p1c = $conf->checked_paper_by_id(1, $this->u_chair);
        xassert_eqq($this->formula_as($this->u_chair, "count.pc(1)")->eval($p1c, null), $npc);
        xassert_eqq($this->formula_as($this->u_chair, "count.pc(true)")->eval($p1c, null), $npc);
        xassert_eqq($this->formula_as($this->u_chair, "count.pc(pid)")->eval($p1c, null), $npc);

        // ...while an aggregate that *is* about preferences still routes to
        // the preference collection
        $this->seed_paper1_preferences();
        xassert_eqq($this->formula_as($this->u_chair, "count.pc(pref)")->eval($p1c, null), 4);
        $conf->qe("delete from PaperReviewPreference where paperId=1");
    }

    function test_formula_parse_budget() {
        // Parsing is bounded: a very long expression, a very long qualified
        // name, or a chain of named formulas that expands to too many nodes
        // is refused as too complex, quickly and with that one error.
        $u = $this->u_chair;
        $f = Formula::make($u, join("&&", array_fill(0, 500, "pid")));
        xassert($f->ok());
        $f = Formula::make($u, join("&&", array_fill(0, FormulaParser::MAX_COST, "pid")));
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "too complex");
        xassert(!str_contains($f->full_feedback_text(), "xpected"));
        $f = Formula::make($u, str_repeat("a.", 100000) . "a");
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "too complex");
        xassert(!str_contains($f->full_feedback_text(), "not found"));

        // a search is charged for the formulas it parses
        $fx = "formula:(" . join("+", array_fill(0, 300, "pid")) . ")";
        $srch = new PaperSearch($u, join(" OR ", array_fill(0, 40, $fx)));
        xassert_eqq($srch->paper_ids(), []);
        xassert($srch->has_error());
        xassert_str_contains($srch->full_feedback_text(), "too complex");

        // a chain of named formulas is refused when it saves, not when it
        // is later used: 8^5 leaves is too many, 8^2 is fine
        $conf = $this->conf;
        $saved = [];
        $refused = $refused_name = null;
        for ($i = 5; $i >= 0 && $refused === null; --$i) {
            $expr = $i === 5 ? "pid" : join("+", array_fill(0, 8, "zzchain" . ($i + 1)));
            $jr = SearchConfig_API::save_namedformula($u, TestQreq::post(["formula/1/id" => "new", "formula/1/name" => "zzchain{$i}", "formula/1/expression" => $expr]));
            $content = $jr instanceof JsonResult ? $jr->content : $jr;
            if ($content["ok"]) {
                $saved[] = "zzchain{$i}";
            } else {
                $refused = json_encode($content["message_list"]);
                $refused_name = "zzchain{$i}";
            }
        }
        xassert_in_eqq("zzchain3", $saved);
        xassert($refused !== null);
        xassert_str_contains($refused, "too complex");
        xassert(Formula::make($u, "zzchain3")->ok());
        // a refused save leaves no trace, in memory or in the database
        $zz = array_values(array_filter($conf->named_formulas(), function ($nf) { return str_starts_with($nf->name, "zzchain"); }));
        xassert_eqq(count($zz), count($saved));
        xassert_eqq($conf->find_named_formula($refused_name, $u), null);
        // (delete through the API, which keeps the formula caches current)
        $req = []; $n = 0;
        foreach ($conf->named_formulas() as $nf) {
            if (str_starts_with($nf->name, "zzchain")) {
                ++$n;
                $req["formula/{$n}/id"] = (string) $nf->formulaId;
                $req["formula/{$n}/delete"] = 1;
            }
        }
        SearchConfig_API::save_namedformula($u, TestQreq::post($req));
        xassert_eqq($conf->find_named_formula("zzchain3", $u), null);
        xassert_eqq($conf->fetch_ivalue("select count(*) from Formula where name like 'zzchain%'"), 0);
    }

    function test_named_formula_error_context_in_search() {
        // An error inside a stored formula, surfacing through `formula:NAME`
        // in a search, is located in the formula's own text, with the
        // search word it expanded from as context -- not at the formula's
        // offsets misapplied to the search string.
        $conf = $this->conf;
        $u = $this->u_chair;
        $mk = function ($name, $expr) use ($u) {
            $jr = SearchConfig_API::save_namedformula($u, TestQreq::post(["formula/1/id" => "new", "formula/1/name" => $name, "formula/1/expression" => $expr]));
            $content = $jr instanceof JsonResult ? $jr->content : $jr;
            xassert($content["ok"]);
        };
        $mk("zzleaf", "pid * 2");
        $mk("zzroot", "1 + zzleaf + 3");
        // the leaf disappears out from under the root
        $conf->qe("delete from Formula where name='zzleaf'");
        $conf->replace_named_formulas(null);

        $srch = new PaperSearch($u, "3 OR formula:zzroot");
        $srch->paper_ids();
        xassert($srch->has_error());
        $ml = $srch->message_list();
        xassert_eqq(count($ml), 2);
        xassert_str_contains($ml[0]->message, "‘zzleaf’ not found");
        xassert_eqq($ml[0]->context, "1 + zzleaf + 3");
        xassert_eqq(substr($ml[0]->context, $ml[0]->pos1, $ml[0]->pos2 - $ml[0]->pos1), "zzleaf");
        xassert_eqq($ml[1]->landmark, "→ expanded from");
        xassert_eqq($ml[1]->context, "3 OR formula:zzroot");
        xassert_eqq(substr($ml[1]->context, $ml[1]->pos1, $ml[1]->pos2 - $ml[1]->pos1), "formula:zzroot");

        // the same through an inline formula that mentions the stored one
        $srch = new PaperSearch($u, "formula:(pid + zzroot)");
        $srch->paper_ids();
        $ml = $srch->message_list();
        xassert_eqq(count($ml), 3);
        xassert_eqq($ml[0]->context, "1 + zzleaf + 3");
        xassert_eqq($ml[1]->context, "(pid + zzroot)");
        xassert_eqq(substr($ml[1]->context, $ml[1]->pos1, $ml[1]->pos2 - $ml[1]->pos1), "zzroot");
        xassert_eqq($ml[2]->context, "formula:(pid + zzroot)");

        $conf->qe("delete from Formula where name like 'zz%'");
        $conf->replace_named_formulas(null);
    }

    function test_named_formula_self_reference() {
        $conf = $this->conf;
        $u = $this->u_chair;
        $mk = function ($req) use ($u) {
            $jr = SearchConfig_API::save_namedformula($u, TestQreq::post($req));
            return $jr instanceof JsonResult ? $jr->content : $jr;
        };
        xassert($mk(["formula/1/id" => "new", "formula/1/name" => "zza", "formula/1/expression" => "pid + 1"])["ok"]);
        $zza = $conf->find_named_formula("zza", $u);
        xassert($zza instanceof NamedFormula);

        // a save that would make a formula refer to itself is refused,
        // and the stored definition is untouched
        $c = $mk(["formula/1/id" => (string) $zza->formulaId, "formula/1/name" => "zza", "formula/1/expression" => "zza + 1"]);
        xassert(!$c["ok"]);
        xassert_str_contains($c["message_list"][0]->message, "Saved formula ‘zza’ refers to itself");
        xassert_eqq($conf->find_named_formula("zza", $u)->expression, "pid + 1");

        // a cycle that slips past validation is reported once, where it
        // closes, with the expansion path
        xassert($mk(["formula/1/id" => "new", "formula/1/name" => "zzb", "formula/1/expression" => "zza + 1"])["ok"]);
        $conf->qe("update Formula set expression='zzb + 1' where name='zza'");
        $conf->replace_named_formulas(null);
        $f = Formula::make($u, "zza * 2");
        xassert(!$f->ok());
        $ml = $f->message_list();
        xassert_eqq(count($ml), 3);
        xassert_eqq($ml[0]->message, "<0>Saved formula ‘zza’ refers to itself");
        // the field marks a cycle for automatic-tag expansion
        xassert_eqq($ml[0]->field, "circular_reference");
        xassert_eqq($ml[0]->context, "zza + 1");
        xassert_eqq(substr($ml[0]->context, $ml[0]->pos1, $ml[0]->pos2 - $ml[0]->pos1), "zza");
        xassert_eqq($ml[1]->context, "zzb + 1");
        xassert_eqq($ml[2]->context, "zza * 2");
        xassert_eqq($ml[2]->landmark, "→ expanded from");

        $conf->qe("delete from Formula where name like 'zz%'");
        $conf->replace_named_formulas(null);
    }

    function test_formula_aggregate_cost() {
        // Evaluation work is bounded by the loops that aggregates imply,
        // not by how many aggregates a formula uses.
        $u = $this->u_chair;

        // many aggregates over a paper’s reviews are cheap
        xassert(Formula::make($u, "avg(OveMer)+avg(RevExp)+(max(OveMer)-min(OveMer))+stddev(OveMer)+count(OveMer)")->ok());
        xassert(Formula::make($u, join("+", array_fill(0, 30, "avg(OveMer)")))->ok());

        // aggregates still nest at most two deep
        $f = Formula::make($u, "max.pc(sum.pc(count.pc(pid)))");
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "nest too deeply");

        // nested PC aggregates cost the PC size squared per operand, so a
        // large enough body is too expensive...
        $npc = count($this->conf->pc_members());
        $n = intdiv(Formula::MAX_EVAL_COST, $npc * $npc) + 1;
        $body = join("+", array_fill(0, $n, "pid"));
        $f = Formula::make($u, "max.pc(sum.pc({$body}))");
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "too complex");
        // ...while the same body in a single PC loop is fine
        xassert(Formula::make($u, "sum.pc({$body})")->ok());
    }

    function test_stddev_variance_population_default() {
        // plain `stddev`/`var` are population statistics; `_samp`/`.s` are
        // sample statistics
        $f = $this->conf->find_review_field("ovemer");
        $prow = $vs = null;
        foreach ($this->conf->paper_set(["paperId" => range(1, 30)]) as $p) {
            $vs = [];
            foreach ($p->reviews_as_list() as $r) {
                if ($r->reviewSubmitted > 0 && ($v = $r->fval($f)) !== null)
                    $vs[] = $v;
            }
            if (count(array_unique($vs)) > 1) {
                $prow = $this->conf->checked_paper_by_id($p->paperId, $this->u_chair);
                break;
            }
        }
        xassert(!!$prow);
        $n = count($vs);
        $mean = array_sum($vs) / $n;
        $ss = 0.0;
        foreach ($vs as $v) {
            $ss += ($v - $mean) * ($v - $mean);
        }
        $pop = ["var" => $ss / $n, "std" => sqrt($ss / $n)];
        $samp = ["var" => $ss / ($n - 1), "std" => sqrt($ss / ($n - 1))];
        xassert_neqq($pop["var"], $samp["var"]);

        foreach (["stddev" => $pop["std"], "std" => $pop["std"], "stdev" => $pop["std"],
                  "stddev_pop" => $pop["std"], "stdev_pop" => $pop["std"],
                  "stddev.p" => $pop["std"], "stddev.pop" => $pop["std"],
                  "stddev_samp" => $samp["std"], "stdev_samp" => $samp["std"],
                  "stddev.s" => $samp["std"], "stdev.samp" => $samp["std"],
                  "variance" => $pop["var"], "var" => $pop["var"],
                  "variance_pop" => $pop["var"], "var_pop" => $pop["var"],
                  "var.p" => $pop["var"],
                  "variance_samp" => $samp["var"], "var_samp" => $samp["var"],
                  "var.s" => $samp["var"], "variance.samp" => $samp["var"]] as $fn => $want) {
            $fm = $this->formula("{$fn}(OveMer)");
            xassert($fm->ok(), $fn);
            $got = $fm->eval($prow, null);
            xassert(is_float($got) && abs($got - $want) < 1e-9,
                    "{$fn}: expected {$want}, got " . json_encode($got));
        }

        // large values don't lose precision
        foreach (["stddev" => $pop["std"], "stddev_samp" => $samp["std"],
                  "var" => $pop["var"], "var_samp" => $samp["var"]] as $fn => $want) {
            $fm = $this->formula("{$fn}(OveMer + 1000000000.5)");
            $got = $fm->eval($prow, null);
            xassert(is_float($got) && abs($got - $want) < 1e-6,
                    "{$fn} shifted: expected {$want}, got " . json_encode($got));
            $fm = $this->formula("{$fn}(OveMer * 0 + 1000000000.1)");
            xassert_eqq($fm->eval($prow, null), 0.0);
        }

        // a modifier cannot follow an explicit suffix
        xassert(!Formula::make($this->u_chair, "stddev_pop.s(OveMer)")->ok());
    }

    function test_named_formula_depth_limit() {
        $conf = $this->conf;
        $u = $this->u_chair;
        $mk = function ($name, $expr) use ($u) {
            $jr = SearchConfig_API::save_namedformula($u, TestQreq::post(["formula/1/id" => "new", "formula/1/name" => $name, "formula/1/expression" => $expr]));
            xassert(($jr instanceof JsonResult ? $jr->content : $jr)["ok"]);
        };
        // a non-cyclic chain of formulas, each one level deeper than the
        // last; the root formula is depth 1, each expansion one deeper
        $n = FormulaParser::MAXDEPTH - 2;
        $mk("zzc0", "pid");
        for ($i = 1; $i <= $n; ++$i) {
            $mk("zzc{$i}", "zzc" . ($i - 1) . " + 1");
        }
        xassert(Formula::make($u, "zzc" . ($n - 1))->ok());
        $f = Formula::make($u, "zzc{$n}");
        xassert(!$f->ok());
        $ml = $f->message_list();
        xassert_str_contains($ml[0]->message, "nested too deeply");
        // located at the innermost expansion, with the path back to the root
        $contexts = array_values(array_filter(array_map(function ($mi) {
            return $mi->context;
        }, $ml)));
        xassert_eqq($contexts[0], "pid");
        xassert_eqq($contexts[count($contexts) - 1], "zzc{$n}");

        $conf->qe("delete from Formula where name like 'zz%'");
        $conf->replace_named_formulas(null);
    }

    function test_formula_config_flags() {
        $u = $this->u_chair;
        xassert(!Formula::make($u, "pid")->use_viewer_permissions());
        $f = Formula::make($u, "pid", (new FormulaConfig)->set_use_viewer_permissions(true));
        xassert($f->use_viewer_permissions());
        xassert(!Formula::make($u, "pid", (new FormulaConfig)->set_use_viewer_permissions(true)->set_use_viewer_permissions(false))->use_viewer_permissions());

        // an indexed expression needs an aggregate unless indexing is allowed
        $f = Formula::make($u, "pref");
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "Need an aggregate function");
        $f = Formula::make($u, "pref", (new FormulaConfig)->set_allow_indexed(true));
        xassert($f->ok());
        xassert($f->indexed());
    }

    // A PC member's named formula never shadows a field keyword, and site
    // formulas (automatic tags, conditions) never expand PC members' formulas
    function test_pc_named_formula_cannot_shadow_field() {
        $conf = $this->conf;
        $root = $conf->root_user();
        $u_pc = $this->u_lixia;
        xassert($u_pc->isPC && !$u_pc->privChair);
        xassert_eqq($conf->review_form()->field("s01")->search_keyword(), "OveMer");

        // PC member names a formula after the field keyword
        $qreq = TestQreq::post(["formula/1/id" => "new", "formula/1/name" => "OveMer", "formula/1/expression" => "(au:Floyd||0)*10+1"]);
        $jr = SearchConfig_API::save_namedformula($u_pc, $qreq);
        xassert($jr->content["ok"]);
        xassert_eqq(count($jr->content["formulas"]), 1);
        xassert_eqq($jr->content["formulas"][0]["name"] ?? null, "OveMer");
        $nf = null;
        foreach ($conf->named_formulas() as $f) {
            if ($f->name === "OveMer") {
                $nf = $f;
            }
        }
        xassert($nf instanceof NamedFormula);
        xassert_eqq($nf->createdBy, $u_pc->contactId);
        xassert(!$nf->is_global());

        // the field keeps its keyword; the formula is the one renamed
        xassert_eqq($conf->review_form()->field("s01")->search_keyword(), "OveMer");
        xassert_eqq($nf->abbreviation(), "OveMer.1");
        $fs = $conf->find_all_fields("OveMer");
        xassert_eqq(count($fs), 1);
        xassert($fs[0] instanceof ReviewField);
        $fs = $conf->find_all_fields("OveMer.1");
        xassert_eqq(count($fs), 1);
        xassert($fs[0] === $nf);

        // the site user does not see the PC formula at all
        $fs = $conf->find_all_fields("OveMer", Conf::MFLAG_GLOBAL);
        xassert_eqq(count($fs), 1);
        xassert($fs[0] instanceof ReviewField);
        xassert_eqq($conf->find_all_fields("OveMer.1", Conf::MFLAG_GLOBAL), []);
        xassert(Formula::make($root, "avg(OveMer)")->ok());
        $f = Formula::make($root, "OveMer.1");
        xassert(!$f->ok());
        xassert_str_contains($f->full_feedback_text(), "not found");
        // ...including as a `formula:` search or a formula column
        $srch = new PaperSearch($root, ["q" => "formula:OveMer.1", "t" => "all"]);
        xassert_eqq($srch->paper_ids(), []);
        xassert($srch->has_problem());
        xassert_neqq((new PaperSearch($u_pc, ["q" => "formula:OveMer.1", "t" => "s"]))->paper_ids(), []);
        $pl = new PaperList("empty", new PaperSearch($root, ["q" => "1", "t" => "all"]));
        $pl->parse_view("\"OveMer.1\"", ViewCommand::ORIGIN_MAX);
        $pl->text_json();
        xassert_eqq($pl->vcolumns(), []);
        // ...including by its `formula<ID>` column name
        $pl = new PaperList("empty", new PaperSearch($root, ["q" => "1", "t" => "all"]));
        $pl->parse_view("formula{$nf->formulaId}", ViewCommand::ORIGIN_MAX);
        $pl->text_json();
        xassert_eqq($pl->vcolumns(), []);
        $pl = new PaperList("empty", new PaperSearch($u_pc, ["q" => "1", "t" => "s"]));
        $pl->parse_view("formula{$nf->formulaId}", ViewCommand::ORIGIN_MAX);
        $pl->text_json();
        xassert_eqq(count($pl->vcolumns()), 1);

        // the author and the chair can still use it under its own keyword
        xassert(Formula::make($u_pc, "OveMer.1")->ok());
        xassert(Formula::make($this->u_chair, "OveMer.1")->ok());

        // clean up
        $qreq = TestQreq::post(["formula/1/id" => (string) $nf->formulaId, "formula/1/delete" => 1]);
        $jr = SearchConfig_API::save_namedformula($u_pc, $qreq);
        xassert($jr->content["ok"]);
        xassert_eqq($jr->content["formulas"], []);
        foreach ($conf->named_formulas() as $f) {
            xassert_neqq($f->name, "OveMer");
        }
        xassert_eqq($conf->find_all_fields("OveMer.1"), []);
        xassert_eqq($conf->review_form()->field("s01")->search_keyword(), "OveMer");
    }

    function test_topicscore_hidden_reviewer_no_deprecation() {
        // A topicscore formula becomes any-review-indexed for a PC member who
        // can't view the PC (secretPC). It memoizes per reviewer id; a hidden
        // reviewer's id is null, which must not be used as an array key (a PHP
        // 8.5 deprecation).
        $conf = $this->conf;
        xassert_assign($this->u_chair, "paper,action,user\n19,review,mjh@isi.edu\n19,review,lixia@cs.ucla.edu");
        save_review(19, $this->u_mjh, ["ovemer" => 3, "revexp" => 2, "ready" => true]);
        save_review(19, $this->u_lixia, ["ovemer" => 4, "revexp" => 2, "ready" => true]);

        $save_viewrevid = $conf->setting("viewrevid");
        $conf->save_refresh_setting("viewrevid", -1); // PC never sees reviewer identities
        $conf->set_opt("secretPC", true);             // ... and cannot view the PC
        Contact::update_rights();

        $viewer = $conf->checked_user_by_email("mjh@isi.edu");
        xassert(!$viewer->can_view_pc());
        // the viewer sees another reviewer's review on paper 19, identity hidden
        $p19 = $conf->checked_paper_by_id(19, $viewer);
        $hidden = 0;
        foreach ($p19->viewable_reviews_as_display($viewer) as $rr) {
            if ($rr->contactId !== $viewer->contactId
                && !$viewer->can_view_review_identity($p19, $rr)) {
                ++$hidden;
            }
        }
        xassert_gt($hidden, 0);

        // evaluating the any-review-indexed topicscore graph must not raise a
        // null-array-key deprecation for the hidden reviewer
        $fg = new FormulaGraph($viewer, "scatter", "pid", "topicscore");
        $fg->add_dataset(new FormulaGraphDataset("19", "all", "", ""));
        xassert($fg->prepare());
        [$j, $warnings] = $this->graph_json_and_warnings($fg);
        xassert_eqq($warnings, []);

        $conf->set_opt("secretPC", null);
        $conf->save_refresh_setting("viewrevid", $save_viewrevid);
        Contact::update_rights();
    }

    function test_pcconflict_hidden_reviewer_no_deprecation() {
        // as for topicscore: a hidden reviewer's id is null, and must not be
        // used as an array key
        $conf = $this->conf;
        xassert_assign($this->u_chair, "paper,action,user\n19,review,mjh@isi.edu\n19,review,lixia@cs.ucla.edu");
        save_review(19, $this->u_mjh, ["ovemer" => 3, "revexp" => 2, "ready" => true]);
        save_review(19, $this->u_lixia, ["ovemer" => 4, "revexp" => 2, "ready" => true]);

        $save_viewrevid = $conf->setting("viewrevid");
        $conf->save_refresh_setting("viewrevid", -1);
        $conf->set_opt("secretPC", true);
        Contact::update_rights();

        $viewer = $conf->checked_user_by_email("mjh@isi.edu");
        xassert(!$viewer->can_view_pc());
        $fg = new FormulaGraph($viewer, "scatter", "pid", "pcconflict");
        $fg->add_dataset(new FormulaGraphDataset("19", "all", "", ""));
        xassert($fg->prepare());
        [$j, $warnings] = $this->graph_json_and_warnings($fg);
        xassert_eqq($warnings, []);

        $conf->set_opt("secretPC", null);
        $conf->save_refresh_setting("viewrevid", $save_viewrevid);
        Contact::update_rights();
    }

    function test_review_indexed_preference_hidden_reviewer() {
        // A review-indexed preference looks up preferences by reviewer id,
        // which is null for a reviewer the viewer can't identify; a null
        // array key is a PHP 8.5 deprecation. The lookup needs a viewer who
        // sees every preference, an administrator, and only a token without
        // `review:read` hides reviewers from one. Such a token hides the
        // reviews too, so the review loop never meets a hidden reviewer.
        $conf = $this->conf;
        xassert_assign($this->u_chair, "paper,action,user\n19,review,mjh@isi.edu\n19,review,lixia@cs.ucla.edu");
        xassert_assign($this->u_chair, "paper,action,user,preference\n19,pref,mjh@isi.edu,7\n19,pref,lixia@cs.ucla.edu,-3");

        $u = $conf->fresh_user_by_id($this->u_chair->contactId);
        $u->set_scope("preference:read");
        $p19 = $conf->checked_paper_by_id(19, $u);
        xassert_eqq($u->view_preference_state($p19), Contact::VIEWPREF_ALL);
        $rrows = $p19->reviews_as_list();
        xassert_gt(count($rrows), 0);
        foreach ($rrows as $rrow) {
            xassert(!$u->can_view_review_identity($p19, $rrow));
        }

        $warnings = [];
        set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$warnings) {
            $warnings[] = "{$errstr} @ " . basename($errfile) . ":{$errline}";
            return true;
        });
        try {
            $eval = function ($expr) use ($u, $p19) {
                $f = Formula::make($u, $expr);
                xassert($f->ok(), $expr);
                return $f->prepare()->eval($p19, null);
            };
            // every preference is visible...
            xassert_eqq($eval("sum.pref(pref)"), 4);
            // ...but no review is, so review-indexed preferences find nothing
            xassert_eqq($eval("count.re(1)"), 0);
            xassert_eqq($eval("sum.re(pref)"), null);
            xassert_eqq($eval("count.re(pref > 0)"), 0);
        } finally {
            restore_error_handler();
        }
        xassert_eqq($warnings, []);

        xassert_assign($this->u_chair, "paper,action,user,preference\n19,pref,mjh@isi.edu,0\n19,pref,lixia@cs.ucla.edu,0");
    }
}
