<?php
// formula.php -- HotCRP helper class for formula expressions
// Copyright (c) 2009-2026 Eddie Kohler; see LICENSE.

final class FormulaRangeAnno implements JsonSerializable {
    /** @var int */
    public $pos1;
    /** @var int */
    public $pos2;
    /** @var string */
    public $description;

    function __construct($pos1, $pos2, $description) {
        $this->pos1 = $pos1;
        $this->pos2 = $pos2;
        $this->description = $description;
    }

    #[\ReturnTypeWillChange]
    function jsonSerialize() {
        return (array) $this;
    }
}

final class FormulaTypechecker {
    /** @var Formula */
    public $formula;
    /** @var list<Aggregate_Fexpr> */
    public $nest = [];
    /** @var int */
    public $eval_cost = 0;

    function __construct(Formula $formula) {
        $this->formula = $formula;
    }
    function fexpr_lerror(Fexpr $expr, ...$args) {
        $this->formula->fexpr_lerror($expr, ...$args);
    }
}

abstract class Fexpr implements JsonSerializable {
    /** @var string */
    public $op = "";
    /** @var list<Fexpr> */
    public $args = [];
    /** @var int */
    private $_format = 0;
    /** @var mixed */
    private $_format_detail;
    /** @var ?int */
    public $pos1;
    /** @var ?int */
    public $pos2;
    /** @var ?SearchStringContext */
    public $string_context;

    const IDX_NONE = 0;
    const IDX_PC = 0x01;
    const IDX_REVIEW = 0x02;
    const IDX_MY = 0x04;
    const IDX_PC_SET_PRIVATE_TAG = 0x08;
    const IDX_CREVIEW = 0x10;
    const IDX_ANYREVIEW = 0x20;
    const IDX_PREF = 0x40;
    const IDXM_REVIEW = 0x32;
    const IDXM_PCLIKE = 0x49;

    const FUNKNOWN = 0;
    const FNULL = 1;
    const FERROR = 2;
    const FNUMERIC = 3; /* first real format */
    const FBOOL = 4;
    const FROUND = 5;
    const FREVTYPE = 6;
    const FDECISION = 7;
    const FPREFEXPERTISE = 8;
    const FREVIEWER = 9;
    const FREVIEWFIELD = 10;
    const FTAG = 11; // used in formulagraph.php
    const FSEARCH = 12; // used in formulagraph.php
    const FTAGVALUE = 13;
    const FDATE = 14; // FDATE..FTIMEDELTA must be consecutive
    const FTIME = 15;
    const FDATEDELTA = 16;
    const FTIMEDELTA = 17;
    const FSUBFIELD = 18;
    const FPID = 19;

    const FORMAT_DESCRIPTIONS = [
        "unknown", "null", "error", "number", "bool",
        "review round", "review type", "decision", "expertise", "reviewer",
        "review field", "tag", "search", "tag value", "date",
        "time", "duration", "duration", "submission field", "paper"
    ];

    /** @param list<Fexpr> $args */
    function __construct($op = null, $args = []) {
        if (is_string($op)) {
            $this->op = $op;
            $this->args = $args;
        } else {
            assert($op instanceof FormulaCall);
            $this->op = $op->name;
            $this->args = $op->args;
            $this->pos1 = $op->pos1;
            $this->pos2 = $op->pos2;
            $this->string_context = $op->parser->string_context;
        }
    }

    /** @param Fexpr $x */
    function add($x) {
        $this->args[] = $x;
    }

    /** @param int $pos1
     * @param int $pos2
     * @param ?SearchStringContext $context */
    function apply_strspan($pos1, $pos2, $context) {
        $this->pos1 = $pos1;
        $this->pos2 = $pos2;
        $this->string_context = $context;
        return $this;
    }


    /** @return int */
    function format() {
        return $this->_format;
    }

    /** @return bool */
    final function ok() {
        return $this->_format !== self::FERROR;
    }

    /** @return bool */
    final function has_format() {
        return $this->_format !== self::FUNKNOWN;
    }

    /** @return bool */
    final function math_format() {
        return $this->_format !== self::FREVIEWER
            && $this->_format !== self::FSUBFIELD;
    }

    /** @return bool */
    final function nonnullable_format() {
        return $this->_format === self::FNUMERIC
            || $this->_format === self::FPID
            || $this->_format === self::FBOOL;
    }

    /** @return bool */
    final function nonnull_format() {
        return $this->nonnullable_format() && $this->_format_detail;
    }

    /** @return mixed */
    final function format_detail() {
        return $this->_format_detail;
    }

    /** @return string */
    final function format_description() {
        if ($this->_format === Fexpr::FREVIEWFIELD) {
            return $this->_format_detail->name;
        } else if ($this->_format === Fexpr::FSUBFIELD) {
            return $this->_format_detail->name;
        }
        return Fexpr::FORMAT_DESCRIPTIONS[$this->_format];
    }

    /** @param int $format
     * @param mixed $format_detail */
    final function set_format($format, $format_detail = null) {
        assert($this->_format === Fexpr::FUNKNOWN);
        $this->_format = $format;
        $this->_format_detail = $format_detail;
    }

    final function set_format_error() {
        $this->_format = Fexpr::FERROR;
        $this->_format_detail = null;
    }


    /** @return string */
    function disallowed_use_error() {
        return "<0>Expression of type " . $this->format_description() . " can’t be used here";
    }

    function typecheck_resolve_neighbors(FormulaTypechecker $ftch) {
        foreach ($this->args as $i => $a) {
            if (!$a->has_format()
                && ($b = $this->args[$i ? $i - 1 : $i + 1] ?? null)) {
                $a->resolve_neighbor($ftch, $b);
            }
        }
    }

    /** @param Fexpr $e */
    function resolve_neighbor(FormulaTypechecker $ftch, $e) {
    }

    /** @param bool $ismath
     * @return bool */
    function typecheck_arguments(FormulaTypechecker $ftch, $ismath = false) {
        $ok = true;
        foreach ($this->args as $a) {
            $ok = $a->typecheck($ftch)
                && (!$ismath || $a->typecheck_math_format($ftch))
                && $ok;
        }
        if (!$ok) {
            return false;
        }
        $ftch->eval_cost += 1;
        if ($this->_format === Fexpr::FUNKNOWN
            || ($this->nonnullable_format() && $this->_format_detail === null)) {
            $this->_typecheck_format();
        }
        return true;
    }

    private function _typecheck_format() {
        $commonf = null;
        $inferred = $this->inferred_format();
        $nonnull = !empty($inferred);
        foreach ($inferred ?? [] as $fe) {
            $nonnull = $nonnull && $fe->nonnull_format();
            if ($fe->format() < Fexpr::FNUMERIC || $fe->format() === Fexpr::FPID) {
                /* treat as plain numeric: any operation devolves FPID */
            } else if (!$commonf) {
                $commonf = $fe;
            } else if ($commonf->_format !== $fe->_format
                       || (!$commonf->nonnullable_format()
                           && $commonf->_format_detail !== $fe->_format_detail)) {
                $commonf = null;
                break;
            }
        }
        if ($this->_format === Fexpr::FUNKNOWN) {
            $this->_format = $commonf ? $commonf->_format : Fexpr::FNUMERIC;
            $this->_format_detail = $commonf && !$commonf->nonnullable_format() ? $commonf->_format_detail : $nonnull;
        }
        if ($this->nonnullable_format() && $this->_format_detail === null) {
            $this->_format_detail = $nonnull;
        }
    }

    /** @return bool */
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch);
    }

    /** @return ?list<Fexpr> */
    function inferred_format() {
        return null;
    }

    /** @return ?list<Fexpr> */
    static function inferred_numeric_format(Fexpr $fexpr) {
        $f = $fexpr->format();
        if ($f === self::FBOOL || $f === self::FTAGVALUE || $f === self::FPID) {
            return null;
        }
        return [$fexpr];
    }

    /** @return bool */
    function typecheck_math_format(FormulaTypechecker $ftch) {
        if ($this->math_format()) {
            return true;
        }
        $ftch->fexpr_lerror($this, $this->disallowed_use_error());
        return false;
    }

    /** @return list<Fexpr> */
    function null_controllers() {
        return empty($this->args) ? [$this] : $this->argument_null_controllers();
    }

    /** @return list<Fexpr> */
    final function argument_null_controllers() {
        $nc = [];
        foreach ($this->args as $e) {
            array_push($nc, ...$e->null_controllers());
        }
        return $nc;
    }

    /** @return int */
    function about() {
        $a = 0;
        foreach ($this->args as $e) {
            $a |= $e->about();
        }
        return $a;
    }

    /** @return int */
    function inferred_index() {
        $index = 0;
        foreach ($this->args as $a) {
            $index |= $a->inferred_index();
        }
        return $index;
    }

    /** @return int */
    final function some_inferred_index() {
        $index = $this->inferred_index();
        if ($index === 0 || ($index & ($index - 1)) === 0) {
            return $index;
        }
        for ($i = 1; ($i & $index) === 0; $i <<= 1) {
        }
        return $i;
    }

    /** @param string $t
     * @return string */
    static function cast_bool($t) {
        return "({$t} !== null ? (bool) {$t} : null)";
    }

    /** @param string $expr
     * @param string ...$ts
     * @return string */
    protected function check_null_args($expr, ...$ts) {
        assert(count($ts) === count($this->args));
        $nc = [];
        foreach ($this->args as $i => $e) {
            if (!$e->nonnull_format())
                $nc[] = "{$ts[$i]} !== null";
        }
        if (empty($nc)) {
            return $expr;
        }
        return "(" . join(" && ", $nc) . " ? {$expr} : null)";
    }

    /** @return bool */
    function allow_autoaggregate() {
        return false;
    }

    abstract function compile(FormulaCompiler $state);

    /** @param ?Fexpr $other_expr */
    function compiled_relation($cmp, $other_expr = null) {
        if ($this->_format === Fexpr::FREVIEWFIELD
            && $this->_format_detail->flip_relation()
            && (!$other_expr
                || ($other_expr->format() === Fexpr::FREVIEWFIELD
                    && $other_expr->_format_detail === $this->_format_detail))) {
            return CountMatcher::flip_unparsed_relation($cmp);
        }
        return $cmp;
    }

    /** @param array<int,true> &$oids */
    function paper_options(&$oids) {
        foreach ($this->args as $a) {
            $a->paper_options($oids);
        }
    }

    #[\ReturnTypeWillChange]
    function jsonSerialize() {
        if ($this->op) {
            $x = ["op" => $this->op];
        } else {
            $x = ["type" => get_class($this)];
        }
        foreach ($this->args as $e) {
            $x["args"][] = $e->jsonSerialize();
        }
        return $x;
    }


    /** @param list<FormulaRangeAnno> &$ranges
     * @param string $description */
    final function record_range_anno(&$ranges, $description) {
        if ($this->pos1 !== null
            && $this->pos2 !== null
            && $this->string_context->parent === null) {
            $ranges[] = new FormulaRangeAnno($this->pos1, $this->pos2, $description);
        }
    }

    /** @param list<FormulaRangeAnno> &$ranges */
    function collect_range_anno(&$ranges) {
        foreach ($this->args as $e) {
            $e->collect_range_anno($ranges);
        }
    }

    /** @return Constant_Fexpr */
    static function cnull() {
        return new Constant_Fexpr("null", Fexpr::FNULL);
    }
    /** @return Constant_Fexpr */
    static function cnever() {
        return self::cnull();
    }
    /** @return Constant_Fexpr */
    static function cerror() {
        return new Constant_Fexpr("null", Fexpr::FERROR);
    }
    /** @return Constant_Fexpr */
    static function czero() {
        return new Constant_Fexpr("0", Fexpr::FNUMERIC);
    }
    /** @return Constant_Fexpr */
    static function cfalse() {
        return new Constant_Fexpr("false", Fexpr::FBOOL);
    }
    /** @return Constant_Fexpr */
    static function ctrue() {
        return new Constant_Fexpr("true", Fexpr::FBOOL);
    }
}

