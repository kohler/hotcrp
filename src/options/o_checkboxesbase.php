<?php
// o_checkboxesbase.php -- HotCRP helper class for checkboxes & topics options
// Copyright (c) 2006-2023 Eddie Kohler; see LICENSE.

abstract class CheckboxesBase_PaperOption extends PaperOption {
    /** @var int */
    protected $min_count = 0;
    /** @var int */
    protected $max_count = 0;
    /** @var bool */
    protected $compact = false;

    function __construct(Conf $conf, $args) {
        parent::__construct($conf, $args);
        if (!isset($args->min) && $this->required > 0) {
            $this->min_count = 1;
        } else {
            $this->min_count = $args->min ?? 0;
        }
        $this->max_count = $args->max ?? 0;
        if ($this->min_count > 0 && $this->required === 0) {
            $this->set_required(self::REQ_SUBMIT);
        }
    }


    function jsonSerialize() {
        $j = parent::jsonSerialize();
        if ($this->min_count > 1) {
            $j->min = $this->min_count;
        }
        if ($this->max_count > 0) {
            $j->max = $this->max_count;
        }
        return $j;
    }

    function export_setting() {
        $sfs = parent::export_setting();
        $sfs->min = $this->min_count;
        $sfs->max = $this->max_count;
        return $sfs;
    }

    /** @return TopicSet */
    abstract function topic_set();

    /** @param ?Contact $user
     * @return array<int,int> */
    function interests($user) {
        return [];
    }


    function field_fmt_context() {
        return [new FmtArg("min", $this->min_count), new FmtArg("max", $this->max_count)];
    }


    function value_check(PaperValue $ov, Contact $user) {
        if (!$this->test_exists($ov->prow)) {
            return;
        }
        $n = $ov->value_count();
        if ($ov->has_anno("new_values")) {
            $n += count($ov->anno("new_values"));
        }
        if ($this->min_count > 0
            && !$ov->prow->allow_absent()
            && $n < $this->min_count) {
            $ov->error($this->conf->_("<0>At least {min} selections required", new FmtArg("min", $this->min_count), new FmtArg("max", $this->max_count), new FmtArg("type", $this->type)));
        }
        if ($this->max_count > 0
            && $n > $this->max_count) {
            $ov->error($this->conf->_("<0>At most {max} selections allowed", new FmtArg("min", $this->min_count), new FmtArg("max", $this->max_count), new FmtArg("type", $this->type)));
        }
    }

    /** @return list<int> */
    function sorted_value_list(PaperValue $ov) {
        $vs = $ov->value_list();
        if (count($vs) > 1) {
            $this->topic_set()->sort($vs);
        }
        return $vs;
    }

    function value_export_json(PaperValue $ov, PaperExport $pex) {
        $vs = $this->sorted_value_list($ov);
        if (!empty($vs)) {
            $tmap = $this->topic_set();
            $vs = array_map(function ($t) use ($tmap) { return $tmap[$t]; }, $vs);
        }
        return $vs;
    }

    function value_store(PaperValue $ov, PaperStatus $ps) {
        $badvs = $ov->anno("bad_values") ?? [];
        if (!empty($badvs)) {
            $ov->warning($ps->_("<0>Options {:list} not found", $badvs, new FmtArg("type", $this->type)));
        }
    }

    function parse_qreq(PaperInfo $prow, Qrequest $qreq) {
        $vs = [];
        foreach ($this->topic_set() as $tid => $tname) {
            $v = $qreq["{$this->formid}:{$tid}"] ?? "";
            if ($v !== "" && $v !== "0") {
                $vs[$tid] = null;
            }
        }
        $v = $qreq[$this->formid] ?? "";
        if ($v !== "" && $v !== "0" && ctype_digit($v)) {
            $tid = intval($v);
            if ($this->topic_set()->name($tid) !== null) {
                $vs[$tid] = null;
            }
        }
        return PaperValue::make_multi($prow, $this, array_keys($vs), array_values($vs));
    }

