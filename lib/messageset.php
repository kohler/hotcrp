<?php
// messageset.php -- HotCRP sets of messages by fields
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class MessageItem implements JsonSerializable {
    /** @var ?string */
    public $field;
    /** @var string */
    public $message;
    /** @var int */
    public $status;
    /** @var ?int */
    public $pos1;
    /** @var ?int */
    public $pos2;
    /** @var ?string */
    public $context;
    /** @var bool */
    public $nested_context = false;
    /** @var null|int|string */
    public $landmark;
    /** @var ?string */
    public $fmessage;
    /** @var ?list<mixed> */
    public $args;
    /** @var ?string */
    public $item_class;

    /** @param int $status
     * @param ?string $field
     * @param string $m
     * @param mixed ...$args
     * @suppress PhanTypeMismatchProperty */
    function __construct($status, $field = null, $m = "", ...$args) {
        $this->status = $status;
        if (($field ?? "") !== "") {
            $this->field = $field;
        }
        if (!empty($args)) {
            $this->fmessage = $m ?? "";
            $this->args = $args;
        } else {
            $this->message = $m ?? "";
        }
    }

    /** @return $this */
    private function _f() {
        if ($this->fmessage === null) {
            $this->fmessage = $this->message;
            if ($this->args === null) {
                $this->args = [];
            }
            $this->message = null;
        }
        return $this;
    }

    /** @param ?string $item_class
     * @return $this */
    function set_item_class($item_class) {
        $this->item_class = $item_class;
        return $this;
    }

    /** @param object $x
     * @return MessageItem */
    static function from_json($x) {
        $mi = new MessageItem($x->status ?? 0, $x->field ?? null, $x->message ?? "");
        if (isset($x->pos1) && is_int($x->pos1)) {
            $mi->pos1 = $x->pos1;
        }
        if (isset($x->pos2) && is_int($x->pos2)) {
            $mi->pos2 = $x->pos2;
        }
        if (isset($x->landmark) && (is_int($x->landmark) || is_string($x->landmark))) {
            $mi->landmark = $x->landmark;
        }
        return $mi;
    }

    /** @return bool */
    function need_fmt() {
        return $this->fmessage !== null && $this->message === null;
    }

    /** @param Fmt $fmt
     * @param string|FmtArg ...$args
     * @return $this */
    function fmt($fmt, ...$args) {
        if ($this->fmessage !== null && $this->message === null) {
            $this->message = $fmt->_($this->fmessage, ...$this->args, ...$args);
        }
        return $this;
    }

    /** @param int $format
     * @return string */
    function message_as($format) {
        return Ftext::as($format, $this->message);
    }

    /** @param array{field?:?string,message?:string,status?:int,problem_status?:int,pos_offset?:int,top_pos_offset?:int,top_context?:?string} $updates
     * @return MessageItem */
    function with($updates) {
        $mi = clone $this;
        if (array_key_exists("field", $updates)) {
            $mi->field = $updates["field"] === "" ? null : $updates["field"];
        }
        if (array_key_exists("status", $updates)) {
            $mi->status = $updates["status"];
        } else if (array_key_exists("problem_status", $updates)
                   && ($this->status === MessageSet::WARNING || $this->status === MessageSet::ERROR)) {
            $mi->status = $updates["problem_status"];
        }
        if (array_key_exists("message", $updates)) {
            $mi->message = $updates["message"];
        }
        if (array_key_exists("pos1", $updates)) {
            $mi->pos1 = $updates["pos1"];
        } else if ($mi->pos1 !== null
                   && array_key_exists("pos_offset", $updates)) {
            $mi->pos1 += $updates["pos_offset"];
        } else if ($mi->pos1 !== null
                   && !$mi->nested_context
                   && array_key_exists("top_pos_offset", $updates)) {
            $mi->pos1 += $updates["top_pos_offset"];
        }
        if (array_key_exists("pos2", $updates)) {
            $mi->pos2 = $updates["pos2"];
        } else if ($mi->pos2 !== null
                   && array_key_exists("pos_offset", $updates)) {
            $mi->pos2 += $updates["pos_offset"];
        } else if ($mi->pos2 !== null
                   && !$mi->nested_context
                   && array_key_exists("top_pos_offset", $updates)) {
            $mi->pos2 += $updates["top_pos_offset"];
        }
        if (array_key_exists("context", $updates)) {
            $mi->context = $updates["context"];
        } else if (array_key_exists("top_context", $updates)
                   && !$mi->nested_context) {
            $mi->context = $updates["top_context"];
        }
        if (array_key_exists("nested_context", $updates)) {
            $mi->nested_context = $updates["nested_context"];
        }
        if (array_key_exists("landmark", $updates)) {
            $mi->landmark = $updates["landmark"];
        }
        return $mi;
    }

    /** @param ?string $m
     * @return MessageItem */
    function with_message($m) {
        return $this->message === ($m ?? "") ? $this : $this->with(["message" => $m ?? ""]);
    }

    /** @param ?string $field
     * @return MessageItem */
    function with_field($field) {
        return $this->field === $field ? $this : $this->with(["field" => $field]);
    }

    /** @param int $status
     * @return MessageItem */
    function with_max_status($status) {
        return $this->status <= $status ? $this : $this->with(["status" => $status]);
    }

    /** @param ?string $landmark
     * @return MessageItem */
    function with_landmark($landmark) {
        return $this->landmark === $landmark ? $this : $this->with(["landmark" => $landmark]);
    }

    /** @param string $text
     * @return MessageItem */
    function with_prefix($text) {
        if ($this->message === "" || ($text ?? "") === "") {
            return $this;
        }
        $mi = clone $this;
        $mi->message = Ftext::concat($text, $mi->message);
        return $mi;
    }

    /** @return MessageItem */
    function without_context() {
        if ($this->pos1 === null && $this->pos2 === null && $this->context === null) {
            return $this;
        }
        $mi = clone $this;
        $mi->pos1 = $mi->pos2 = $mi->context = null;
        return $mi;
    }

    #[\ReturnTypeWillChange]
    function jsonSerialize() {
        $x = ["status" => $this->status];
        if ($this->field !== null) {
            $x["field"] = $this->field;
        }
        if ($this->message !== "") {
            $x["message"] = $this->message;
        }
        if ($this->pos1 !== null && $this->context !== null) {
            $x["context"] = Ht::make_mark_substring($this->context, $this->pos1, $this->pos2);
        } else if ($this->pos1 !== null) {
            $x["pos1"] = $this->pos1;
            $x["pos2"] = $this->pos2;
        }
        if ($this->landmark !== null) {
            $x["landmark"] = $this->landmark;
        }
        return (object) $x;
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function estop($msg, ...$args) {
        return new MessageItem(MessageSet::ESTOP, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function estop_at($field, $msg = "", ...$args) {
        return new MessageItem(MessageSet::ESTOP, $field, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function error($msg, ...$args) {
        return new MessageItem(2, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function error_at($field, $msg = "", ...$args) {
        return new MessageItem(2, $field, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function warning($msg, ...$args) {
        return new MessageItem(1, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function warning_at($field, $msg = "", ...$args) {
        return new MessageItem(1, $field, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function success($msg, ...$args) {
        return new MessageItem(MessageSet::SUCCESS, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function success_at($field, $msg = "", ...$args) {
        return new MessageItem(MessageSet::SUCCESS, $field, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function plain($msg, ...$args) {
        return new MessageItem(MessageSet::PLAIN, null, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function fplain($msg, ...$args) {
        return (new MessageItem(MessageSet::PLAIN, null, $msg, ...$args))->_f();
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function marked_note($msg, ...$args) {
        return new MessageItem(MessageSet::MARKED_NOTE, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function marked_note_at($field, $msg = "", ...$args) {
        return new MessageItem(MessageSet::MARKED_NOTE, $field, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function warning_note($msg, ...$args) {
        return new MessageItem(MessageSet::WARNING_NOTE, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function warning_note_at($field, $msg = "", ...$args) {
        return new MessageItem(MessageSet::WARNING_NOTE, $field, $msg, ...$args);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function urgent_note($msg, ...$args) {
        return new MessageItem(MessageSet::URGENT_NOTE, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function urgent_note_at($field, $msg = "", ...$args) {
        return new MessageItem(MessageSet::URGENT_NOTE, $field, $msg);
    }

    /** @param ?string $msg
     * @return MessageItem */
    static function inform($msg, ...$args) {
        return new MessageItem(MessageSet::INFORM, null, $msg, ...$args);
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    static function inform_at($field, $msg = "", ...$args) {
        return new MessageItem(MessageSet::INFORM, $field, $msg, ...$args);
    }
}

class MessageSet {
    /** @var list<MessageItem> */
    private $msgs = [];
    /** @var array<string,int> */
    private $errf = [];
    /** @var int */
    private $problem_status = 0;
    /** @var ?array<string,int> */
    private $pstatus_at;
    /** @var int */
    private $_ms_flags = 0;
    /** @var null|Conf|Fmt */
    private $_fmt;

    const IGNORE_MSGS = 1;
    const IGNORE_DUPS = 2;
    const NEED_FMT = 8;

    // These numbers are stored in databases (e.g., PaperStorage.infoJson.cfmsg)
    // and should be changed only with great care.
    const INFORM = -5;
    const MARKED_NOTE = -4;
    const SUCCESS = -3;
    const WARNING_NOTE = -2;
    const URGENT_NOTE = -1;
    const PLAIN = 0;
    const WARNING = 1;
    const ERROR = 2;
    const ESTOP = 3;
    const MIN_STATUS = -5;
    const MAX_STATUS = 3;

    /** @return $this */
    function clear_messages() {
        $this->errf = $this->msgs = [];
        $this->problem_status = 0;
        $this->_ms_flags &= ~self::NEED_FMT;
        return $this;
    }

    /** @return bool */
    function need_message_formatter() {
        return ($this->_ms_flags & self::NEED_FMT) !== 0
            && !$this->_fmt;
    }

    /** @param Conf|Fmt $fmt
     * @return $this */
    function set_message_formatter($fmt) {
        $this->_fmt = $fmt;
        return $this;
    }

    /** @param int $message_count */
    function clear_messages_since($message_count) {
        assert($message_count >= 0 && $message_count <= count($this->msgs));
        if ($message_count < count($this->msgs)) {
            array_splice($this->msgs, $message_count);
            $this->errf = [];
            $this->problem_status = 0;
            foreach ($this->msgs as $mi) {
                $this->_account_item($mi);
            }
        }
    }

    function clear() {
        $this->clear_messages();
    }

    /** @param int $clearf
     * @param int $wantf */
    private function change_ms_flags($clearf, $wantf) {
        $this->_ms_flags = ($this->_ms_flags & ~$clearf) | $wantf;
    }

    /** @param bool $x
     * @return bool */
    function swap_ignore_messages($x) {
        $oim = ($this->_ms_flags & self::IGNORE_MSGS) !== 0;
        $this->change_ms_flags(self::IGNORE_MSGS, $x ? self::IGNORE_MSGS : 0);
        return $oim;
    }

    /** @param bool $x
     * @return $this */
    function set_ignore_duplicates($x) {
        $this->change_ms_flags(self::IGNORE_DUPS, $x ? self::IGNORE_DUPS : 0);
        return $this;
    }

    /** @param bool $x
     * @return $this
     * @deprecated */
    function set_want_ftext($x) {
        return $this;
    }

    /** @param string $field
     * @param -5|-4|-3|-2|-1|0|1|2|3 $status */
    function set_status_for_problem_at($field, $status) {
        $this->pstatus_at[$field] = $status;
    }

    /** @return void */
    function clear_status_for_problem_at() {
        $this->pstatus_at = [];
    }

    /** @param MessageItem $mi
     * @param bool $ignore_field
     * @return int|false
     *
     * Return the index of an already-registered message compatible with `$mi`,
     * if one exists and is easy to find. Used to suppress duplicates. Not
     * precise: if there are more than 100 messages, this function can return
     * `false` rather than the index of a duplicate. */
    function message_index($mi, $ignore_field = false) {
        if ($mi->need_fmt()) {
            error_log("cannot call message_index on unformatted message " . debug_string_backtrace());
            return false;
        }
        if ($this->problem_status < $mi->status) {
            return false;
        }
        if ($mi->field !== null
            && !$ignore_field
            && ($this->errf[$mi->field] ?? -5) < $mi->status) {
            return false;
        }
        $this->apply_fmt();
        $nmsgs = count($this->msgs);
        // do not scan long message lists: first 10 + last 90
        for ($i = 0; $i !== $nmsgs; $i = ($i === 9 ? max($nmsgs - 90, 10) : $i + 1)) {
            $m = $this->msgs[$i];
            if ($m->status === $mi->status
                && ($ignore_field || $m->field === $mi->field)
                && $m->message === $mi->message) {
                return $i;
            }
        }
        return false;
    }

    /** @param MessageItem $mi */
    private function _account_item($mi) {
        if ($mi->field !== null) {
            $this->errf[$mi->field] = self::combine_status($this->errf[$mi->field] ?? 0, $mi->status);
        }
        $this->problem_status = max($this->problem_status, $mi->status);
    }

    /** @param int $pos
     * @param MessageItem $mi
     * @return MessageItem */
    function splice_item($pos, $mi) {
        if (($this->_ms_flags & self::IGNORE_MSGS) !== 0) {
            return $mi;
        }
        if (($this->_ms_flags & self::IGNORE_DUPS) !== 0
            && $this->_fmt
            && $mi->need_fmt()) {
            $mi->fmt($this->_fmt->fmt());
        }
        $mtext = $mi->message ?? $mi->fmessage;
        if ($mtext !== ""
            && !Ftext::is_ftext($mtext)) {
            error_log("not ftext: {$mtext} " . debug_string_backtrace());
            if (isset($mi->message)) {
                $mi->message = "<0>{$mtext}";
            } else {
                $mi->fmessage = "<0>{$mtext}";
            }
        }
        if ($mi->need_fmt()) {
            $this->_ms_flags |= self::NEED_FMT;
        }
        if (($this->_ms_flags & self::IGNORE_DUPS) === 0
            || $this->message_index($mi) === false) {
            if ($pos < 0 || $pos >= count($this->msgs)) {
                $this->msgs[] = $mi;
            } else if ($pos === 0) {
                array_unshift($this->msgs, $mi);
            } else {
                array_splice($this->msgs, $pos, 0, [$mi]);
            }
        }
        $this->_account_item($mi);
        return $mi;
    }

    /** @param MessageItem $mi
     * @return MessageItem */
    function append_item($mi) {
        return $this->splice_item(-1, $mi);
    }

    /** @param ?string $field
     * @param MessageItem $mi
     * @return MessageItem */
    function append_item_at($field, $mi) {
        return $this->splice_item(-1, $mi->with_field($field));
    }

    /** @param MessageItem $mi
     * @return MessageItem */
    function prepend_item($mi) {
        return $this->splice_item(0, $mi);
    }

    /** @param iterable<MessageItem> $message_list */
    function append_list($message_list) {
        if (($this->_ms_flags & self::IGNORE_MSGS) !== 0) {
            return;
        }
        foreach ($message_list as $mi) {
            $this->append_item($mi);
        }
    }

    /** @param MessageSet $ms
     * @return $this */
    function append_set($ms) {
        if (($this->_ms_flags & self::IGNORE_MSGS) !== 0) {
            return $this;
        }
        $mlx = $ms->need_message_formatter()
            ? $ms->unformatted_message_list()
            : $ms->message_list();
        foreach ($mlx as $mi) {
            $this->append_item($mi);
        }
        return $this;
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    function estop_at($field, $msg = null, ...$args) {
        return $this->append_item(new MessageItem(self::ESTOP, $field, $msg, ...$args));
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    function error_at($field, $msg = null, ...$args) {
        return $this->append_item(new MessageItem(self::ERROR, $field, $msg, ...$args));
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    function warning_at($field, $msg = null, ...$args) {
        return $this->append_item(new MessageItem(self::WARNING, $field, $msg, ...$args));
    }

    /** @param ?string $field
     * @param ?string $msg
     * @param null|0|1|2|3 $default_status
     * @return MessageItem */
    function problem_at($field, $msg = null, $default_status = 1) {
        $status = $this->pstatus_at[$field] ?? $default_status ?? 1;
        return $this->append_item(new MessageItem($status, $field, $msg));
    }

    /** @param ?string $field
     * @param ?string $msg
     * @return MessageItem */
    function inform_at($field, $msg, ...$args) {
        return $this->append_item(new MessageItem(self::INFORM, $field, $msg, ...$args));
    }

    /** @param ?string $msg
     * @return MessageItem */
    function success($msg, ...$args) {
        return $this->append_item(new MessageItem(self::SUCCESS, null, $msg, ...$args));
    }

    /** @param MessageItem $mi
     * @param -5|-4|-3|-2|-1|0|1|2|3 $status */
    function change_item_status($mi, $status) {
        if ($mi->status <= 0 || $status > $mi->status) {
            $mi->status = $status;
            if (!($this->_ms_flags & self::IGNORE_MSGS)) {
                if ($mi->field !== null) {
                    $this->errf[$mi->field] = self::combine_status($this->errf[$mi->field] ?? 0, $mi->status);
                }
                $this->problem_status = max($this->problem_status, $mi->status);
            }
        }
    }


    /** @return bool */
    function has_message() {
        return !empty($this->msgs);
    }
    /** @return ?MessageItem */
    function back_message() {
        if (empty($this->msgs)) {
            return null;
        }
        $this->apply_fmt();
        return $this->msgs[count($this->msgs) - 1];
    }
    /** @return int */
    function message_count() {
        return count($this->msgs);
    }
    /** @return int */
    function problem_status() {
        return $this->problem_status;
    }
    /** @return bool */
    function has_problem() {
        return $this->problem_status >= self::WARNING;
    }
    /** @return bool */
    function has_error() {
        return $this->problem_status >= self::ERROR;
    }
    /** @return bool */
    function has_warning() {
        foreach ($this->msgs as $mi) {
            if ($mi->status === self::WARNING)
                return true;
        }
        return false;
    }
    /** @return bool */
    function has_success() {
        foreach ($this->msgs as $mi) {
            if ($mi->status === self::SUCCESS)
                return true;
        }
        return false;
    }
    /** @return bool */
    function has_urgent_note() {
        foreach ($this->msgs as $mi) {
            if ($mi->status === self::URGENT_NOTE)
                return true;
        }
        return false;
    }
    /** @param int $msgcount
     * @return bool */
    function has_problem_since($msgcount) {
        if ($this->has_problem()) {
            for (; isset($this->msgs[$msgcount]); ++$msgcount) {
                if ($this->msgs[$msgcount]->status >= self::WARNING)
                    return true;
            }
        }
        return false;
    }
    /** @param int $msgcount
     * @return bool */
    function has_error_since($msgcount) {
        if ($this->has_error()) {
            for (; isset($this->msgs[$msgcount]); ++$msgcount) {
                if ($this->msgs[$msgcount]->status >= self::ERROR)
                    return true;
            }
        }
        return false;
    }

    /** @param string $field
     * @return bool */
    function has_message_at($field) {
        return isset($this->errf[$field]);
    }
    /** @param string $field
     * @return int */
    function problem_status_at($field) {
        if ($this->problem_status < self::WARNING) {
            return 0;
        }
        return max($this->errf[$field] ?? 0, 0);
    }
    /** @param string $field
     * @return bool */
    function has_problem_at($field) {
        return $this->problem_status >= self::WARNING
            && ($this->errf[$field] ?? 0) >= self::WARNING;
    }
    /** @param string $field
     * @return bool */
    function has_error_at($field) {
        return $this->problem_status >= self::ERROR
            && ($this->errf[$field] ?? 0) >= self::ERROR;
    }
    /** @param string $field
     * @return int */
    function status_at($field) {
        return $this->errf[$field] ?? 0;
    }

    /** @param ?string $field
     * @param string $prefix
     * @param ?string $separator
     * @return bool */
    static function field_is_under($field, $prefix, $separator = null) {
        return $field !== null
            && str_starts_with($field, $prefix)
            && ($separator === null
                || strlen($field) === strlen($prefix)
                || substr_compare($field, $separator, strlen($prefix), strlen($separator)) === 0);
    }

    /** @param string $prefix
     * @param ?string $separator
     * @return int */
    function problem_status_under($prefix, $separator = null) {
        if ($this->problem_status < self::WARNING) {
            return 0;
        }
        $st = 0;
        foreach ($this->errf as $field => $fst) {
            if ($fst > $st && self::field_is_under($field, $prefix, $separator))
                $st = $fst;
        }
        return $st;
    }
    /** @param string $prefix
     * @param ?string $separator
     * @return bool */
    function has_problem_under($prefix, $separator = null) {
        return $this->problem_status_under($prefix, $separator) >= self::WARNING;
    }
    /** @param string $prefix
     * @param ?string $separator
     * @return bool */
    function has_error_under($prefix, $separator = null) {
        return $this->problem_status_under($prefix, $separator) >= self::ERROR;
    }

    /** @param int $status
     * @param string $rest
     * @return string */
    static function status_class($status, $rest = "", $prefix = "has-") {
        if ($status >= self::ERROR) {
            $sclass = "error";
        } else if ($status === self::WARNING) {
            $sclass = "warning";
        } else if ($status === self::SUCCESS) {
            $sclass = "success";
        } else if ($status === self::MARKED_NOTE) {
            $sclass = "note";
        } else if ($status === self::URGENT_NOTE) {
            $sclass = "urgent-note";
        } else if ($status === self::WARNING_NOTE) {
            $sclass = "warning-note";
        } else {
            return $rest;
        }
        if ($rest !== "") {
            return "{$rest} {$prefix}{$sclass}";
        } else {
            return "{$prefix}{$sclass}";
        }
    }
    /** @param ?string|false $field
     * @param string $rest
     * @param string $prefix
     * @return string */
    function control_class($field, $rest = "", $prefix = "has-") {
        if ($field && ($st = $this->errf[$field] ?? 0) !== 0) {
            return self::status_class($st, $rest, $prefix);
        }
        return $rest;
    }
    /** @param ?int $st1
     * @param int $st2
     * @return int */
    static function combine_status($st1, $st2) {
        if ($st1 === null
            || $st1 === $st2
            || ($st1 === 0 && $st2 !== self::INFORM)
            || ($st1 < $st2 && ($st2 !== 0 || $st1 === self::INFORM))) {
            return $st2;
        }
        return $st1;
    }
    /** @param string $field_prefix
     * @param string $rest
     * @param string $prefix
     * @return string */
    function prefix_control_class($field_prefix, $rest = "", $prefix = "has-") {
        $gst = null;
        foreach ($this->errf as $field => $st) {
            if (str_starts_with($field, $field_prefix))
                $gst = self::combine_status($gst, $st);
        }
        return $gst ? self::status_class($gst, $rest, $prefix) : $rest;
    }
    /** @param string $field_suffix
     * @param string $rest
     * @param string $prefix
     * @return string */
    function suffix_control_class($field_suffix, $rest = "", $prefix = "has-") {
        $gst = null;
        foreach ($this->errf as $field => $st) {
            if (str_ends_with($field, $field_suffix))
                $gst = self::combine_status($gst, $st);
        }
        return $gst ? self::status_class($gst, $rest, $prefix) : $rest;
    }

    /** @return array<string,int> */
    function message_field_map() {
        return $this->errf;
    }

    /** @return list<string> */
    function message_fields() {
        return array_keys($this->errf);
    }

    /** @param int $min_status
     * @return list<string> */
    private function min_status_fields($min_status) {
        $fs = [];
        if ($this->problem_status >= $min_status) {
            foreach ($this->errf as $f => $v) {
                if ($v >= $min_status) {
                    $fs[] = $f;
                }
            }
        }
        return $fs;
    }

    /** @param int $min_status
     * @return \Generator<MessageItem> */
    private function min_status_list($min_status) {
        if ($this->problem_status >= $min_status) {
            $this->apply_fmt();
            foreach ($this->msgs as $mi) {
                if ($mi->status >= $min_status) {
                    yield $mi;
                }
            }
        }
    }

    /** @return list<string> */
    function error_fields() {
        return $this->min_status_fields(self::ERROR);
    }

    /** @return list<string> */
    function problem_fields() {
        return $this->min_status_fields(self::WARNING);
    }


    /** @return list<MessageItem> */
    function unformatted_message_list() {
        return $this->msgs;
    }

    /** @return list<MessageItem> */
    function message_list() {
        $this->apply_fmt();
        return $this->msgs;
    }

    /** @return \Generator<MessageItem> */
    function error_list() {
        return $this->min_status_list(self::ERROR);
    }

    /** @return \Generator<MessageItem> */
    function problem_list() {
        return $this->min_status_list(self::WARNING);
    }

    /** @param string $field
     * @return \Generator<MessageItem> */
    function message_list_at($field) {
        if (!isset($this->errf[$field])) {
            return;
        }
        $this->apply_fmt();
        foreach ($this->msgs as $mi) {
            if ($mi->field === $field) {
                yield $mi;
            }
        }
    }

    /** @param string $prefix
     * @return \Generator<MessageItem>
     * @deprecated */
    function message_list_at_prefix($prefix) {
        return $this->message_list_under($prefix);
    }

    /** @param string $prefix
     * @param ?string $separator
     * @return \Generator<MessageItem> */
    function message_list_under($prefix, $separator = null) {
        $this->apply_fmt();
        foreach ($this->msgs as $mi) {
            if (self::field_is_under($mi->field, $prefix, $separator))
                yield $mi;
        }
    }

    /** @param ?string $field
     * @param string $filter
     * @return bool */
    static private function filter_pattern_match($field, $filter) {
        if (!str_ends_with($filter, "*")) {
            return $field === $filter;
        }
        $filterlen = strlen($filter);
        if ($filterlen === 1) {
            return $field !== null;
        } else if ($field === null) {
            return false;
        }
        /** @phan-suppress-next-line PhanParamSuspiciousOrder */
        if (strpos("/:", $filter[$filterlen - 2]) !== false) {
            $wantlen = max(min(strlen($field), $filterlen - 1), $filterlen - 2);
        } else {
            $wantlen = $filterlen - 1;
        }
        return strlen($field) >= $wantlen
            && substr_compare($field, $filter, 0, $wantlen) === 0;
    }

    /** @param MessageItem $mi
     * @param string|list<string>|Closure(MessageItem):bool $filter
     * @return bool */
    static private function test_filter($mi, $filter) {
        if (is_string($filter)) {
            return $mi->field !== null
                && self::filter_pattern_match($mi->field, $filter);
        } else if (is_array($filter)) {
            if ($mi->field === null) {
                return false;
            }
            foreach ($filter as $f) {
                if (self::filter_pattern_match($mi->field, $f))
                    return true;
            }
            return false;
        }
        return $filter($mi);
    }

    /** @param string|list<string>|Closure(MessageItem):bool $filter
     * @return bool */
    private function filter_may_match($filter) {
        if (is_string($filter)) {
            $fs = [$filter];
        } else if (is_array($filter) && count($filter) === 1) {
            $fs = $filter;
        } else {
            return true;
        }
        foreach ($fs as $f) {
            if (str_ends_with($f, "*") || isset($this->errf[$f]))
                return true;
        }
        return false;
    }

    /** @param string|list<string>|Closure(MessageItem):bool $filter
     * @return \Generator<MessageItem> */
    function message_list_for($filter) {
        if (!$this->filter_may_match($filter)) {
            return;
        }
        $this->apply_fmt();
        foreach ($this->msgs as $mi) {
            if (self::test_filter($mi, $filter))
                yield $mi;
        }
    }

    /** @param string $field
     * @return list<MessageItem> */
    function message_list_with_default_field($field) {
        $this->apply_fmt();
        $ml = [];
        foreach ($this->msgs as $mi) {
            if ($mi->field === null) {
                $mi = $mi->with_field($field);
            }
            $ml[] = $mi;
        }
        return $ml;
    }


    /** @param iterable<MessageItem> $message_list
     * @param callable(MessageItem):(MessageItem|list<MessageItem>) $function
     * @return Generator<MessageItem> */
    static function map($message_list, $function) {
        foreach ($message_list as $mi) {
            $mix = $function($mi) ?? $mi;
            if (is_array($mix)) {
                foreach ($mix as $nmi) {
                    yield $nmi;
                }
            } else {
                yield $mix;
            }
        }
    }

    /** @param MessageItem|iterable<MessageItem>|MessageSet ...$mls
     * @return list<MessageItem> */
    static function make_list(...$mls) {
        $mlx = [];
        foreach ($mls as $ml) {
            if ($ml instanceof MessageItem) {
                $mlx[] = $ml;
            } else if ($ml instanceof MessageSet) {
                array_push($mlx, ...$ml->message_list());
            } else if (!empty($ml)) {
                array_push($mlx, ...$ml);
            }
        }
        return $mlx;
    }

    /** @param Fmt|Conf $fmt
     * @param MessageItem|iterable<MessageItem>|MessageSet ...$mls
     * @return list<MessageItem> */
    static function make_fmt_list($fmt, ...$mls) {
        $mlx = [];
        $xfmt = null;
        foreach ($mls as $ml) {
            if ($ml instanceof MessageSet) {
                $ml = $ml->need_message_formatter()
                    ? $ml->unformatted_message_list()
                    : $ml->message_list();
            } else if ($ml instanceof MessageItem) {
                $ml = [$ml];
            }
            foreach ($ml as $mi) {
                if ($mi->need_fmt()) {
                    $xfmt = $xfmt ?? $fmt->fmt();
                    $mi->fmt($xfmt);
                }
                $mlx[] = $mi;
            }
        }
        return $mlx;
    }

    /** @return $this */
    private function apply_fmt() {
        if (($this->_ms_flags & self::NEED_FMT) === 0) {
            return $this;
        }
        $xfmt = null;
        foreach ($this->msgs as $mi) {
            if (!$mi->need_fmt()) {
                continue;
            }
            if (!$xfmt) {
                if (!$this->_fmt) {
                    error_log("need formatter: {$mi->message} " . debug_string_backtrace());
                    return $this;
                }
                $xfmt = $this->_fmt->fmt();
            }
            $mi->fmt($xfmt);
        }
        $this->_ms_flags &= ~self::NEED_FMT;
        return $this;
    }

    /** @param iterable<MessageItem> $message_list
     * @return int */
    static function list_status($message_list) {
        $status = null;
        foreach ($message_list as $mi) {
            if ($mi->status === self::INFORM || $mi->status === self::PLAIN) {
                continue;
            }
            if ($status === null
                || ($status <= 0 && $mi->status === self::SUCCESS)
                || ($mi->status > 0 && $mi->status > $status)) {
                $status = $mi->status;
            }
        }
        return $status ?? 0;
    }

    /** @param iterable<MessageItem> $message_list
     * @param array $change
     * @return list<MessageItem> */
    static function list_with($message_list, $change) {
        $ml = [];
        foreach ($message_list as $mi) {
            $ml[] = $mi->with($change);
        }
        return $ml;
    }


    /** @param string $t
     * @param string $tcontext
     * @param bool $li
     * @param string $liclass
     * @return string */
    static private function render_feedback_item($t, $tcontext, $li, $liclass) {
        if ($li && $liclass !== "") {
            return "<li class=\"{$liclass}\">{$t}{$tcontext}</li>";
        } else if ($li) {
            return "<li>{$t}{$tcontext}</li>";
        }
        return $t . $tcontext;
    }

    /** @param iterable<MessageItem> $message_list
     * @bool $li
     * @return list<string> */
    static function feedback_html_items($message_list, $li = false) {
        $ts = [];
        $t = $tcontext = "";
        $liclass = "";
        $last_mi = $last_landmark = null;
        foreach ($message_list as $mi) {
            if ($mi->message === null) {
                if ($mi->fmessage !== null) {
                    error_log("unformatted message {$mi->fmessage} " . debug_string_backtrace());
                }
                continue;
            }

            if ($mi->message === ""
                && ($mi->pos1 === null || $mi->context === null)) {
                continue;
            }

            // render message
            $s = $mi->message_as(5);
            $pstart = $pstartclass = "";
            if (str_starts_with($s, "<p")) {
                if ($s[2] === ">") {
                    $pstart = "<p>";
                    $s = substr($s, 3);
                } else if (preg_match('/\A<p class="(.*?)">/', $s, $m)) {
                    $pstart = $m[0];
                    $pstartclass = "{$m[1]} ";
                    $s = substr($s, strlen($m[0]));
                }
            }

            // close previous message
            // (special case: avoid duplicate messages if adding context)
            if ($last_mi
                && $last_mi->status === $mi->status
                && $last_mi->message === $mi->message
                && ($last_mi->landmark ?? "") === ""
                && ($mi->landmark ?? "") === ""
                && $mi->pos1 !== null
                && $mi->context !== null) {
                $s = "";
            } else if ($mi->status !== self::INFORM
                       && ($t !== "" || $tcontext !== "")) {
                $ts[] = self::render_feedback_item($t, $tcontext, $li, $liclass);
                $t = $tcontext = $liclass = "";
            } else if ($mi->context !== null
                       && $mi->pos1 !== null
                       && $tcontext !== "") {
                $t .= $tcontext;
                $tcontext = "";
            }

            // render landmark
            if ($mi->landmark !== null
                && $mi->landmark !== ""
                && ($mi->status !== self::INFORM || $mi->landmark !== $last_landmark)) {
                if (($mk = self::landmark_context_marker($mi))) {
                    $lm = htmlspecialchars($mk[0]) . " <em>" . htmlspecialchars($mk[1]) . "</em> ";
                } else {
                    $lm = "<span class=\"lineno\">" . htmlspecialchars($mi->landmark) . ":</span> ";
                }
            } else {
                $lm = "";
            }

            // add message
            if ($s === "") {
                // Do not report message
            } else if ($mi->status !== self::INFORM) {
                if ($pstart !== "") {
                    $pstart = "<p class=\"" . self::status_class($mi->status, "{$pstartclass}is-diagnostic", "is-") . "\">";
                    $k = "has-diagnostic";
                } else {
                    $k = self::status_class($mi->status, "is-diagnostic", "is-");
                }
                $t .= "<div class=\"{$k}\">{$pstart}{$lm}{$s}</div>";
                if ($mi->item_class !== null) {
                    $liclass = $mi->item_class;
                }
            } else {
                $t .= "<div class=\"msg-inform\">{$pstart}{$lm}{$s}</div>";
            }

            // add context
            if ($mi->context !== null
                && $mi->pos1 !== null) {
                $mark = Ht::mark_substring($mi->context, $mi->pos1, $mi->pos2, $mi->status);
                $lmx = $s === "" ? $lm : "";
                $tcontext = "<div class=\"msg-context\">{$lmx}{$mark}</div>";
            }

            // cleanup
            $last_mi = $mi;
            if ($mi->status !== self::INFORM) {
                $last_landmark = $mi->landmark;
            }
        }
        if ($t !== "" || $tcontext !== "") {
            $ts[] = self::render_feedback_item($t, $tcontext, $li, $liclass);
        }
        return $ts;
    }

    /** @param iterable<MessageItem> $message_list
     * @param ?array<string,mixed> $js
     * @return string */
    static function feedback_html($message_list, $js = null) {
        $items = self::feedback_html_items($message_list, true);
        if (empty($items)) {
            return "";
        }
        if (empty($js)) {
            $k = " class=\"feedback-list\"";
        } else {
            $js["class"] = Ht::add_tokens("feedback-list", $js["class"] ?? null);
            $k = Ht::extra($js);
        }
        return "<ul{$k}>" . join("", $items) . "</ul>";
    }

    /** @param string $field
     * @param ?array<string,mixed> $js
     * @return string */
    function feedback_html_at($field, $js = null) {
        return self::feedback_html($this->message_list_at($field), $js);
    }

    /** @param string $prefix
     * @param ?string $separator
     * @param ?array<string,mixed> $js
     * @return string */
    function feedback_html_under($prefix, $separator = null, $js = null) {
        return self::feedback_html($this->message_list_under($prefix, $separator), $js);
    }

    /** @return string */
    function full_feedback_html() {
        return self::feedback_html($this->message_list());
    }

    /** Match a landmark that marks up context rather than naming a location.
     * Rendered specially in HTML.
     * @param MessageItem $mi
     * @return ?array{string,string} */
    static private function landmark_context_marker($mi) {
        if (($mi->message ?? "") === ""
            && $mi->context !== null
            && is_string($mi->landmark)
            && preg_match('/\A(→)\s++(\S.*+)\z/su', $mi->landmark, $m)) {
            return [$m[1], rtrim($m[2])];
        }
        return null;
    }

    /** @param iterable<MessageItem> $message_list
     * @param bool $include_fields
     * @return string */
    static function feedback_text($message_list, $include_fields = false) {
        $t = [];
        $tcontext = "";
        foreach ($message_list as $mi) {
            if ($mi->message === null) {
                if ($mi->fmessage !== null) {
                    error_log("unformatted message {$mi->fmessage} " . debug_string_backtrace());
                }
                continue;
            }
            if ($mi->message === "") {
                continue;
            }
            if ($tcontext !== ""
                && ($mi->status !== MessageSet::INFORM
                    || ($mi->context !== null && $mi->pos1 !== null))) {
                $t[] = $tcontext;
                $tcontext = "";
            }
            $mt = $mi->message_as(0);
            if ($include_fields && $mi->field !== null) {
                $mt = "{$mi->field}: {$mt}";
            }
            if (($mk = self::landmark_context_marker($mi))) {
                $mt = "{$mk[0]} {$mk[1]} {$mt}";
            } else if ($mi->landmark !== null && $mi->landmark !== "") {
                $mt = "{$mi->landmark}: {$mt}";
            }
            if (!empty($t) && $mi->status === self::INFORM) {
                $mt = "    " . str_replace("\n", "\n    ", $mt);
            }
            $t[] = rtrim($mt) . "\n";
            if ($mi->context !== null && $mi->pos1 !== null) {
                $tcontext = Ht::mark_substring_text($mi->context, $mi->pos1, $mi->pos2, "    ");
            }
        }
        if ($tcontext !== "") {
            $t[] = $tcontext;
        }
        return empty($t) ? "" : join("", $t);
    }

    /** @param string $field
     * @return string */
    function feedback_text_at($field) {
        return self::feedback_text($this->message_list_at($field));
    }

    /** @param string $prefix
     * @param ?string $separator
     * @return string */
    function feedback_text_under($prefix, $separator = null) {
        return self::feedback_text($this->message_list_under($prefix, $separator));
    }

    /** @param bool $include_fields
     * @return string */
    function full_feedback_text($include_fields = false) {
        return self::feedback_text($this->message_list(), $include_fields);
    }
}