class Constant_Fexpr extends Fexpr {
    /** @var null|int|float|string */
    private $x;
    /** @param null|int|float|string $x
     * @param int $format */
    function __construct($x, $format) {
        $this->x = $x;
        $fd = $format === self::FNUMERIC || $format === self::FBOOL ? true : null;
        $this->set_format($format, $fd);
    }
    private function _check_revtype() {
        $rsm = new ReviewSearchMatcher;
        if ($rsm->apply_review_type($this->x)) {
            $this->x = $rsm->review_type();
            return true;
        }
        return false;
    }
    function typecheck(FormulaTypechecker $ftch) {
        if ($this->format() === Fexpr::FREVTYPE
            && is_string($this->x)
            && !$this->_check_revtype()) {
            $ftch->fexpr_lerror($this, "<0>Review type ‘{$this->x}’ not found");
            return false;
        } else if (!$this->has_format()) {
            $this->set_format(Fexpr::FERROR);
            $ftch->fexpr_lerror($this, "<0>Term ‘{$this->x}’ not found");
            return false;
        }
        $ftch->eval_cost += 1;
        return true;
    }
    function compile(FormulaCompiler $state) {
        return $this->x;
    }
    function jsonSerialize() {
        if ($this->x === "null") {
            return null;
        } else if ($this->x === "true") {
            return true;
        } else if ($this->x === "false") {
            return false;
        } else if (is_numeric($this->x)) {
            return (float) $this->x;
        }
        return $this->x;
    }
}

class Ternary_Fexpr extends Fexpr {
    function __construct($e0, $e1, $e2) {
        parent::__construct("?:", [$e0, $e1, $e2]);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch);
    }
    function inferred_format() {
        return [$this->args[1], $this->args[2]];
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t = $state->ltemp($this->args[0]->compile($state));
        $tt = $state->ltemp($this->args[1]->compile($state));
        $tf = $state->ltemp($this->args[2]->compile($state));
        return "({$t} ? {$tt} : {$tf})";
    }
    function allow_autoaggregate() {
        return $this->args[0]->allow_autoaggregate()
            && $this->args[2]->format() === Fexpr::FNULL;
    }
}

class Equality_Fexpr extends Fexpr {
    function __construct($op, $e0, $e1) {
        assert($op === "==" || $op === "!=");
        parent::__construct($op, [$e0, $e1]);
        $this->set_format(Fexpr::FBOOL);
    }
    function typecheck(FormulaTypechecker $ftch) {
        $this->typecheck_resolve_neighbors($ftch);
        return $this->typecheck_arguments($ftch);
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return $this->check_null_args("{$t1} {$this->op} {$t2}", $t1, $t2);
    }
}

class Inequality_Fexpr extends Fexpr {
    function __construct($op, $e0, $e1) {
        assert(in_array($op, ["<", ">", "<=", ">="], true));
        parent::__construct($op, [$e0, $e1]);
        $this->set_format(Fexpr::FBOOL);
    }
    function typecheck(FormulaTypechecker $ftch) {
        $this->typecheck_resolve_neighbors($ftch);
        return $this->typecheck_arguments($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        $op = $this->args[0]->compiled_relation($this->op, $this->args[1]);
        return $this->check_null_args("{$t1} {$op} {$t2}", $t1, $t2);
    }
}

class And_Fexpr extends Fexpr {
    function __construct($e0, $e1) {
        parent::__construct("&&", [$e0, $e1]);
    }
    function inferred_format() {
        return $this->args;
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return "({$t1} ? {$t2} : {$t1})";
    }
    function allow_autoaggregate() {
        return $this->args[0]->allow_autoaggregate()
            || $this->args[1]->allow_autoaggregate();
    }
}

class Or_Fexpr extends Fexpr {
    function __construct($e0, $e1) {
        parent::__construct("||", [$e0, $e1]);
    }
    function inferred_format() {
        return $this->args;
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return "({$t1} ? : {$t2})";
    }
}

class Xor_Fexpr extends Fexpr {
    function __construct($e0, $e1) {
        parent::__construct("^^", [$e0, $e1]);
    }
    function inferred_format() {
        return $this->args;
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return "({$t1} && {$t2} ? null : ({$t1} ? : {$t2}))";
    }
}

class Not_Fexpr extends Fexpr {
    function __construct(Fexpr $e) {
        parent::__construct("!", [$e]);
        $this->set_format(Fexpr::FBOOL, true);
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t = $state->ltemp($this->args[0]->compile($state));
        return "!{$t}";
    }
}

class Unary_Fexpr extends Fexpr {
    function __construct($op, Fexpr $e) {
        assert($op === "+" || $op === "-");
        parent::__construct($op, [$e]);
        $this->set_format(Fexpr::FNUMERIC, true);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t = $state->ltemp($this->args[0]->compile($state));
        return "{$this->op}{$t}";
    }
}

class Additive_Fexpr extends Fexpr {
    function __construct($op, $e1, $e2) {
        assert($op === "+" || $op === "-");
        parent::__construct($op, [$e1, $e2]);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function inferred_format() {
        $f0 = $this->args[0]->format();
        $f1 = $this->args[1]->format();
        $d0 = $f0 >= self::FDATE && $f0 <= self::FTIMEDELTA;
        $delta0 = $d0 && $f0 >= self::FDATEDELTA;
        $d1 = $f1 >= self::FDATE && $f1 <= self::FTIMEDELTA;
        $delta1 = $d1 && $f1 >= self::FDATEDELTA;
        if ((!$d0 && !$d1)
            || (!$d0 && $f0)
            || (!$d1 && $f1)) {
            return $this->args;
        } else if ($this->op === "-" && $d0 && $d1 && !$delta0 && !$delta1) {
            $fx = Fexpr::FDATEDELTA;
        } else if ($d0 && (!$d1 || $delta1)) {
            $fx = $delta0 ? Fexpr::FDATEDELTA : Fexpr::FDATE;
        } else if ($d1 && (!$d0 || $delta0)) {
            $fx = $delta1 ? Fexpr::FDATEDELTA : Fexpr::FDATE;
        } else {
            return $this->args;
        }
        if ($f0 === Fexpr::FTIME || $f0 === Fexpr::FTIMEDELTA
            || $f1 === Fexpr::FTIME || $f1 === Fexpr::FTIMEDELTA) {
            $fx = $fx === Fexpr::FDATEDELTA ? Fexpr::FTIMEDELTA : Fexpr::FTIME;
        }
        $this->set_format($fx);
        return null;
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return $this->check_null_args("{$t1} {$this->op} {$t2}", $t1, $t2);
    }
}

class Multiplicative_Fexpr extends Fexpr {
    function __construct($op, $e1, $e2) {
        assert($op === "*" || $op === "/" || $op === "%");
        parent::__construct($op, [$e1, $e2]);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function inferred_format() {
        return $this->args;
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        if ($this->op === "*") {
            return $this->check_null_args("{$t1} * {$t2}", $t1, $t2);
        } else if ($this->op === "/") {
            return "({$t1} !== null && {$t2} ? {$t1} / {$t2} : null)";
        }
        return "({$t1} !== null && {$t2} ? (is_int({$t1}) && is_int({$t2}) ? {$t1} % {$t2} : fmod({$t1}, {$t2})) : null)";
    }
}

class Shift_Fexpr extends Fexpr {
    function __construct($op, $e1, $e2) {
        assert($op === "<<" || $op === ">>");
        parent::__construct($op, [$e1, $e2]);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp("Bitwise_Fexpr::int_operand(" . $this->args[0]->compile($state) . ")");
        $t2 = $state->ltemp("Bitwise_Fexpr::int_operand(" . $this->args[1]->compile($state) . ")");
        return "({$t1} !== null && {$t2} !== null && {$t2} >= 0 ? {$t1} {$this->op} {$t2} : null)";
    }
}

class Bitwise_Fexpr extends Fexpr {
    function __construct($op, $e1, $e2) {
        assert($op === "&" || $op === "|" || $op === "^");
        parent::__construct($op, [$e1, $e2]);
    }
    /** @param mixed $x
     * @return ?int */
    static function int_operand($x) {
        if (is_int($x)) {
            return $x;
        } else if (is_float($x) && $x >= PHP_INT_MIN && $x < PHP_INT_MAX) {
            // (float) PHP_INT_MAX rounds up to 2**63, so `<` is exact
            return (int) $x;
        }
        return null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp("Bitwise_Fexpr::int_operand(" . $this->args[0]->compile($state) . ")");
        $t2 = $state->ltemp("Bitwise_Fexpr::int_operand(" . $this->args[1]->compile($state) . ")");
        return "({$t1} !== null && {$t2} !== null ? {$t1} {$this->op} {$t2} : null)";
    }
}

class Pow_Fexpr extends Fexpr {
    function __construct(FormulaCall $ff) {
        parent::__construct("**", $ff->args);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return "({$t1} !== null && {$t2} !== null && ({$t1} || {$t2} >= 0) ? pow({$t1}, {$t2}) : null)";
    }
}

class In_Fexpr extends Fexpr {
    private $values;
    function __construct(Fexpr $e, array $values) {
        parent::__construct("in", [$e]);
        $this->values = $values;
        $this->set_format(Fexpr::FBOOL);
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t = $state->ltemp($this->args[0]->compile($state));
        return "(array_search({$t}, [" . join(", ", $this->values) . "]) !== false)";
    }
}

class LeastGreatest_Fexpr extends Fexpr {
    function __construct(FormulaCall $ff) {
        if ($ff->name === "min") {
            $op = "least";
        } else if ($ff->name === "max") {
            $op = "greatest";
        } else {
            $op = $ff->name;
        }
        parent::__construct($op, $ff->args);
    }
    function typecheck(FormulaTypechecker $ftch) {
        $this->typecheck_resolve_neighbors($ftch);
        return $this->typecheck_arguments($ftch, true);
    }
    function inferred_format() {
        return $this->args;
    }
    function compile(FormulaCompiler $state) {
        if (count($this->args) === 0) {
            return "null";
        }
        $t = $state->ltemp($this->args[0]->compile($state), true);
        $cmp = $this->compiled_relation($this->op === "greatest" ? ">" : "<");
        for ($i = 1; $i < count($this->args); ++$i) {
            $t2 = $state->ltemp($this->args[$i]->compile($state));
            $state->lstmt[] = "if ({$t} !== null && ({$t2} === null || {$t2} {$cmp} {$t})) { {$t} = {$t2}; }";
        }
        return $t;
    }
}

class Coalesce_Fexpr extends Fexpr {
    function __construct(FormulaCall $ff) {
        parent::__construct("coalesce", $ff->args);
    }
    function typecheck(FormulaTypechecker $ftch) {
        $this->typecheck_resolve_neighbors($ftch);
        return $this->typecheck_arguments($ftch);
    }
    function inferred_format() {
        return $this->args;
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        if (count($this->args) === 0) {
            return "null";
        }
        $t = $state->ltemp($this->args[0]->compile($state), true);
        for ($i = 1; $i < count($this->args); ++$i) {
            $state->lstmt[] = "{$t} = {$t} ?? (" . $this->args[$i]->compile($state) . ");";
        }
        return $t;
    }
}

class Math_Fexpr extends Fexpr {
    function __construct($ff) {
        parent::__construct($ff);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        if (count($this->args) === 2) {
            $t2 = $state->ltemp($this->args[1]->compile($state));
        } else {
            $t2 = null;
        }
        if ($this->op === "log" && $t2 !== null) {
            return "({$t1} !== null && {$t2} > 0 ? log({$t1}, {$t2}) : null)";
        } else if ($this->op === "log10") {
            return $this->check_null_args("log10({$t1})", $t1);
        } else if ($this->op === "log2" || $this->op === "lg") {
            return $this->check_null_args("log({$t1}, 2.0)", $t1);
        } else if ($this->op === "log" || $this->op === "ln") {
            return $this->check_null_args("log({$t1})", $t1);
        }
        return $this->check_null_args("{$this->op}({$t1})", $t1);
    }
}

class IsNull_Fexpr extends Fexpr {
    function __construct($ff) {
        parent::__construct($ff);
        $this->set_format(self::FBOOL, true);
    }
    function null_controllers() {
        return [];
    }
    function compile(FormulaCompiler $state) {
        $t1 = $state->ltemp($this->args[0]->compile($state));
        return "({$t1} !== null)";
    }
}

class Round_Fexpr extends Fexpr {
    function __construct($ff) {
        parent::__construct($ff);
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        $op = $this->op === "trunc" ? "itrunc" : $this->op;
        $t1 = $state->ltemp($this->args[0]->compile($state));
        if (count($this->args) === 1) {
            return "({$t1} !== null && is_finite({$t1}) ? {$op}({$t1}) : null)";
        }
        $t2 = $state->ltemp($this->args[1]->compile($state));
        return "({$t1} !== null && is_finite({$t1}) && {$t2} ? {$op}({$t1} / {$t2}) * {$t2} : null)";
    }
}

abstract class Aggregate_Fexpr extends Fexpr {
    /** @var int */
    public $index_type;
    /** @var bool */
    public $explicit_index;