    function parse_json_user(PaperInfo $prow, $j, Contact $user) {
        $bad = false;
        if (is_object($j) || (is_array($j) && !array_is_list($j))) {
            $j = array_keys(array_filter((array) $j, function ($x) use (&$bad) {
                if ($x !== null && $x !== false && $x !== true) {
                    $bad = true;
                }
                return $x === true;
            }));
        } else if ($j === false) {
            $j = [];
        } else if (is_string($j)) {
            $j = [$j];
        }
        if (!is_array($j) || $bad) {
            return PaperValue::make_estop($prow, $this, "<0>Validation error");
        }

        $topicset = $this->topic_set();
        $vs = $badvs = $newvs = [];
        foreach ($j as $tk) {
            if (is_int($tk)) {
                if (isset($topicset[$tk])) {
                    $vs[$tk] = null;
                } else {
                    $badvs[] = $tk;
                }
            } else if (!is_string($tk)) {
                return PaperValue::make_estop($prow, $this, "<0>Validation error");
            } else if (($tk = trim($tk)) !== "") {
                $tid = $topicset->find_exact($tk);
                if ($tid !== null) {
                    $vs[$tid] = null;
                } else if ($topicset->auto_add()
                           && !$topicset->find_exact_ambiguous()) {
                    $newvs[] = $tk;
                    $topicset->mark_auto_add($tk);
                } else {
                    $badvs[] = $tk;
                }
            }
        }

        $ov = PaperValue::make_multi($prow, $this, array_keys($vs), array_values($vs));
        if (!empty($badvs)) {
            $ov->set_anno("bad_values", $badvs);
        }
        if (!empty($newvs)) {
            $ov->set_anno("new_values", $newvs);
        }
        return $ov;
    }

    /** @param FieldChangeSet $fcs */
    function strip_unchanged_qreq(PaperInfo $prow, Qrequest $qreq, $fcs) {
        if ($this->min_count !== 1 || $this->max_count !== 1) {
            $basev = $prow->base_option($this);
            foreach ($this->topic_set() as $tid => $tname) {
                if ($fcs->test("{$this->formid}:{$tid}") === FieldChangeSet::UNCHANGED) {
                    $qreq["{$this->formid}:{$tid}"] = in_array($tid, $basev->value_list(), true) ? "1" : "";
                }
            }
        }
    }

    private function render_checkbox($tid, $checked, $arg) {
        if ($this->min_count === 1 && $this->max_count === 1) {
            return Ht::radio($this->formid, $tid, $checked, $arg);
        }
        return Ht::checkbox("{$this->formid}:{$tid}", 1, $checked, $arg);
    }

    function print_web_edit(PaperTable $pt, $ov, $reqov) {
        $pt->print_editable_option_papt($this, null, [
            "id" => $this->readable_formid(), "for" => false, "fieldset" => true
        ]);
        $topicset = $this->topic_set();
        echo '<div class="papev"><ul class="ctable',
            $this->compact ? ' compact' : '',
            count($topicset) < 7 ? ' column-count-1' : '',
            '">';
        if ($this->min_count === 1 && $this->max_count === 1) {
            $arg = ["id" => false];
        } else if ($this->max_count === 1) {
            $arg = ["id" => false, "class" => "uic js-range-radio",
                    "data-range-type" => $this->formid];
        } else {
            $arg = ["id" => false, "class" => "uic js-range-click",
                    "data-range-type" => $this->formid];
        }
        foreach ($topicset->group_list() as $tg) {
            if (($isgroup = $tg->nontrivial())) {
                echo '<li class="ctelt cteltg"><div class="ctelti">';
                if ($tg->has_group_topic()) {
                    $arg["data-default-checked"] = in_array($tg->tid, $ov->value_list(), true);
                    $checked = in_array($tg->tid, $reqov->value_list(), true);
                    echo '<label class="checki cteltx"><span class="checkc">',
                        $this->render_checkbox($tg->tid, $checked, $arg),
                        '</span>', $topicset->unparse_name_html($tg->tid), '</label>';
                } else {
                    echo '<div class="cteltx">', $tg->unparse_name_html(), '</div>';
                }
                echo '<div class="checki">';
            }
            foreach ($tg->proper_members() as $tid) {
                if ($isgroup) {
                    $tname = $topicset->unparse_subtopic_name_html($tid);
                } else {
                    $tname = $topicset->unparse_name_html($tid);
                }
                $arg["data-default-checked"] = in_array($tid, $ov->value_list(), true);
                $checked = in_array($tid, $reqov->value_list(), true);
                echo ($isgroup ? '<label class="checki cteltx">' : '<li class="ctelt"><label class="checki ctelti">'),
                    '<span class="checkc">',
                    $this->render_checkbox($tid, $checked, $arg),
                    '</span>', $tname, '</label>',
                    ($isgroup ? '' : '</li>');
            }
            if ($isgroup) {
                echo '</div></div></li>';
            }
        }
        if ($topicset->count() === 0) {
            echo '<li class="ctelt celtg"><div class="ctelti"><em>(No options defined)</em></div></li>';
        }
        echo "</ul></div></fieldset>\n\n";
    }

