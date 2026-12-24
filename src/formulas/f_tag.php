<?php
// formulas/f_tag.php -- HotCRP helper class for formula expressions
// Copyright (c) 2009-2026 Eddie Kohler; see LICENSE.

class Tag_Fexpr extends Fexpr {
    /** @var string */
    private $tag;
    /** @var TagSearchMatcher */
    private $tsm;
    /** @var bool */
    private $isvalue;
    function __construct($tag, TagSearchMatcher $tsm, $isvalue) {
        parent::__construct("tag");
        $this->tag = $tag;
        $this->tsm = $tsm;
        $this->isvalue = $isvalue;
        $this->set_format($isvalue ? Fexpr::FNUMERIC : Fexpr::FTAGVALUE);
    }
    static function parse_modifier(FormulaCall $ff, $arg) {
        if (!$ff->rawargs && $arg[0] !== ".") {
            $ff->rawargs[] = substr($arg, 1);
            return true;
        } else if (count($ff->rawargs) === 1 && $arg[0] === ":") {
            $ff->rawargs[0] .= $arg;
            return true;
        }
        return false;
    }
    static function make(FormulaCall $ff) {
        if (!$ff->check_nargs_range(count($ff->rawargs), 1, 1)) {
            return null;
        }
        if (!preg_match('{\A\(?#?((?:|~~?|\S+~)' . TAG_REGEX_NOTWIDDLE . ')\)?\z}', $ff->rawargs[0], $m)) {
            $ff->lerror("<0>Invalid tag ‘{$ff->rawargs[0]}’");
            return null;
        }
        if (!$ff->user->can_view_tags()) {
            return Fexpr::cnever();
        }
        $tag = $m[1];
        $pc_indexed = str_starts_with($tag, "_~");
        $tsm = new TagSearchMatcher($ff->user);
        $tsm->add_check_tag($pc_indexed ? substr($tag, 1) : $tag);
        foreach ($tsm->error_ftexts() as $e) {
            $ff->lerror($e);
        }
        if (!$tsm->single_tag()) {
            if (!$tsm->error_ftexts()) {
                $ff->lerror("<0>Single tag required");
            }
            return null;
        }
        if (!$pc_indexed
            && $ff->conf->is_updating_automatic_tags()
            && ($stag = $tsm->single_tag())
            && ($ti = $ff->conf->tags()->find($stag))
            && $ti->is(TagInfo::TF_AUTOSEARCH)) {
            return self::make_expand_automatic($ff, $ti, $ff->kwdef->is_value);
        }
        return new Tag_Fexpr($tag, $tsm, $ff->kwdef->is_value);
    }
    static function make_expand_automatic(FormulaCall $ff, TagInfo $ti, $isvalue) {
        if ($ti->recursion) {
            $ff->parser->lerror_circular($ff->pos1, $ff->pos2, "<0>Automatic tag #{} refers to itself", $ti->tag);
            return Fexpr::cerror();
        }
        try {
            $ti->recursion = true;
            $st = $ti->automatic_search_term();
            $parser = $ff->parser->make_nested($ti->automatic_formula_expression(), null, $ff->pos1, $ff->pos2);
            $vfe = $parser->parse();
        } finally {
            $ti->recursion = false;
        }
        '@phan-var-force SearchTerm $st';
        '@phan-var-force Fexpr $vfe';

        if ($st->get_float("circular_reference")) {
            $ff->parser->lerror_circular($ff->pos1, $ff->pos2, "<0>Automatic tag #{} refers to itself", $ti->tag);
            return Fexpr::cerror();
        }

        $sfe = new Search_Fexpr($ff->formula, $st);
        if (!$isvalue) {
            $vfe = new Or_Fexpr($vfe, Fexpr::ctrue());
        }
        return new And_Fexpr($sfe, $vfe);
    }
    static function tag_value($tags, $search, $isvalue) {
        $p = stripos($tags, $search);
        if ($p === false) {
            return false;
        }
        $value = (float) substr($tags, $p + strlen($search));
        return $isvalue || $value !== (float) 0 ? $value : true;
    }
    /** @return string */
    function tag() {
        return $this->tag;
    }
    function about() {
        return SearchTerm::ABOUT_TAGS;
    }
    function inferred_index() {
        if (str_starts_with($this->tag, "_~")) {
            return Fexpr::IDX_PC;
        }
        return 0;
    }
    function compile(FormulaCompiler $state) {
        $tag = $this->tsm->single_tag();
        if (str_starts_with($this->tag, "_~")) {
            $str = "\" \" . (" . $state->current_uid() . ") . "
                . var_export(substr($tag, strpos($tag, "~")) . "#", true);
        } else {
            $str = var_export(" {$tag}#", true);
        }
        $tags = $state->prow_tags();
        $jvalue = json_encode($this->isvalue);
        return "Tag_Fexpr::tag_value({$tags},{$str},{$jvalue})";
    }
    #[\ReturnTypeWillChange]
    function jsonSerialize() {
        return ["op" => "tag", "tag" => $this->tag];
    }
}