    function __construct($fn, array $values, ?int $index_type) {
        parent::__construct($fn, $values);
        $this->index_type = $index_type ?? 0;
        $this->explicit_index = $this->index_type !== 0;
    }
    static function parse_modifier(FormulaCall $ff, $arg) {
        if (!str_starts_with($arg, ".")) {
            return false;
        }
        if (($ff->index_type ?? 0) !== 0) {
            $ff->parser->lerror($ff->pos2 - strlen($arg), $ff->pos2, "<0>Collection already specified");
            return true;
        }
        if ($arg === ".pc") {
            if (!$ff->user->can_view_pc()) {
                $ff->parser->lerror($ff->pos2 - strlen($arg), $ff->pos2, "<0>You can’t view the PC");
                return true;
            }
            $it = Fexpr::IDX_PC;
        } else if ($arg === ".re" || $arg === ".rev" || $arg === ".review") {
            $it = Fexpr::IDX_REVIEW;
        } else if ($arg === ".cre" || $arg === ".creview") {
            $it = Fexpr::IDX_CREVIEW;
        } else if ($arg === ".anyre" || $arg === ".anyreview") {
            $it = Fexpr::IDX_ANYREVIEW;
        } else if ($arg === ".pref") {
            if (!$ff->user->isPC) {
                $ff->parser->lerror($ff->pos2 - strlen($arg), $ff->pos2, "<0>You can’t view PC preferences");
                return true;
            }
            $it = Fexpr::IDX_PREF;
        } else {
            $ff->parser->lerror($ff->pos2 - strlen($arg), $ff->pos2, "<0>Collection ‘{$arg}’ not found");
            return true;
        }
        $ff->index_type = $it;
        return true;
    }
    protected function typecheck_aggregate(FormulaTypechecker $ftch, $math = false) {
        if (count($ftch->nest) > 1) {
            $ftch->fexpr_lerror($this, "<0>Formula too complex: aggregates nest too deeply");
            return false;
        }
        $ftch->nest[] = $this;
        $nest_cost = $ftch->eval_cost;
        $ftch->eval_cost = 1;
        $ok = $this->typecheck_arguments($ftch, $math)
            && $this->typecheck_index($ftch);
        $ftch->eval_cost *= $this->loop_cost_estimate($ftch->formula->conf);
        $ftch->eval_cost += $nest_cost;
        array_pop($ftch->nest);
        return $ok;
    }
    function typecheck_index(FormulaTypechecker $ftch) {
        $lt = parent::inferred_index();
        if ($lt === Fexpr::IDX_PREF
            && $this->index_type === Fexpr::IDX_PC) {
            foreach ($this->body_null_controllers() as $nc) {
                if ($nc instanceof Pref_Fexpr) {
                    $this->index_type = Fexpr::IDX_PREF;
                    break;
                }
            }
        }
        if ($this->index_type !== 0) {
            return true;
        }
        if ($lt === 0 || ($lt & ($lt - 1)) === 0) {
            $this->index_type = $lt;
            return true;
        } else if (($lt & Fexpr::IDXM_REVIEW) === $lt) {
            $this->index_type = Fexpr::IDX_REVIEW;
            return true;
        } else if (($lt & Fexpr::IDXM_PCLIKE) === $lt) {
            $this->index_type = Fexpr::IDX_PC;
            return true;
        }
        $want = [];
        foreach ([Fexpr::IDX_PC => "pc", Fexpr::IDXM_REVIEW => "re", Fexpr::IDX_PREF => "pref"] as $bit => $name) {
            if ($lt & $bit)
                $want[] = "‘{$this->op}.{$name}’";
        }
        if (empty($want)) {
            $want[] = "a collection like ‘{$this->op}.re’";
        }
        $ftch->fexpr_lerror($this, "<0>Ambiguous aggregation, specify " . commajoin($want, "or"));
        return false;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch);
    }
    function inferred_index() {
        return 0;
    }
    /** @return int|float */
    function loop_cost_estimate(Conf $conf) {
        if (($this->index_type & Fexpr::IDXM_PCLIKE) !== 0) {
            return max(count($conf->pc_members()), 1);
        } else if (($this->index_type & Fexpr::IDXM_REVIEW) !== 0) {
            return 12;
        }
        return 1;
    }
    function body_null_controllers() {
        return $this->argument_null_controllers();
    }
    function null_controllers() {
        return [$this];
    }
}

class My_Fexpr extends Aggregate_Fexpr {
    function __construct(Fexpr $e) {
        parent::__construct("my", [$e], Fexpr::IDX_MY);
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new My_Fexpr($ff->args[0]) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_arguments($ftch);
    }
    function inferred_format() {
        return $this->args;
    }
    function compile(FormulaCompiler $state) {
        return $state->_compile_my($this->args[0]);
    }
}

class All_Fexpr extends Aggregate_Fexpr {
    function __construct($fn, Fexpr $e, ?int $index_type) {
        parent::__construct($fn, [$e], $index_type);
        $this->set_format(Fexpr::FBOOL);
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new All_Fexpr($ff->name, $ff->args[0], $ff->index_type) : null;
    }
    function body_null_controllers() {
        // `all` has no body null controllers because it promotes `null` bodies
        // to `false`.
        return $this->op === "all" ? [] : parent::body_null_controllers();
    }
    function compile(FormulaCompiler $state) {
        $x = $this->op === "all" ? "(~r~ !== null ? ~l~ && ~r~ : ~l~ ?? false)" : "(~l~ !== null || ~r~ !== null ? ~l~ || ~r~ : null)";
        return self::cast_bool($state->_compile_loop("null", $x, $this));
    }
}

class Some_Fexpr extends Aggregate_Fexpr {
    function __construct(Fexpr $e, ?int $index_type = null) {
        parent::__construct("some", [$e], $index_type);
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new Some_Fexpr($ff->args[0], $ff->index_type) : null;
    }
    function inferred_format() {
        return $this->args;
    }
    function compile(FormulaCompiler $state) {
        return $state->_compile_loop("null", "~r~ = ~l~;
if (~r~ !== null && ~r~ !== false) {
  break;
}", $this);
    }
}

class Variance_Fexpr extends Aggregate_Fexpr {
    function __construct($fn, Fexpr $e, ?int $index_type) {
        parent::__construct($fn, [$e], $index_type);
    }
    static function parse_modifier(FormulaCall $ff, $arg) {
        if (!$ff->modifier
            && strpos($ff->text, "_") === false
            && in_array($arg, [".p", ".pop", ".s", ".samp"], true)) {
            $ff->modifier = true;
            $ff->name = (str_starts_with($ff->name, "var") ? "variance" : "stddev")
                . ($arg === ".p" || $arg === ".pop" ? "_pop" : "_samp");
            return true;
        } else {
            return parent::parse_modifier($ff, $arg);
        }
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new Variance_Fexpr($ff->name, $ff->args[0], $ff->index_type) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch, true);
    }
    function compile(FormulaCompiler $state) {
        // Welford's method: [mean, sum of squared deviations, count]
        $t = $state->_compile_loop("[0.0, 0.0, 0]", "if (~l~ !== null) {
  ~r~[2] += 1;
  ~r~[1] += (~l~ - ~r~[0]) * (~l~ - ~r~[0]) * (~r~[2] - 1) / ~r~[2];
  ~r~[0] += (~l~ - ~r~[0]) / ~r~[2];
}", $this);
        if ($this->op === "variance_samp") {
            return "({$t}[2] > 1 ? {$t}[1] / ({$t}[2] - 1) : ({$t}[2] ? 0.0 : null))";
        } else if ($this->op === "variance_pop") {
            return "({$t}[2] ? {$t}[1] / {$t}[2] : null)";
        } else if ($this->op === "stddev_samp") {
            return "({$t}[2] > 1 ? sqrt({$t}[1] / ({$t}[2] - 1)) : ({$t}[2] ? 0.0 : null))";
        }
        assert($this->op === "stddev_pop");
        return "({$t}[2] ? sqrt({$t}[1] / {$t}[2]) : null)";
    }
}

class Quantile_Fexpr extends Aggregate_Fexpr {
    /** @var ?float */
    private $quantile;
    /** @var bool */
    private $is_percent;
    /** @var int */
    private $varg = 0;
    function __construct($fn, ?float $quantile, array $values, ?int $index_type) {
        parent::__construct($fn, $values, $index_type);
        $this->quantile = $quantile;
        $this->is_percent = $fn === "percentile";
    }
    static function make(FormulaCall $ff) {
        $quantile = null;
        if ($ff->name === "median") {
            $quantile = 0.5;
        } else if (isset($ff->kwdef->match_data)) {
            $quantile = floatval(substr($ff->name, 1)) / 100;
        }
        return $ff->check_nargs($quantile !== null ? 1 : 2)
            ? new Quantile_Fexpr($ff->name, $quantile, $ff->args, $ff->index_type)
            : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        if ($this->quantile === null
            && $this->args[0]->inferred_index() === 0
            && $this->args[1]->inferred_index() !== 0) {
            $this->varg = 1;
        }
        return $this->typecheck_aggregate($ftch, true);
    }
    function inferred_format() {
        return [$this->args[$this->varg]];
    }
    function body_null_controllers() {
        return $this->args[$this->varg]->null_controllers();
    }
    static function quantile($a, $p) {
        // The “R-7” quantile implementation
        if (count($a) === 0 || $p < 0 || $p > 1) {
            return null;
        }
        sort($a, SORT_NUMERIC);
        $ix = (count($a) - 1) * $p + 1;
        $i = (int) $ix;
        $v = $a[$i - 1];
        if (($e = $ix - $i) && $a[$i] !== $v) {
            $v += $e * ($a[$i] - $v);
        }
        return $v;
    }
    function compile(FormulaCompiler $state) {
        if ($this->quantile !== null) {
            $q = "{$this->quantile}";
        } else {
            $q = $state->ltemp($this->args[1 - $this->varg]->compile($state));
            if ($this->is_percent) {
                $q = "({$q} / 100)";
            }
            if ($this->compiled_relation("<") === ">") {
                $q = "1 - {$q}";
            }
        }
        $carg = $this->varg ? "~l1~" : "~l~";
        $t = $state->_compile_loop("[]", "if ({$carg} !== null)\n  array_push(~r~, +{$carg});", $this);
        return "Quantile_Fexpr::quantile({$t}, {$q})";
    }
}

class Extremum_Fexpr extends Aggregate_Fexpr {
    function __construct($fn, Fexpr $e, ?int $index_type) {
        parent::__construct($fn, [$e], $index_type);
    }
    static function make(FormulaCall $ff) {
        if (count($ff->args) > 1 && !$ff->modifier) {
            return new LeastGreatest_Fexpr($ff);
        }
        return $ff->check_nargs(1) ? new Extremum_Fexpr($ff->name, $ff->args[0], $ff->index_type) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch, true);
    }
    function inferred_format() {
        return $this->args;
    }
    function compile(FormulaCompiler $state) {
        $cmp = $this->compiled_relation($this->op === "min" ? "<" : ">");
        $cmpx = $this->args[0]->nonnull_format() ? "~l~ {$cmp} ~r~" : "(~l~ !== null && ~l~ {$cmp} ~r~)";
        return $state->_compile_loop("null", "(~r~ === null || {$cmpx} ? ~l~ : ~r~)", $this);
    }
}

class Count_Fexpr extends Aggregate_Fexpr {
    function __construct(Fexpr $e, ?int $index_type = null) {
        parent::__construct("count", [$e], $index_type);
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new Count_Fexpr($ff->args[0], $ff->index_type) : null;
    }
    /** @return true
     * @suppress PhanUndeclaredMethod */
    static function check_private_tag_index(Aggregate_Fexpr $fexpr) {
        if ($fexpr->index_type === self::IDX_PC
            && $fexpr->args[0] instanceof Tag_Fexpr
            && str_starts_with($fexpr->args[0]->tag(), "_~")) {
            $fexpr->index_type = self::IDX_PC_SET_PRIVATE_TAG;
        }
        return true;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch)
            && self::check_private_tag_index($this);
    }
    function compile(FormulaCompiler $state) {
        return $state->_compile_loop("0", "(~l~ !== null && ~l~ !== false ? ~r~ + 1 : ~r~)", $this);
    }
}