    function print_web_edit_hidden(PaperTable $pt, $ov) {
        if ($this->min_count === 1 && $this->max_count === 1) {
            parent::print_web_edit_hidden($pt, $ov);
            return;
        }
        echo '<fieldset name="', $this->formid, '" role="none" hidden>';
        $topicset = $this->topic_set();
        foreach ($topicset->group_list() as $tg) {
            foreach ($tg->members() as $tid) {
                $checked = in_array($tid, $ov->value_list(), true);
                echo $this->render_checkbox($tid, $checked, ["disabled" => true]);
            }
        }
        echo '</fieldset>';
    }

    function render(FieldRender $fr, PaperValue $ov) {
        $vs = $this->sorted_value_list($ov);
        if (empty($vs)) {
            return;
        } else if ($fr->want(FieldRender::CFTEXT)) {
            $this->render_text($fr, $vs);
            return;
        }
        $interests = $this->interests($fr->user);
        $keyword = $fr->user && $fr->user->isPC ? $this->search_keyword() : null;
        $lenclass = count($vs) < 4 ? "long" : "short";
        $topicset = $this->topic_set();
        $ts = [];
        foreach ($vs as $tid) {
            $t = '<li class="topicti';
            if ($interests) {
                $t .= ' topic' . ($interests[$tid] ?? 0);
            }
            $tname = $topicset->name($tid);
            $x = $topicset->unparse_name_html($tid);
            if ($keyword !== null) {
                $x = $this->conf->hotlink($x, "search", ["q" => "{$keyword}:" . SearchWord::quote($tname)], ["class" => "q"]);
            }
            $ts[] = "{$t}\">{$x}</li>";
            $lenclass = TopicSet::max_topici_lenclass($lenclass, $tname);
        }
        $fr->title = $this->title(new FmtArg("count", count($ts)));
        $fr->set_html("<ul class=\"topict topict-{$lenclass}\">" . join("", $ts) . '</ul>');
        $fr->value_long = true;
    }

    /** @param list<int> $vs */
    private function render_text(FieldRender $fr, $vs) {
        $ts = [];
        $topicset = $this->topic_set();
        foreach ($vs as $tid) {
            $ts[] = $topicset->name($tid);
        }
        $fr->set_text(join("\n", $ts));
    }

    function parse_search(SearchWord $sword, PaperSearch $srch) {
        return $this->parse_topic_set_search($sword, $srch, $this->topic_set(), true);
    }

    function present_script_expression() {
        if ($this->min_count === 1 && $this->max_count === 1) {
            return ["type" => "dropdown", "formid" => $this->formid];
        }
        return ["type" => "checkboxes", "formid" => $this->formid];
    }

    function match_script_expression($values) {
        if ($this->min_count === 1 && $this->max_count === 1) {
            return ["type" => "in", "child" => [$this->present_script_expression()], "values" => $values];
        }
        return ["type" => "checkboxes", "formid" => $this->formid, "values" => $values];
    }
}