class Sum_Fexpr extends Aggregate_Fexpr {
    function __construct(Fexpr $e, ?int $index_type = null) {
        parent::__construct("sum", [$e], $index_type);
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new Sum_Fexpr($ff->args[0], $ff->index_type) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch, true)
            && Count_Fexpr::check_private_tag_index($this);
    }
    function compile(FormulaCompiler $state) {
        if ($this->args[0]->nonnull_format()) {
            return $state->_compile_loop("null", "(~r~ !== null ? ~r~ + ~l~ : +~l~)", $this);
        }
        return $state->_compile_loop("null", "(~l~ !== null ? (~r~ !== null ? ~r~ + ~l~ : +~l~) : ~r~)", $this);
    }
}

class ArgExtremum_Fexpr extends Aggregate_Fexpr {
    function __construct($fn, array $values, ?int $index_type) {
        if (str_starts_with($fn, "at")) { // atminof, atmaxof
            parent::__construct("arg" . substr($fn, 2, 3), [$values[1], $values[0]], $index_type);
        } else {
            parent::__construct($fn, $values, $index_type);
        }
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(2) ? new ArgExtremum_Fexpr($ff->name, $ff->args, $ff->index_type) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch)
            && $this->args[1]->typecheck_math_format($ftch);
    }
    function inferred_format() {
        return [$this->args[0]];
    }
    function body_null_controllers() {
        return $this->args[1]->null_controllers();
    }
    function compile(FormulaCompiler $state) {
        $cmp = $this->args[1]->compiled_relation($this->op === "argmin" ? "<" : ">");
        $t = $state->_compile_loop("[null, [null]]",
"if (~l1~ !== null && (~r~[0] === null || ~l1~ {$cmp} ~r~[0])) {
  ~r~[0] = ~l1~;
  ~r~[1] = [~l~];
} else if (~l1~ !== null && ~l1~ == ~r~[0]) {
  ~r~[1][] = ~l~;
}", $this);
        return "({$t}[1][count({$t}[1]) > 1 ? mt_rand(0, count({$t}[1]) - 1) : 0])";
    }
}

class Mean_Fexpr extends Aggregate_Fexpr {
    function __construct(Fexpr $e, ?int $index_type = null) {
        parent::__construct("avg", [$e], $index_type);
    }
    static function make(FormulaCall $ff) {
        return $ff->check_nargs(1) ? new Mean_Fexpr($ff->args[0], $ff->index_type) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch, true);
    }
    function inferred_format() {
        return self::inferred_numeric_format($this->args[0]);
    }
    function compile(FormulaCompiler $state) {
        $t = $state->_compile_loop("[0.0, 0]", "(~l~ !== null ? [~r~[0] + ~l~, ~r~[1] + 1] : ~r~)", $this);
        return "({$t}[1] ? {$t}[0] / {$t}[1] : null)";
    }
}

class Wavg_Fexpr extends Aggregate_Fexpr {
    function __construct(array $values, ?int $index_type = null) {
        parent::__construct("wavg", $values, $index_type);
    }
    static function make(FormulaCall $ff) {
        if (count($ff->args) === 1) {
            return Mean_Fexpr::make($ff);
        }
        return $ff->check_nargs(2) ? new Wavg_Fexpr($ff->args, $ff->index_type) : null;
    }
    function typecheck(FormulaTypechecker $ftch) {
        return $this->typecheck_aggregate($ftch, true);
    }
    function inferred_format() {
        return self::inferred_numeric_format($this->args[0]);
    }
    function compile(FormulaCompiler $state) {
        $t = $state->_compile_loop("[0, 0]", "(~l~ !== null && ~l1~ !== null ? [~r~[0] + ~l~ * ~l1~, ~r~[1] + ~l1~] : ~r~)", $this);
        return "({$t}[1] ? {$t}[0] / {$t}[1] : null)";
    }
}

class Pid_Fexpr extends Fexpr {
    /** @var Conf */
    private $conf;
    function __construct(FormulaCall $ff) {
        parent::__construct("pid");
        $this->set_format(Fexpr::FPID);
        $this->conf = $ff->conf;
    }
    function compile(FormulaCompiler $state) {
        return $state->_prow() . '->paperId';
    }
    function about() {
        return SearchTerm::ABOUT_SUB;
    }
    function collect_range_anno(&$ranges) {
        $this->record_range_anno($ranges, $this->conf->snouns[2] . " ID");
    }
}

class Score_Fexpr extends Fexpr {
    function __construct(ReviewField $field) {
        parent::__construct("rf");
        $this->set_format(Fexpr::FREVIEWFIELD, $field);
    }
    function about() {
        return SearchTerm::ABOUT_REVIEWS;
    }
    function inferred_index() {
        return self::IDX_REVIEW;
    }
    /** @return ReviewField */
    final function rf() {
        return $this->format_detail();
    }
    function compile(FormulaCompiler $state) {
        $field = $this->rf();
        if ($field->view_score <= $state->user->permissive_view_score_bound()) {
            return "null";
        }
        $state->ensure_scores($field);
        $rrow = $state->current_rrow();
        $rrow_vsb = $state->current_rrow_view_score_bound(true);
        if ($field->always_exists()) {
            $fval = "{$rrow}->fields[{$field->order}]";
        } else {
            $fval = "{$rrow}->fidval(" . json_encode($field->short_id) . ")";
        }
        if ($field instanceof Checkbox_ReviewField) {
            $fval = "nbool({$fval})";
        }
        return "({$field->view_score} > {$rrow_vsb} ? {$fval} : null)";
    }
    #[\ReturnTypeWillChange]
    function jsonSerialize() {
        return ["op" => "rf", "field" => $this->rf()->search_keyword()];
    }
    function collect_range_anno(&$ranges) {
        $this->record_range_anno($ranges, $this->rf()->name);
    }
}

class Let_Fexpr extends Fexpr {
    /** @var VarDef_Fexpr */
    private $vardef;
    function __construct(VarDef_Fexpr $vardef, Fexpr $val, Fexpr $body) {
        parent::__construct("let", [$val, $body]);
        $this->vardef = $vardef;
    }
    function typecheck(FormulaTypechecker $ftch) {
        $val = $this->args[0];
        $body = $this->args[1];
        if (($ok0 = $val->typecheck($ftch))) {
            $this->vardef->set_format($val->format(), $val->format_detail());
            $this->vardef->_index_type = $val->inferred_index();
        } else {
            $this->vardef->set_format(Fexpr::FERROR);
            $this->vardef->_index_type = 0;
        }
        $ok1 = $body->typecheck($ftch);
        if ($ok0 && $ok1) {
            $this->set_format($body->format(), $body->format_detail());
        } else {
            $this->set_format(Fexpr::FERROR);
        }
        $ftch->eval_cost += 1;
        return $ok0 && $ok1;
    }
    function null_controllers() {
        return $this->args[1]->null_controllers();
    }
    function compile(FormulaCompiler $state) {
        $this->vardef->ltemp = $state->ltemp($this->args[0]->compile($state), true);
        return $this->args[1]->compile($state);
    }
    function jsonSerialize() {
        return ["op" => "let", "name" => $this->vardef->name(),
                "value" => $this->args[0], "body" => $this->args[1]];
    }
}

class VarDef_Fexpr extends Fexpr {
    /** @var string */
    private $name;
    /** @var string */
    public $ltemp;
    /** @var ?int */
    public $_index_type;
    /** @var int */
    public $_info_index = -1;

    const INFO_INDEX_UNKNOWN = -1;
    const INFO_INDEX_CONSTANT = -2;

    /** @param string $name
     * @param ?int $index_type */
    function __construct($name, $index_type) {
        parent::__construct("vardef");
        $this->name = $name;
        $this->_index_type = $index_type;
    }
    /** @return string */
    function name() {
        return $this->name;
    }
    /** @return int */
    function inferred_index() {
        assert($this->_index_type !== null);
        return $this->_index_type;
    }
    function compile(FormulaCompiler $state) {
        assert(false);
    }
    function jsonSerialize() {
        return ["op" => "vardef", "name" => $this->name];
    }
}

class VarUse_Fexpr extends Fexpr {
    /** @var VarDef_Fexpr */
    private $vardef;
    function __construct(VarDef_Fexpr $vardef) {
        parent::__construct("varuse");
        $this->vardef = $vardef;
    }
    function resolve_neighbor(FormulaTypechecker $ftch, $e) {
        if ($this->vardef->has_format()) {
            return;
        }
        // `$e` is typechecked, and its cost counted, again by its parent
        $cost = $ftch->eval_cost;
        $ok = $e->typecheck($ftch);
        $ftch->eval_cost = $cost;
        if (!$ok) {
            return;
        }
        $name = $this->vardef->name();
        $conf = $ftch->formula->conf;
        $format = $e->format();
        $format_detail = $e->format_detail();
        switch ($format) {
        case Fexpr::FPREFEXPERTISE:
            $f = ReviewField::make_expertise($conf);
            $x = $f->parse($name);
            if (!$x) {
                return;
            }
            $x -= 2;
            break;
        case Fexpr::FREVIEWFIELD:
            $x = $format_detail->parse($name);
            if (!$x) {
                return;
            }
            break;
        case Fexpr::FSUBFIELD:
            $pv = $format_detail->parse_json_user($ftch->formula->placeholder_prow(), $name, $ftch->formula->user);
            if (!$pv || $pv->has_error()) {
                return;
            }
            $x = $pv->value;
            break;
        case Fexpr::FROUND:
            $x = $conf->round_number($name);
            if ($x === null) {
                return;
            }
            break;
        case Fexpr::FREVTYPE:
            $rsm = new ReviewSearchMatcher;
            if (!$rsm->apply_review_type($name)) {
                return;
            }
            $x = $rsm->review_type();
            break;
        default:
            return;
        }
        $this->vardef->set_format($format, $format_detail);
        $this->vardef->ltemp = $x;
        $this->vardef->_info_index = VarDef_Fexpr::INFO_INDEX_CONSTANT;
    }
    function typecheck(FormulaTypechecker $ftch) {
        if (!$this->vardef->has_format()) {
            $ftch->fexpr_lerror($this, "<0>Term ‘" . $this->vardef->name() . "’ not found");
            return false;
        }
        $this->set_format($this->vardef->format(), $this->vardef->format_detail());
        $ftch->eval_cost += 1;
        return true;
    }
    function inferred_index() {
        return $this->vardef->inferred_index();
    }
    function compile(FormulaCompiler $state) {
        return $this->vardef->ltemp;
    }
    function jsonSerialize() {
        return ["op" => "varuse", "name" => $this->vardef->name()];
    }
}

class FormulaCompiler {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var Contact
     * @readonly */
    public $user;
    /** @var Formula
     * @readonly */
    public $formula;
    /** @var Tagger
     * @readonly */
    public $tagger;
    /** @var array<string,true> */
    private $defined = [];
    /** @var list<string> */
    private $g0stmt = [];
    /** @var list<string> */
    public $gstmt = [];
    /** @var list<string> */
    public $lstmt = [];
    /** @var int */
    public $index_type = Fexpr::IDX_NONE;
    /** @var int */
    public $external_index_type;
    /** @var bool */
    public $indexed = false;
    /** @var int */
    private $_lprefix = 0;
    /** @var int */
    private $_maxlprefix = 0;
    /** @var int */
    private $_lflags = 0;
    /** @var int */
    public $indent = 2;
    public $queryOptions = [];
    private $_stack = [];
    /** @var ?FormulaCompiler */
    public $term_compiler;
    /** @var int */
    public $term_index_type = 0;
    /** @var ?list<string> */
    public $term_list;
    /** @var bool */
    public $term_error = false;

    const LFLAG_RROW = 1;
    const LFLAG_RROW_VSB = 2;
    const LFLAG_RROW_VSBS = 4;
    const LFLAG_ANYCID = 8;
    const LFLAG_CID = 16;
    const LFLAG_PREFERENCES = 32;

    function __construct(Formula $formula) {
        $this->conf = $formula->conf;
        $this->user = $formula->user;
        $this->formula = $formula;
        $this->tagger = new Tagger($formula->user);
        $this->external_index_type = $formula->external_index_type();
    }

    /** @return FormulaCompiler */
    static function make_combiner(Formula $formula) {
        $fc = new FormulaCompiler($formula);
        $fc->term_compiler = new FormulaCompiler($formula);
        $fc->term_compiler->term_list = [];
        return $fc;
    }

    /** @param string $gvar
     * @return bool */
    function ensure_gvar($gvar) {
        if ($this->defined[$gvar] ?? false) {
            return false;
        }
        $this->defined[$gvar] = true;
        return true;
    }

    /** @param string $gvar
     * @return bool
     * @deprecated */
    function ensure_defined($gvar) {
        return $this->ensure_gvar($gvar);
    }

    /** @param string $gvar
     * @param string $expr
     * @return string */
    function define_gvar($gvar, $expr) {
        assert(preg_match('/\A\$[a-zA-Z][a-zA-Z0-9]*+(?:_(?!_|\z)|[a-zA-Z0-9]*+)*+\z/', $gvar));
        if (!isset($this->defined[$gvar])) {
            $this->defined[$gvar] = true;
            $this->gstmt[] = "{$gvar} = {$expr};";
        }
        return $gvar;
    }

    /** @param string $lvar_prefix
     * @return array{string,bool} */
    function define_lvar($lvar_prefix, $expr) {
        $lvar = "{$lvar_prefix}__{$this->_lprefix}";
        if ($this->defined[$lvar] ?? false) {
            return $lvar;
        }
        $this->defined[$lvar] = true;
        $this->lstmt[] = "{$lvar} = {$expr};";
        return $lvar;
    }


    /** @return string */
    function g_viewable_pc() {
        if ($this->ensure_gvar('$pc')) {
            $this->gstmt[] = "\$pc = \$formula->conf->viewable_pc_members(\$user);";
        }
        return '$pc';
    }

    /** @return string */
    function g_now() {
        return 'Conf::$now';
    }


    /** @return string */
    function _prow() {
        if ($this->term_compiler) {
            $this->term_error = true;
        }
        return '$prow';
    }

    /** @return string */
    function prow_preferences() {
        if ($this->ensure_gvar('$pref')) {
            $prow = $this->_prow();
            $this->gstmt[] = "\$pref = {$prow}->preferences();";
        }
        return '$pref';
    }

    /** @return string */
    function prow_view_preference_state() {
        if ($this->ensure_gvar('$view_pref_state')) {
            $prow = $this->_prow();
            $this->gstmt[] = "\$view_pref_state = \$user->view_preference_state({$prow});";
        }
        return '$view_pref_state';
    }

    /** @return string */
    function prow_viewable_conflict_types() {
        if ($this->ensure_gvar('$conflict_types')) {
            $this->queryOptions["allConflictType"] = true;
            $prow = $this->_prow();
            $this->gstmt[] = "\$conflict_types = {$prow}->viewable_conflict_types(\$user);";
        }
        return '$conflict_types';
    }

    /** @return string */
    function prow_tags() {
        if ($this->ensure_gvar('$tags')) {
            $this->queryOptions["tags"] = true;
            $this->gstmt[] = "\$tags = " . $this->_prow() . "->searchable_tags(\$user);";
        }
        return '$tags';
    }

    /** @return string */
    function prow_option_value(PaperOption $o) {
        $n = '$ov_' . ($o->id < 0 ? "m" . -$o->id : $o->id);
        if ($this->ensure_gvar($n)) {
            $this->queryOptions["options"] = true;
            $this->gstmt[] = "{$n} = " . $this->_prow() . "->option({$o->id});";
            $this->gstmt[] = "if ({$n} && !\$user->can_view_option(" . $this->_prow() . ", {$n}->option)) {";
            $this->gstmt[] = "  {$n} = null;";
            $this->gstmt[] = "}";
        }
        return $n;
    }

    /** @return string */
    function prow_primary_document() {
        if ($this->ensure_gvar('$primary_document')) {
            $this->queryOptions["primaryDocument"] = true;
            $prow = $this->_prow();
            $this->gstmt[] = "\$primary_document = {$prow}->viewable_primary_document(\$user);";
        }
        return '$primary_document';
    }

    /** @return string */
    function prow_decision() {
        if ($this->ensure_gvar('$decision')) {
            $prow = $this->_prow();
            $this->gstmt[] = "\$decision = \$user->can_view_decision({$prow}) ? {$prow}->outcome : 0;";
            if ($this->formula->use_viewer_permissions()) {
                $this->gstmt[] = "if (\$decision !== 0 && !\$user->conf->is_updating_automatic_tags()) {";
                $this->gstmt[] = "  \$conf_viewer = \$user->conf->viewer() ?? \$user;";
                $this->gstmt[] = "  if (\$conf_viewer !== \$user && !\$conf_viewer->can_view_decision({$prow})) {";
                $this->gstmt[] = "    \$decision = 0;";
                $this->gstmt[] = "  }";
                $this->gstmt[] = "}";
            }
        }
        return '$decision';
    }


    /** @return string */
    function current_uid() {
        if ($this->term_compiler) {
            $this->term_error = true;
        }
        $this->indexed = true;
        $it = $this->index_type ? : $this->external_index_type;
        if ($it === Fexpr::IDX_MY) {
            return "{$this->user->contactId}";
        }
        $u = "\$u{$this->_lprefix}";
        $vu = "\$vu{$this->_lprefix}";
        if ($it === Fexpr::IDX_PREF) {
            if ($this->ensure_gvar($vu)) {
                $vps = $this->prow_view_preference_state();
                $this->lstmt[] = "{$vu} = ({$vps} >= ({$u} === {$this->user->contactId} ? "
                    . Contact::VIEWPREF_OWN . " : " . Contact::VIEWPREF_ALL
                    . ")) ? {$u} : null;";
            }
            return $vu;
        } else if (($it & Fexpr::IDXM_REVIEW) !== 0) {
            if ($this->ensure_gvar($vu)) {
                $prow = $this->_prow();
                $rrow = $this->current_rrow();
                $this->lstmt[] = "{$vu} = {$rrow} && \$user->can_view_review_identity({$prow}, {$rrow}) ? {$rrow}->contactId : null;";
            }
            return $vu;
        }
        return $u;
    }

    /** @return string */
    function current_rrow() {
        if ($this->term_compiler) {
            $this->term_error = true;
        }
        $this->indexed = true;
        $this->queryOptions["reviewSignatures"] = true;
        $it = $this->index_type ? : $this->external_index_type;
        if ($it === Fexpr::IDX_MY) {
            return $this->define_gvar('$myrrow', $this->_prow() . "->viewable_review_by_user({$this->user->contactId}, \$user)");
        } else if (($it & Fexpr::IDXM_REVIEW) !== 0) {
            return "\$v{$this->_lprefix}";
        }
        $vr = "\$vr{$this->_lprefix}";
        if ($this->ensure_gvar($vr)) {
            $prow = $this->_prow();
            $uid = $this->current_uid();
            $this->lstmt[] = "{$vr} = {$uid} ? {$prow}->viewable_review_by_user({$uid}, \$user) : null;";
        }
        return $vr;
    }

    /** @return string */
    function current_rrow_meta_viewable() {
        $rrow = $this->current_rrow();
        $mv = "{$rrow}_meta_viewable";
        if ($this->ensure_gvar($mv)) {
            $expr = "{$rrow} && \$user->can_view_review_meta(\$prow, {$rrow})";
            $it = $this->index_type ? : $this->external_index_type;
            if ($it === Fexpr::IDX_NONE || $it === Fexpr::IDX_MY) {
                $this->gstmt[] = "{$mv} = {$expr};";
            } else {
                $this->lstmt[] = "{$mv} = {$expr};";
            }
        }
        return $mv;
    }

    /** @param bool $submitted
     * @return string */
    function current_rrow_view_score_bound($submitted) {
        $it = $this->index_type ? : $this->external_index_type;
        $rrow = $this->current_rrow();
        $sfx = $clause = "";
        if (($submitted || $it === Fexpr::IDX_CREVIEW)
            && $it !== Fexpr::IDX_ANYREVIEW) {
            $sfx = "s";
            $clause = $submitted ? " && {$rrow}->reviewSubmitted" : "";
        }
        $var = "{$rrow}_vsb{$sfx}";
        if ($this->ensure_gvar($var)) {
            $prow = $this->_prow();
            $this->lstmt[] = "{$var} = {$rrow}{$clause} ? \$user->view_score_bound({$prow}, {$rrow}) : " . VIEWSCORE_EMPTYBOUND . ";";
        }
        return $var;
    }

    /** @return string */
    function current_preference() {
        if ($this->term_compiler) {
            $this->term_error = true;
        }
        $it = $this->index_type ? : $this->external_index_type;
        $this->indexed = true;
        $this->queryOptions["allReviewerPreference"] = true;
        if ($it === Fexpr::IDX_MY) {
            $prow = $this->_prow();
            return $this->define_gvar('$mypref', "{$prow}->preference(\$user)");
        } else if ($it === Fexpr::IDX_PREF) {
            return "\$v{$this->_lprefix}";
        }
        $var = "\$pref{$this->_lprefix}";
        if ($this->ensure_gvar($var)) {
            $u = $this->current_uid();
            $prefs = $this->prow_preferences();
            $vps = $this->prow_view_preference_state();
            $this->lstmt[] = "{$var} = ({$vps} >= ({$u} === {$this->user->contactId} ? "
                . Contact::VIEWPREF_OWN . " : " . Contact::VIEWPREF_ALL
                . ")) ? {$prefs}[{$u}] ?? null : null;";
        }
        return $var;
    }


    /** @param ReviewField $f */
    function ensure_scores($f) {
        if (!in_array($f, $this->queryOptions["scores"] ?? [], true)) {
            $this->queryOptions["scores"][] = $f;
        }
        if ($this->ensure_gvar('$ensure_score_' . $f->short_id)) {
            $this->g0stmt[] = "\$prow->ensure_review_field_order({$f->order});";
        }
    }

    function ensure_review_word_counts() {
        $this->queryOptions["reviewWordCounts"] = true;
        if ($this->ensure_gvar('$ensure_reviewWordCounts')) {
            $this->g0stmt[] = "\$prow->ensure_review_word_counts();";
        }
    }

    function ensure_initial_index() {
        if ($this->ensure_gvar('$u0')) {
            if ($this->external_index_type === Fexpr::IDX_PREF) {
                $this->g0stmt[] = "[\$u0, \$v0] = \$index;";
            } else if ($this->external_index_type !== 0) {
                $this->g0stmt[] = "\$u0 = \$index->contactId;";
                $this->g0stmt[] = "\$v0 = \$index;";
            }
        }
    }


    /** @return int */
    private function _push() {
        $this->_stack[] = [$this->_lprefix, $this->lstmt, $this->index_type, $this->indexed, $this->_lflags];
        $this->_lprefix = ++$this->_maxlprefix;
        $this->lstmt = [];
        $this->index_type = Fexpr::IDX_NONE;
        $this->indexed = false;
        $this->_lflags = 0;
        $this->indent += 2;
        return $this->_lprefix;
    }

    private function _pop() {
        [$this->_lprefix, $this->lstmt, $this->index_type, $this->indexed, $this->_lflags] = array_pop($this->_stack);
        $this->indent -= 2;
    }

    /** @param string $expr
     * @param bool $always_var
     * @return string */
    function ltemp($expr = "null", $always_var = false) {
        if (!$always_var && preg_match('/\A(?:[\d.]++|\$\w++|null)\z/', $expr)) {
            return $expr;
        }
        $tname = "\$t__{$this->_lprefix}__" . count($this->lstmt);
        $this->lstmt[] = "{$tname} = {$expr};";
        return $tname;
    }

    /** @param bool $isblock
     * @return string */
    private function _join_lstmt($isblock) {
        $indent = "\n" . str_repeat(" ", $this->indent);
        $body = join($indent, $this->lstmt);
        if ($isblock) {
            return "{{$indent}{$body}" . substr($indent, 0, -2) . "}";
        }
        return $body;
    }

    /** @param int $index_type
     * @return string */
    function index_range($index_type) {
        if ($index_type === Fexpr::IDX_PC_SET_PRIVATE_TAG) {
            if ($this->ensure_gvar('$tag_pc')) {
                $this->gstmt[] = "\$tag_pc = [];";
                if ($this->user->can_view_pc()) {
                    $tags = $this->prow_tags();
                    $pc = $this->g_viewable_pc();
                    $this->gstmt[] = "if ({$tags} !== \"\") {";
                    $this->gstmt[] = "  preg_match_all(\"/ \d+/\", {$tags}, \$m);";
                    $this->gstmt[] = "  foreach (\$m[0] as \$c) {";
                    $this->gstmt[] = "    if ((\$p = {$pc}[(int) \$c] ?? null))";
                    $this->gstmt[] = "      \$tag_pc[\$p->contactId] = \$p;";
                    $this->gstmt[] = "  }";
                    $this->gstmt[] = "}";
                }
            }
            return '$tag_pc';
        } else if ($index_type === Fexpr::IDX_CREVIEW) {
            if ($this->ensure_gvar('$cvreviews')) {
                $vreviews = $this->index_range(Fexpr::IDX_REVIEW);
                $this->gstmt[] = '$cvreviews = [];';
                $this->gstmt[] = "foreach ({$vreviews} as \$r) {";
                $this->gstmt[] = "  if (!\$r->reviewSubmitted) continue;";
                $this->gstmt[] = "  \$cvreviews[] = \$r;";
                $this->gstmt[] = "}";
            }
            return '$cvreviews';
        } else if (($index_type & Fexpr::IDXM_REVIEW) === $index_type) {
            if ($this->ensure_gvar('$vreviews')) {
                $this->queryOptions["reviewSignatures"] = true;
                $this->gstmt[] = "\$vreviews = " . $this->_prow() . "->viewable_reviews_as_display(\$user);";
            }
            return '$vreviews';
        } else if ($index_type === Fexpr::IDX_PC) {
            return $this->g_viewable_pc();
        } else if ($index_type === Fexpr::IDX_PREF) {
            if ($this->ensure_gvar('$vpref')) {
                $prow = $this->_prow();
                $prefs = $this->prow_preferences();
                $vps = $this->prow_view_preference_state();
                $this->gstmt[] = "if ({$vps} >= " . Contact::VIEWPREF_ALL . ") {";
                $this->gstmt[] = "  \$vpref = {$prefs};";
                $this->gstmt[] = "} else if ({$vps} >= " . Contact::VIEWPREF_AGG . ") {";
                // Aggregate rights cover the preference multiset, not whose
                // preference is whose, so order by value rather than user
                $this->gstmt[] = "  \$vpref = {$prefs};";
                $this->gstmt[] = "  uasort(\$vpref, \"PaperReviewPreference::compare\");";
                $this->gstmt[] = "} else if ({$vps} >= " . Contact::VIEWPREF_OWN . " && isset({$prefs}[{$this->user->contactId}])) {";
                $this->gstmt[] = "  \$vpref = [{$this->user->contactId} => {$prefs}[{$this->user->contactId}]];";
                $this->gstmt[] = "} else {";
                $this->gstmt[] = "  \$vpref = [];";
                $this->gstmt[] = "}";
            }
            return '$vpref';
        }
        assert($index_type === 0 || $index_type === Fexpr::IDX_MY);
        return "[null]";
    }

    /** @param int $index_type
     * @return string */
    function extracted_index_range($index_type) {
        $ir = $this->index_range($index_type);
        if ($index_type === Fexpr::IDX_PREF) {
            return "array_map(null, array_keys({$ir}), array_values({$ir}))";
        }
        return $ir;
    }


    function _compile_loop($initial_value, $combiner, Aggregate_Fexpr $e) {
        $t_result = $this->ltemp($initial_value, true);
        $combiner = str_replace("~r~", $t_result, $combiner);
        $p = $this->_push();
        $this->index_type = $e->index_type;
        if ($this->term_compiler !== null) {
            $this->term_index_type = Formula::combine_index_types(
                $this->user, $this->index_type, $this->term_index_type
            );
        }
        $loopstmt = [];

        preg_match_all('/~l(\d*)~/', $combiner, $m);
        foreach (array_unique($m[1]) as $i) {
            if ($this->term_compiler !== null) {
                $n = count($this->term_compiler->term_list);
                $tx = $this->term_compiler->ltemp($e->args[(int) $i]->compile($this->term_compiler));
                $this->term_compiler->term_list[] = $tx;
                $t = "\$comb{$p}[{$n}]";
            } else {
                $t = $this->ltemp($e->args[(int) $i]->compile($this));
            }
            $combiner = str_replace("~l{$i}~", $t, $combiner);
        }

        if (preg_match('/[;}]\s*\z/', $combiner)) {
            $this->lstmt[] = str_replace("\n", "\n" . str_repeat(" ", $this->indent), $combiner);
        } else {
            $this->lstmt[] = "{$t_result} = {$combiner};";
        }

        if ($this->term_compiler !== null) {
            $loop = "foreach (\$extractor_results as \$comb{$p}) ";
        } else {
            $g = $this->index_range($this->index_type);
            if (($this->index_type & Fexpr::IDXM_REVIEW) !== 0) {
                $loop = "foreach ({$g} as \$v{$p}) ";
            } else {
                $loop = "foreach ({$g} as \$u{$p} => \$v{$p}) ";
            }
        }
        $loopstmt[] = $loop . $this->_join_lstmt(true);

        $this->_pop();
        $this->lstmt = array_merge($this->lstmt, $loopstmt);
        return $t_result;
    }

    /** @return string */
    function _compile_my(Fexpr $e) {
        $this->_push();
        $this->index_type = Fexpr::IDX_MY;
        $t = $this->ltemp($e->compile($this));
        $loop = $this->_join_lstmt(false);
        $this->_pop();
        $this->lstmt[] = $loop;
        return $t;
    }

    /** @return string */
    function statement_text() {
        return join("\n  ", array_merge($this->g0stmt, $this->gstmt, $this->lstmt)) . "\n";
    }
}

final class Formula implements JsonSerializable {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var ?Contact
     * @readonly */
    public $user;
    /** @var string
     * @readonly */
    public $expression;

    /** @var Fexpr */
    private $_fexpr;
    /** @var list<MessageItem> */
    public $lerrors = [];
    /** @var bool */
    private $_indexed = false;
    /** @var int */
    private $_index_type = 0;
    /** @var bool */
    private $_extractor_indexed = false;
    /** @var int */
    private $_extractor_index_type = 0;
    /** @var int */
    private $_external_index_type = 0;
    /** @var array<string,VarDef_Fexpr> */
    private $_params = [];
    /** @var int */
    private $_flags = 0;
    /** @var int */
    private $_format = Fexpr::FUNKNOWN;
    private $_format_detail;
    /** @var ?ValueFormat */
    private $_value_format;

    /** @var ?callable(PaperInfo,?int,Contact,Formula):mixed */
    private $_f_main;
    /** @var ?callable(PaperInfo,?int,Contact,Formula):mixed */
    private $_f_sortable;
    /** @var ?callable(PaperInfo,?int,Contact,Formula):mixed */
    private $_f_json;
    /** @var ?callable(PaperInfo,Contact,Formula):list */
    private $_f_indexer;
    /** @var ?callable(PaperInfo,?int,Contact,Formula):mixed */
    private $_f_extractor;
    /** @var ?callable(list<mixed>):mixed */
    private $_f_combiner;
    /** @var ?bool */
    private $_supports_combiner;

    /** @var ?PaperInfo */
    private $_placeholder_prow;
    /** @var list<mixed> */
    public $info = [];

    const BINARY_OPERATOR_REGEX = '/\G(?:[-\+\/%]|\*\*?|\&\&?|\|\|?|\^\^?|\?\?|==?|!=|<[<=]?|>[>=]?|≤|≥|≠|(?:and|or|xor|in)(?=[\s(]|\z))/';

    /** @var 0|1|2 */
    static public $DEBUG = 0;

    static public $opprec = [
        "**" => 15,
        "u+" => 14, "u-" => 14, "u!" => 14,
        "*" => 13, "/" => 13, "%" => 13,
        "+" => 12, "-" => 12,
        "<<" => 11, ">>" => 11,
        "<" => 10, ">" => 10, "<=" => 10, ">=" => 10, "≤" => 10, "≥" => 10,
        "=" => 9, "==" => 9, "!=" => 9, "≠" => 9,
        "&" => 8,
        "^" => 7,
        "|" => 6,
        ":" => 5,
        "&&" => 4, "and" => 4,
        "^^" => 3, "xor" => 3,
        "||" => 2, "or" => 2,
        "??" => 1,
        "?:" => 0,
        "in" => -1
    ];


    /** @param string $t
     * @return int */
    static function span_maximal_formula($t) {
        return FormulaParser::span_parens_until($t, 0, ",;)]}");
    }


    /** @return FormulaConfig
     * @deprecated */
    static function make_config() {
        return new FormulaConfig;
    }


    const ALLOW_INDEXED = 1;
    const DEFERRED = 2;
    const USE_VIEWER_PERMISSIONS = 4;

    /** @param string $expr
     * @param ?FormulaConfig $config
     * @return Formula
     * @suppress PhanAccessReadOnlyProperty */
    static function make(Contact $user, $expr, $config = null) {
        $f = new Formula;
        $f->conf = $user->conf;
        $f->user = $user;
        if (!is_valid_utf8($expr)) {
            $expr = UnicodeHelper::utf8_replace_invalid($expr);
            is_valid_utf8($expr); // mark valid, so later /u matches skip checks
        }
        $f->expression = $expr;

        $config = $config ?? new FormulaConfig;
        $fp = FormulaParser::make($f, $expr, $config->string_context);
        $f->_flags = $config->flags;
        foreach ($config->params as $name => $finfo) {
            $vare = new VarDef_Fexpr($name, 0);
            if ($finfo !== null) {
                $vare->set_format($finfo[0], $finfo[1]);
            }
            $fp->add_param($vare);
        }

        $f->_fexpr = $fp->parse();
        $f->_params = $fp->params();
        if ($fp->too_complex()) {
            $f->_fexpr = $fp->lerror_too_complex();
        }

        if (($f->_flags & self::DEFERRED) === 0) {
            $f->_flags |= self::DEFERRED;
            $f->finalize();
        }
        return $f;
    }

    /** @param string $expr
     * @return Formula */
    static function make_indexed(Contact $user, $expr) {
        $config = (new FormulaConfig)->set_allow_indexed(true);
        return self::make($user, $expr, $config);
    }


    /** @return bool */
    function use_viewer_permissions() {
        return ($this->_flags & self::USE_VIEWER_PERMISSIONS) !== 0;
    }

    /** @return list<string> */
    function param_names() {
        return array_keys($this->_params);
    }

    /** @param string $name
     * @param int $format
     * @param mixed $format_detail */
    function set_param_format($name, $format, $format_detail = null) {
        if (($vdef = $this->_params[$name] ?? null)
            && !$vdef->has_format()) {
            $vdef->set_format($format, $format_detail);
        }
    }

    /** @return $this */
    function finalize() {
        if (($this->_flags & self::DEFERRED) === 0) {
            return $this;
        }
        $this->_fexpr = $this->_adjust_fexpr($this->_fexpr);
        if (MessageSet::list_status($this->lerrors) >= MessageSet::ERROR) {
            $this->_fexpr->set_format_error();
        }
        $this->_format = $this->_fexpr->format();
        $this->_format_detail = $this->_fexpr->format_detail();
        $this->_flags &= ~self::DEFERRED;
        return $this;
    }


    /* parsing */

    /** Bound on the work a formula does per evaluation: each node costs the
     * product of the sizes of the aggregate loops enclosing it. Sizes are
     * conference-level estimates, never per-paper data. */
    const MAX_EVAL_COST = 100000;

    private function _adjust_fexpr(Fexpr $fe) {
        if ($fe->format() === Fexpr::FERROR) {
            if (empty($this->lerrors)) {
                $this->fexpr_lerror($fe, "<0>Formula parse error");
            }
            return $fe;
        }
        $ftch = new FormulaTypechecker($this);
        if (!$fe->typecheck($ftch)) {
            if (empty($this->lerrors)) {
                $this->fexpr_lerror($fe, "<0>Formula type mismatch");
            }
            return $fe;
        } else if ($ftch->eval_cost > self::MAX_EVAL_COST) {
            $this->fexpr_lerror($fe, "<0>Formula too complex");
            return $fe;
        }
        foreach ($this->_params as $name => $vare) {
            if ($vare->_info_index === VarDef_Fexpr::INFO_INDEX_CONSTANT) {
                unset($this->_params[$name]);
            } else if ($vare->_info_index < 0) {
                $idx = count($this->info);
                $this->info[] = null;
                $vare->_info_index = $idx;
                $vare->ltemp = '$formula->info[' . $idx . ']';
            }
        }
        $inferred_index = $fe->inferred_index();
        if ($inferred_index !== Fexpr::IDX_NONE
            && ($this->_flags & self::ALLOW_INDEXED) === 0) {
            if ($fe->allow_autoaggregate()) {
                $some_fe = new Some_Fexpr($fe, $fe->some_inferred_index());
                $some_fe->apply_strspan($fe->pos1, $fe->pos2, $fe->string_context);
                return $this->_adjust_fexpr($some_fe);
            }
            $this->fexpr_lerror($fe, "<0>Need an aggregate function like ‘sum’ or ‘max’");
            return $fe;
        }
        if (($this->_indexed = $inferred_index !== Fexpr::IDX_NONE)) {
            $this->_index_type = $inferred_index;
        } else if ($fe instanceof Aggregate_Fexpr) {
            $this->_index_type = $fe->index_type;
        }
        return $fe;
    }


    /** @param int $pos1
     * @param int $pos2
     * @param SearchStringContext $context
     * @param string $message
     * @param mixed ...$args */
    function lcerror($pos1, $pos2, $context, $message, ...$args) {
        $this->lcerror_at(null, $pos1, $pos2, $context, $message, ...$args);
    }

    /** @param ?string $field
     * @param int $pos1
     * @param int $pos2
     * @param SearchStringContext $context
     * @param string $message
     * @param mixed ...$args */
    function lcerror_at($field, $pos1, $pos2, $context, $message, ...$args) {
        assert($context);
        // `lerrors` is a bare list, so format now rather than at display
        if (!empty($args)) {
            $message = $this->conf->_($message, ...$args);
        }
        $ml = $context->add_context(MessageItem::error_at($field, $message), $pos1, $pos2);
        array_push($this->lerrors, ...$ml);
    }

    /** @param string $message */
    function fexpr_lerror(Fexpr $expr, $message) {
        $this->lcerror($expr->pos1, $expr->pos2, $expr->string_context, $message);
    }


    /** @return list<FormulaRangeAnno> */
    function expression_annotations() {
        $ranges = [];
        $this->_fexpr->collect_range_anno($ranges);
        usort($ranges, function ($a, $b) {
            return ($a->pos1 <=> $b->pos1) ? : ($b->pos2 <=> $a->pos2);
        });
        return $ranges;
    }

    /** @return string */
    function annotated_expression_h() {
        $ranges = $this->expression_annotations();
        $pos1 = 0;
        $x = "";
        for ($i = 0; $i < count($ranges); ++$i) {
            $ri = $ranges[$i];
            if ($ri->pos1 < $pos1
                || ($i + 1 < count($ranges) && $ri->pos2 >= $ranges[$i + 1]->pos1)) {
                continue;
            }
            $x .= htmlspecialchars(substr($this->expression, $pos1, $ri->pos1 - $pos1))
                . '<abbr title="' . htmlspecialchars($ri->description) . '">'
                . htmlspecialchars(substr($this->expression, $ri->pos1, $ri->pos2 - $ri->pos1))
                . '</abbr>';
            $pos1 = $ri->pos2;
        }
        return $x . htmlspecialchars(substr($this->expression, $pos1));
    }


    /** @return int */
    function register_info($info) {
        $index = array_search($info, $this->info, true);
        if ($index === false) {
            $this->info[] = $info;
            $index = count($this->info) - 1;
        }
        return $index;
    }

    /** @return PaperInfo */
    function placeholder_prow() {
        if ($this->_placeholder_prow === null) {
            $this->_placeholder_prow = PaperInfo::make_placeholder($this->conf, -1);
        }
        return $this->_placeholder_prow;
    }


    /** @return list<MessageItem> */
    function message_list() {
        return $this->lerrors;
    }

    /** @return string */
    function full_feedback_text() {
        return MessageSet::feedback_text($this->message_list());
    }


    /** @return Fexpr */
    function fexpr() {
        return $this->_fexpr;
    }


    /** @return bool */
    function ok() {
        return $this->_format !== Fexpr::FERROR;
    }

    /** @return bool */
    function viewable() {
        return $this->_format !== Fexpr::FERROR
            && $this->_format !== Fexpr::FNULL;
    }


    /** @return int */
    function format() {
        return $this->_format;
    }

    /** @return mixed */
    function format_detail() {
        return $this->_format_detail;
    }

    /** @return string */
    function format_description() {
        if (!$this->ok()) {
            return "error";
        }
        return $this->_fexpr->format_description();
    }

    /** @return bool */
    function format_is_numeric() {
        return $this->_format === Fexpr::FNULL
            || $this->_format === Fexpr::FNUMERIC
            || ($this->_format === Fexpr::FREVIEWFIELD
                && $this->_format_detail->is_numeric())
            || $this->_format === Fexpr::FPID;
    }

    /** @return PaperOption */
    function format_sf() {
        assert($this->_format === Fexpr::FSUBFIELD);
        return $this->_format_detail;
    }

    /** @return ReviewField */
    function format_rf() {
        assert($this->_format === Fexpr::FREVIEWFIELD);
        return $this->_format_detail;
    }


    /** @return bool */
    function indexed() {
        return $this->_indexed;
    }

    /** @return int */
    function index_type() {
        return $this->_index_type;
    }


    /** @return $this */
    function bind_clear() {
        foreach ($this->_params as $vdef) {
            $this->info[$vdef->_info_index] = null;
        }
        return $this;
    }

    /** @param string $name
     * @param mixed $value
     * @return $this */
    function bind($name, $value) {
        if (($vdef = $this->_params[$name] ?? null)) {
            $this->info[$vdef->_info_index] = $value;
        }
        return $this;
    }

    /** @param FmtArg|array<string,mixed> ...$args
     * @return $this */
    function bind_all(...$args) {
        foreach ($args as $arg) {
            if (is_array($arg)) {
                foreach ($arg as $name => $value) {
                    $this->bind($name, $value);
                }
            } else {
                $this->bind($arg->name, $arg->value);
            }
        }
        return $this;
    }


    private function debug_report($function, $reason) {
        if (self::$DEBUG === 1) {
            error_log("{$function}\n");
        } else if (self::$DEBUG > 1) {
            Conf::msg_debugt("// {$reason}\n{$function}\n");
        }
    }

    /** Return the function defined by generated code `$function`. A syntax
     * error in that code is a formula compiler bug; log it and return null.
     * @param string $function
     * @param string $reason
     * @return callable */
    private function _make_function($function, $reason) {
        try {
            return eval("return {$function};");
        } catch (ParseError $e) {
            error_log("{$this->conf->dbname}: Formula {$reason} compile error: {$e->getMessage()} on line {$e->getLine()}\n  formula: {$this->expression}\n{$function}");
            return null;
        }
    }

    /** @param Contact $user
     * @param string $expr
     * @param int $sortable
     * @return string */
    private static function compile_body($user, FormulaCompiler $state, $expr,
                                         $sortable) {
        $t = "";
        if ($user) {
            $t .= "assert(\$user->contactXid === {$user->contactXid});\n  ";
            // $t .= "if (\$user->contactXid !== {$user->contactXid}) { error_log(debug_string_backtrace()); }\n  ";
        }
        $t .= $state->statement_text();
        if ($expr !== null) {
            $t .= "\n  \$x = {$expr};";
            if ($sortable & 1) {
                $t .= "\n  \$x = is_bool(\$x) ? (int) \$x : \$x;";
            }
            $t .= "\n  return is_float(\$x) && !is_finite(\$x) ? null : \$x;\n";
        }
        return $t;
    }

    static private function protect_string($s) {
        return str_replace("?>", "? >", simplify_whitespace($s));
    }

    /** @param int $sortable
     * @return callable(PaperInfo,?int,Contact):mixed */
    private function _compile_function($sortable) {
        if ($this->ok()) {
            $state = new FormulaCompiler($this);
            if ($this->_indexed) {
                $state->ensure_initial_index();
            }
            $expr = $this->_fexpr->compile($state);
            $body = self::compile_body($this->user, $state, $expr, $sortable);
        } else {
            $body = "return null;\n";
        }
        $function = "function (\$prow, \$index, \$user, \$formula) {\n  ";
        if (self::$DEBUG) {
            $function .= "// " . self::protect_string($this->expression) . "\n  ";
        }
        $function .= $body . "}";
        $this->debug_report($function, "main");
        return $this->_make_function($function, $sortable ? "sortable" : "main")
            ?? function ($prow, $index, $user, $formula) { return null; };
    }

    /** @return $this */
    function prepare() {
        $this->_f_main = $this->_f_main ?? $this->_compile_function(0);
        return $this;
    }

    /** @param PaperInfo $prow
     * @param mixed $index
     * @return mixed */
    function eval($prow, $index) {
        return call_user_func($this->_f_main, $prow, $index, $this->user, $this);
    }

    /** @return $this */
    function prepare_sortable() {
        $this->_f_sortable = $this->_f_sortable ?? $this->_compile_function(1);
        return $this;
    }

    /** @param PaperInfo $prow
     * @param mixed $index
     * @return mixed */
    function eval_sortable($prow, $index) {
        return call_user_func($this->_f_sortable, $prow, $index, $this->user, $this);
    }

    /** @return $this */
    function prepare_json() {
        $this->_f_json = $this->_f_json ?? $this->_compile_function(2);
        return $this;
    }

    /** @param PaperInfo $prow
     * @param mixed $index
     * @return mixed */
    function eval_json($prow, $index) {
        return call_user_func($this->_f_json, $prow, $index, $this->user, $this);
    }

    /** @param int ...$index_types
     * @return int */
    static function combine_index_types(Contact $user, ...$index_types) {
        $rit = 0;
        foreach ($index_types as $it) {
            // one formula can mix review and PC data; combine that as two
            // formulas would be combined
            $xit = $it & ~Fexpr::IDX_MY;
            if (($xit & ($xit - 1)) !== 0
                && ($xit & Fexpr::IDXM_REVIEW) !== $xit) {
                $it = Fexpr::IDX_PC;
            }
            if ($it === 0 || $it === Fexpr::IDX_MY || $it === $rit) {
                // nothing
            } else if ($rit === 0) {
                $rit = $it;
            } else if ((($rit | $it) & Fexpr::IDXM_REVIEW) === ($rit | $it)) {
                $rit |= $it;
            } else {
                $rit = Fexpr::IDX_PC;
            }
        }
        if ($rit === Fexpr::IDX_PC && !$user->can_view_pc()) {
            $rit = Fexpr::IDX_ANYREVIEW;
        }
        return $rit;
    }

    /** @return $this */
    function prepare_indexer() {
        $index_type = $this->_external_index_type ? : $this->_index_type;
        if ($index_type === 0) {
            $this->_f_indexer = function ($prow, $user, $formula) { return [null]; };
            return $this;
        }
        $state = new FormulaCompiler($this);
        $eir = $state->extracted_index_range($index_type);
        $state->gstmt[] = "return {$eir};";
        $body = join("\n  ", $state->gstmt) . "\n";
        $function = "function (\$prow, \$user, \$formula) {\n  ";
        if (self::$DEBUG) {
            $function .= "// index type " . dechex($index_type) . "\n  ";
        }
        $function .= $body . "}";
        $this->debug_report($function, "indexer");
        $this->_f_indexer = $this->_make_function($function, "indexer")
            ?? function ($prow, $user, $formula) { return [null]; };
        return $this;
    }

    /** @param PaperInfo $prow
     * @return mixed */
    function eval_indexer($prow) {
        return call_user_func($this->_f_indexer, $prow, $this->user, $this);
    }

    /** @param mixed $index
     * @return ?ReviewInfo */
    function indexer_to_rrow(PaperInfo $prow, $index) {
        if (!$index) {
            return null;
        }
        // review index always yields review
        if ($this->_external_index_type & Fexpr::IDXM_REVIEW) {
            assert($index instanceof ReviewInfo);
            return $index;
        }
        // otherwise, only attribute visible identities
        if ($this->_external_index_type === Fexpr::IDX_PREF) {
            [$uid, $pref] = $index;
            assert($pref instanceof PaperReviewPreference);
            if (!$this->user->can_view_preference($prow)) {
                return null;
            }
        } else {
            $uid = $index->contactId;
        }
        if (($rrow = $prow->review_by_user($uid))
            && $this->user->can_view_review_identity($prow, $rrow)) {
            return $rrow;
        }
        return null;
    }

    /** @return bool */
    function support_combiner() {
        if ($this->_supports_combiner !== null) {
            return $this->_supports_combiner;
        }
        $this->_supports_combiner = false;
        if (!$this->ok()) {
            return false;
        }

        $state = FormulaCompiler::make_combiner($this);
        $fexpr = $this->_fexpr->compile($state);
        if ($state->term_error || $state->term_compiler->term_error) {
            $this->_f_extractor = function ($prow, $index, $user, $formula) { return null; };
            $this->_f_combiner = function ($extractor_results) { return null; };
            return false;
        }
        $this->_supports_combiner = true;
        $this->_extractor_indexed = $state->term_compiler->indexed;
        $this->_extractor_index_type = $state->term_index_type;

        $extractor_str = "function (\$prow, \$index, \$user, \$formula) {\n  ";
        if (self::$DEBUG) {
            $extractor_str .= "// extractor " . self::protect_string($this->expression) . "\n  ";
        }
        $state->term_compiler->ensure_initial_index();
        $extractor_str .= self::compile_body($this->user, $state->term_compiler, "[" . join(",", $state->term_compiler->term_list) . "]", 0)
            . "}";
        $this->debug_report($extractor_str, "extractor");
        $this->_f_extractor = $this->_make_function($extractor_str, "extractor");

        if ($this->_f_combiner === null && $this->_f_extractor) {
            // Never need to recompile the combiner, which is insensitive to index type
            $combiner_str = "function (\$extractor_results) {\n  ";
            if (self::$DEBUG) {
                $combiner_str .= "// combiner " . self::protect_string($this->expression) . "\n  ";
            }
            $combiner_str .= self::compile_body(null, $state, $fexpr, 0)
                . "}";
            $this->debug_report($combiner_str, "combiner");
            $this->_f_combiner = $this->_make_function($combiner_str, "combiner");
        }

        if (!$this->_f_extractor || !$this->_f_combiner) {
            // compile error (logged): the formula evaluates to null
            $this->_f_extractor = function ($prow, $index, $user, $formula) { return null; };
            $this->_f_combiner = function ($extractor_results) { return null; };
        }
        return true;
    }

    /** @return $this */
    function prepare_extractor() {
        if ($this->_f_extractor === null) {
            $this->_supports_combiner = null;
            $this->support_combiner();
        }
        return $this;
    }

    /** @param PaperInfo $prow
     * @param mixed $index
     * @return mixed */
    function eval_extractor($prow, $index) {
        return call_user_func($this->_f_extractor, $prow, $index, $this->user, $this);
    }

    /** @return $this */
    function prepare_combiner() {
        $this->support_combiner();
        return $this;
    }

    /** @param list<mixed> $extractor_results
     * @return mixed */
    function eval_combiner($extractor_results) {
        return call_user_func($this->_f_combiner, $extractor_results);
    }


    /** @return int */
    function external_index_type() {
        return $this->_external_index_type;
    }

    /** @param int $external_index_type */
    function set_external_index_type($external_index_type) {
        if ($this->_external_index_type !== $external_index_type) {
            $this->_external_index_type = $external_index_type;
            $this->_f_main = $this->_f_json = $this->_f_sortable = null;
            $this->_f_indexer = $this->_f_extractor = null;
        }
    }


    function add_query_options(&$queryOptions) {
        if ($this->ok()) {
            $state = new FormulaCompiler($this);
            $state->queryOptions =& $queryOptions;
            $this->_fexpr->compile($state);
            // (index the way `prepare_indexer` will)
            $index_type = $this->_external_index_type ? : $this->_index_type;
            if ($index_type > 0) {
                $state->index_range($index_type);
            }
        }
    }

    /** @param array<int,true> &$oids */
    function paper_options(&$oids) {
        if ($this->ok()) {
            $this->_fexpr->paper_options($oids);
        }
    }

    /** @return ValueFormat */
    function value_format() {
        require_once(__DIR__ . "/valueformat.php");
        if ($this->_value_format !== null) {
            return $this->_value_format;
        }
        if (!$this->ok()) {
            $this->_value_format = Null_ValueFormat::main();
        } else if ($this->_format <= Fexpr::FNUMERIC
                   || $this->_format === Fexpr::FPID) {
            $this->_value_format = Numeric_ValueFormat::main();
        } else if ($this->_format === Fexpr::FBOOL) {
            $this->_value_format = Bool_ValueFormat::main();
        } else if ($this->_format === Fexpr::FREVIEWFIELD) {
            $this->_value_format = new ReviewField_ValueFormat($this->format_rf());
        } else if ($this->_format === Fexpr::FSUBFIELD) {
            $this->_value_format = $this->format_sf()->value_format($this->user);
        } else if ($this->_format === Fexpr::FPREFEXPERTISE) {
            $this->_value_format = new Expertise_ValueFormat($this->conf);
        } else if ($this->_format === Fexpr::FREVIEWER) {
            $this->_value_format = new User_ValueFormat($this->user);
        } else if ($this->_format === Fexpr::FDATE) {
            $this->_value_format = new Date_ValueFormat;
        } else if ($this->_format === Fexpr::FTIME) {
            $this->_value_format = new Time_ValueFormat;
        } else if ($this->_format === Fexpr::FDATEDELTA
                   || $this->_format === Fexpr::FTIMEDELTA) {
            $this->_value_format = Duration_ValueFormat::main();
        } else {
            $this->_value_format = Numeric_ValueFormat::main();
        }
        return $this->_value_format;
    }


    /** @return bool */
    function is_sumlike() {
        return $this->ok()
            && ($this->_fexpr->op === "sum"
                || $this->_fexpr->op === "count");
    }

    /** @return bool */
    function extractor_indexed() {
        $this->support_combiner();
        return $this->_supports_combiner && $this->_extractor_indexed;
    }

    /** @return int */
    function extractor_index_type() {
        $this->support_combiner();
        assert($this->_supports_combiner);
        return $this->_extractor_index_type;
    }

    #[\ReturnTypeWillChange]
    /** @return array<string,mixed> */
    function jsonSerialize() {
        $j = [];
        $j["expression"] = $this->expression;
        $j["parse"] = $this->_fexpr;
        return $j;
    }
}
