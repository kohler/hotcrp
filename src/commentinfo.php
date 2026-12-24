<?php
// commentinfo.php -- HotCRP helper class for comments
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class CommentInfo {
    /** @var Conf
     * @readonly */
    public $conf;
    /** @var PaperInfo
     * @readonly */
    public $prow;
    /** @var int */
    public $paperId = 0;
    /** @var int */
    public $commentId = 0;
    /** @var int */
    public $contactId = 0;
    /** @var int */
    public $timeModified = 0;
    /** @var int */
    public $timeNotified = 0;
    /** @var int */
    public $timeDisplayed = 0;
    /** @var ?string */
    public $comment;
    /** @var int */
    public $commentType = 0;
    /** @var int */
    public $replyTo = 0;
    /** @var int */
    public $ordinal = 0;
    /** @var int */
    public $authorOrdinal = 0;
    /** @var ?string */
    public $commentTags;
    /** @var int */
    public $commentRound = 0;
    /** @var ?int */
    public $commentFormat;
    /** @var ?string */
    public $commentOverflow;
    /** @var ?string */
    public $commentData;
    /** @var ?object */
    private $_jdata;

    /** @var ?list<NotificationInfo> */
    public $notifications;
    /** @var ?list<MessageItem> */
    public $message_list;
    /** @var ?Contact */
    private $_commenter;
    /** @var int */
    private $_recently_censored = 0;
    /** @var ?bool */
    private $_recently_censorable;
    /** @var ?array<string,mixed> */
    public $_old_prop;
    /** @var ?DocumentInfoSet cached attachment set; holds the staged documents
     * when an attachment change is registered, else the saved documents */
    private $_docs;
    /** @var ?DocumentInfoSet base attachment set; non-null iff an attachment change is staged */
    private $_old_docs;

    const CT_DRAFT = 0x01;          // comment is draft (only set on responses)
    const CT_BLIND = 0x02;          // comment intends to be blind
    const CT_RESPONSE = 0x04;       // comment is a response
    const CT_BYAUTHOR = 0x08;       // comment is by author (but not response)
    const CT_BYSHEPHERD = 0x10;     // comment was made by assigned shepherd
    const CT_HASDOC = 0x20;         // comment has at least one attachment
    const CT_TOPIC_PAPER = 0x40;    // comment topic is paper
    const CT_TOPIC_REVIEW = 0x80;   // comment topic is paper [NON DATABASE]
    const CT_BYADMINISTRATOR = 0x100; // comment was made by administrator
    const CT_TOPIC_DECISION = 0x200; // comment topic is decision
    const CT_BYMETAREVIEWER = 0x400; // comment was made by metareviewer
    const CT_BOT = 0x800;           // this version was written by a bot
    const CT_BOT_PREVIOUS = 0x1000; // a previous version was written by a bot
    const CT_FROZEN = 0x4000;       // comment is frozen (response on deleted round)
    const CT_SUBMIT = 0x8000;       // only used internally, not in database

    const CTVIS_ADMINONLY = 0x00000;
    const CTVIS_PCONLY = 0x10000;
    const CTVIS_REVIEWER = 0x20000;
    const CTVIS_AUTHOR = 0x30000;
    const CTM_VIS = 0xFFF0000;      // NB: no higher bits supported

    const CTM_BYAUTHOR = 0x0C;      // = CT_RESPONSE | CT_BYAUTHOR
    const CTM_TOPIC = 0x2C0;        // mask of comment topics
    const CTM_TOPIC_NONREVIEW = 0x240; // ... except CT_TOPIC_REVIEW
    const CTM_BOT = 0x1800;         // = CT_BOT | CT_BOT_PREVIOUS
    const CT_DBMASK = 0xFFF7F7F;    // CT bits stored in database

    /** @deprecated */
    const CT_BYAUTHOR_MASK = 0x0C;
    /** @deprecated */
    const CTVIS_MASK = 0xFFF0000;

    /** @var array<int,string>
     * @readonly */
    static private $visibility_map = [
        0x00000 /* CTVIS_ADMINONLY */ => "admin",
        0x10000 /* CTVIS_PCONLY */ => "pc",
        0x20000 /* CTVIS_REVIEWER */ => "rev",
        0x30000 /* CTVIS_AUTHOR */ => "au"
    ];
    /** @var array<string,int>
     * @readonly */
    static private $visibility_revmap = [
        "admin" => 0x00000 /* CTVIS_ADMINONLY */,
        "admin_only" => 0x00000 /* CTVIS_ADMINONLY */,
        "a" => 0x30000 /* CTVIS_AUTHOR */,
        "au" => 0x30000 /* CTVIS_AUTHOR */,
        "authors" => 0x30000 /* CTVIS_AUTHOR */,
        "p" => 0x10000 /* CTVIS_PCONLY */,
        "pc" => 0x10000 /* CTVIS_PCONLY */,
        "pc_only" => 0x10000 /* CTVIS_PCONLY */,
        "r" => 0x20000 /* CTVIS_REVIEWER */,
        "rev" => 0x20000 /* CTVIS_REVIEWER */,
        "reviewers" => 0x20000 /* CTVIS_REVIEWER */
    ];
    /** @var array<string,int>
     * @readonly */
    static private $topic_revmap = [
        "dec" => 0x200 /* CT_TOPIC_DECISION */,
        "decision" => 0x200 /* CT_TOPIC_DECISION */,
        "paper" => 0x40 /* CT_TOPIC_PAPER */,
        "rev" => 0,
        "reviews" => 0,
        "submission" => 0x40 /* CT_TOPIC_PAPER */
    ];


    function __construct(?PaperInfo $prow = null, ?Conf $conf = null) {
        if ($prow) {
            $this->conf = $prow->conf;
            $this->prow = $prow;
            $this->paperId = $prow->paperId;
        }
    }

    /** @suppress PhanAccessReadOnlyProperty */
    private function _incorporate(?PaperInfo $prow, Conf $conf) {
        $this->conf = $conf;
        $this->prow = $prow;
        $this->commentId = (int) $this->commentId;
        $this->paperId = (int) $this->paperId;
        $this->contactId = (int) $this->contactId;
        $this->timeModified = (int) $this->timeModified;
        $this->timeNotified = (int) $this->timeNotified;
        $this->timeDisplayed = (int) $this->timeDisplayed;
        if ($this->commentType === null) {
            $this->commentType = self::CTVIS_REVIEWER;
        } else {
            $this->commentType = (int) $this->commentType;
        }
        $this->replyTo = (int) $this->replyTo;
        $this->ordinal = (int) $this->ordinal;
        $this->authorOrdinal = (int) $this->authorOrdinal;
        $this->commentRound = (int) $this->commentRound;
        if ($this->commentFormat !== null) {
            $this->commentFormat = (int) $this->commentFormat;
        }
    }

    /** @param Dbl_Result $result
     * @param PaperInfo|PaperInfoSet|null $prowx
     * @return ?CommentInfo */
    static function fetch($result, $prowx, Conf $conf) {
        $crow = $result->fetch_object("CommentInfo");
        if ($crow) {
            $prow = $prowx instanceof PaperInfoSet ? $prowx->get((int) $crow->paperId) : $prowx;
            $crow->_incorporate($prow, $conf);
        }
        return $crow;
    }

    /** @return CommentInfo */
    static function make_new_template(Contact $user, PaperInfo $prow) {
        $cinfo = new CommentInfo($prow);
        if (($ct = $user->new_comment_flags($prow)) !== 0) {
            $ct |= $ct & self::CT_BYAUTHOR ? self::CTVIS_AUTHOR : self::CTVIS_REVIEWER;
            if (($ct & self::CT_TOPIC_REVIEW) !== 0) {
                $ct &= ~self::CTM_TOPIC_NONREVIEW;
            }
            $cinfo->commentType = $cinfo->fix_type($ct | self::CT_BLIND);
        }
        return $cinfo;
    }

    /** @param ResponseRound $rrd
     * @return CommentInfo */
    static function make_response_template($rrd, PaperInfo $prow) {
        $cinfo = new CommentInfo($prow);
        $cinfo->commentType = $cinfo->fix_type(self::CT_RESPONSE);
        $cinfo->commentRound = $rrd->id;
        return $cinfo;
    }

    /** @param int $ctype
     * @return int */
    static function fix_type_topic($ctype) {
        if (($ctype & self::CTM_TOPIC_NONREVIEW) === 0) {
            $ctype |= self::CT_TOPIC_REVIEW;
        }
        return $ctype;
    }

    /** @param int $ctype
     * @return int */
    function fix_type($ctype) {
        if (($ctype & self::CTM_BYAUTHOR) !== 0) {
            // author-written comments are blind if the submission is
            $blind = $this->prow->blindness_state(false) >= 0 ? self::CT_BLIND : 0;
            if (($ctype & self::CT_RESPONSE) !== 0) {
                return self::CT_RESPONSE
                    | self::CTVIS_AUTHOR
                    | $blind
                    | ($ctype & (self::CT_DRAFT | self::CT_SUBMIT | self::CTM_BOT));
            }
            if (($ctype & self::CTM_VIS) !== self::CTVIS_ADMINONLY
                && ($ctype & self::CTM_VIS) !== self::CTVIS_AUTHOR) {
                $ctype = ($ctype & ~self::CTM_VIS) | self::CTVIS_AUTHOR;
            }
            return self::CT_BYAUTHOR
                | $blind
                | ($ctype & (self::CTM_TOPIC | self::CTM_VIS | self::CT_SUBMIT | self::CTM_BOT));
        }
        $rb = $this->conf->review_blindness();
        if ($rb === Conf::BLIND_NEVER) {
            $ctype &= ~self::CT_BLIND;
        } else if ($rb !== Conf::BLIND_OPTIONAL) {
            $ctype |= self::CT_BLIND;
        }
        return $ctype & ~(self::CT_DRAFT | self::CTM_BYAUTHOR);
    }

    /** @param int $ctype
     * @return bool */
    function has_topic($ctype) {
        return (self::fix_type_topic($this->commentType) & $ctype & self::CTM_TOPIC) !== 0;
    }

    function set_prow(PaperInfo $prow) {
        assert(!$this->prow && $this->paperId === $prow->paperId && $this->conf === $prow->conf);
        /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
        $this->prow = $prow;
    }


    /** @param PaperInfo $prow
     * @param Contact $user
     * @return string */
    static function script($prow, $user) {
        if (!Ht::mark_stash("papercomment")) {
            return "";
        }
        $t = [];
        $crow = new CommentInfo($prow);
        $crow->commentType = self::CT_RESPONSE;
        foreach ($prow->conf->response_round_list() as $rrd) {
            $j = ["wl" => $rrd->wordlimit];
            if ($rrd->hard_wordlimit >= $rrd->wordlimit) {
                $j["hwl"] = $rrd->hard_wordlimit;
            }
            $crow->commentRound = $rrd->id;
            if ($user->can_edit_response($prow, $crow)) {
                if (($m = $rrd->instructions($prow->conf)) !== false) {
                    $j["instrux"] = $m;
                }
                if ($rrd->done) {
                    $j["done"] = $rrd->done;
                }
            }
            $t[] = "hotcrp.set_response_round(" . json_encode_browser($rrd->name) . "," . json_encode_browser($j) . ")";
        }
        return Ht::unstash_script(join(";", $t));
    }

    /** @param PaperInfo $prow
     * @param Contact $user */
    static function print_script($prow, $user) {
        echo self::script($prow, $user);
    }


    /** @return bool */
    function is_response() {
        return ($this->commentType & self::CT_RESPONSE) !== 0;
    }

    /** @return ?ResponseRound */
    function response_round() {
        if (($this->commentType & self::CT_RESPONSE) !== 0) {
            return $this->conf->response_round_by_id($this->commentRound);
        }
        return null;
    }

    /** @param int $ctype
     * @return bool */
    static private function commenttype_needs_ordinal($ctype) {
        return ($ctype & (self::CT_RESPONSE | self::CT_DRAFT)) === 0
            && ($ctype & self::CTM_VIS) !== self::CTVIS_ADMINONLY;
    }

    /** @return bool */
    function ordinal_missing() {
        return self::commenttype_needs_ordinal($this->commentType)
            && ($this->commentType >= self::CTVIS_AUTHOR
                ? $this->authorOrdinal === 0
                : $this->ordinal === 0);
    }

    /** @return ?string */
    function unparse_ordinal() {
        if (self::commenttype_needs_ordinal($this->commentType)) {
            if ($this->commentType >= self::CTVIS_AUTHOR) {
                if ($this->authorOrdinal !== 0) {
                    return "A{$this->authorOrdinal}";
                }
            } else {
                if ($this->ordinal !== 0) {
                    return "{$this->ordinal}";
                }
            }
        }
        return null;
    }

    /** @return string */
    function unparse_html_id() {
        // Return values must match DocumentRequest::check_comment_linkid
        if (($o = $this->unparse_ordinal()) !== null) {
            return "c{$o}";
        } else if (($rrd = $this->response_round()) !== null) {
            return $rrd->id_name();
        }
        return "cx{$this->commentId}";
    }

    /** @return int */
    function mtime(Contact $viewer) {
        if ($viewer->can_view_comment_time($this->prow, $this)) {
            return $this->timeModified;
        }
        return $this->conf->obscure_time($this->timeModified);
    }

    /** @return string */
    function raw_content() {
        return $this->commentOverflow ?? $this->comment ?? "";
    }

    /** @param ContactPermissions $viewer
     * @return bool */
    private function _mention_censorable($viewer) {
        $this->_recently_censorable = !$viewer->is_my_comment($this->prow, $this)
            && !$viewer->can_view_review_identity($this->prow, null);
        return $this->_recently_censorable;
    }

    /** @param ContactPermissions $viewer
     * @param array{int,int,int,int|bool} $mn
     * @param int $censor_until
     * @return bool */
    private function _mention_censor($viewer, $mn, $censor_until) {
        // skip bogus, already-pseudonymous, and self mentions
        if (!is_array($mn)
            || count($mn) < 4
            || ((int) $mn[3] & MentionPhrase::TF_NAMED) === 0
            || $mn[0] === $viewer->contactId
            || !($this->_recently_censorable ?? $this->_mention_censorable($viewer))) {
            return false;
        }
        // skip mentions beyond boundary
        if ($mn[1] >= $censor_until) {
            $this->_recently_censored |= 1;
            return false;
        }
        // do not censor visible shepherd
        $mt = is_int($mn[3]) ? $mn[3] : MentionPhrase::TFM_ALL;
        if (($mt & MentionPhrase::TF_SHEPHERD) !== 0
            && $mn[0] === $this->prow->shepherdContactId
            && $viewer->can_view_shepherd($this->prow)) {
            return false;
        }
        // do not censor visible reviewer identity
        if (($mt & MentionPhrase::TF_REVIEWER) !== 0
            && $this->prow->can_view_review_identity_of($mn[0], $viewer)) {
            return false;
        }
        // do not censor fellow author
        if (($mt & MentionPhrase::TF_AUTHOR) !== 0
            && $this->prow->has_author($viewer)
            && $this->prow->has_author($mn[0])) {
            return false;
        }
        // look up mentionee
        $u = $this->conf->user_by_id($mn[0]);
        if (!$u) {
            return true;
        }
        // do not censor visible administrator
        if ($u->allow_admin($this->prow)
            && $viewer->can_view_manager($this->prow)) {
            return false;
        }
        // censor everyone else
        return true;
    }

    /** @param ContactPermissions $viewer
     * @param int $uid
     * @param null|int|bool $mt
     * @return string */
    private function _mention_pseudonym($viewer, $uid, $mt) {
        $mt = is_int($mt) ? $mt : null;
        $s = $this->prow->unparse_pseudonym($viewer, $uid, $mt) ?? "Anonymous";
        return "@{$s}";
    }

    /** @param ?ContactPermissions $viewer
     * @return bool */
    function content_censored($viewer) {
        if (!$viewer
            || !($mns = $this->data("mentions"))
            || !is_array($mns)) {
            return false;
        }
        $ret = false;
        if ($this->_mention_censorable($viewer)) {
            foreach ($mns as $mn) {
                if ($this->_mention_censor($viewer, $mn, PHP_INT_MAX)) {
                    $ret = true;
                    break;
                }
            }
        }
        $this->_recently_censorable = null;
        return $ret;
    }

    /** @param ?ContactPermissions $viewer
     * @param ?int $censor_until
     * @return string */
    function content($viewer = null, $censor_until = null) {
        $t = $this->raw_content();
        if ($t === ""
            || !$viewer
            || !($mns = $this->data("mentions"))
            || !is_array($mns)) {
            return $t;
        }
        if ($this->_mention_censorable($viewer)) {
            $delta = 0;
            $censor_until = $censor_until ?? PHP_INT_MAX;
            foreach ($mns as $mn) {
                if ($this->_mention_censor($viewer, $mn, $censor_until - $delta)) {
                    $r = $this->_mention_pseudonym($viewer, $mn[0], $mn[3]);
                    $t = substr_replace($t, $r, $mn[1] + $delta, $mn[2] - $mn[1]);
                    $delta += strlen($r) - ($mn[2] - $mn[1]);
                    $this->_recently_censored |= 2;
                }
            }
            if (($this->_recently_censored & 1) !== 0) {
                // truncate where we stopped censoring
                $t = UnicodeHelper::utf8_truncate($t, $censor_until);
            }
        }
        $this->_recently_censorable = null;
        return $t;
    }

    /** @param list<array{int,int,int,int|bool}> $mns
     * @return list<array{int,int,int,int|bool}> */
    private function make_my_mentions(Contact $viewer, $mns) {
        $delta = 0;
        $result = [];
        foreach ($mns as $mn) {
            if ($mn[0] === $viewer->contactId) {
                $result[] = [$mn[0], $mn[1] + $delta, $mn[2] + $delta, $mn[3]];
            } else if ($this->_mention_censor($viewer, $mn, PHP_INT_MAX)) {
                $r = $this->_mention_pseudonym($viewer, $mn[0], $mn[3]);
                $delta += strlen($r) - ($mn[2] - $mn[1]);
            }
        }
        $this->_recently_censorable = null;
        return $result;
    }

    /** @return object */
    private function make_data() {
        if ($this->_jdata === null) {
            $this->_jdata = json_decode($this->commentData ?? "{}") ?? (object) [];
        }
        return $this->_jdata;
    }

    /** @param ?string $key
     * @return mixed */
    function data($key = null) {
        if ($this->commentData === null) {
            return null;
        }
        $this->make_data();
        return $key === null ? $this->_jdata : ($this->_jdata->$key ?? null);
    }

    /** @return Contact */
    function commenter() {
        if ($this->_commenter === null) {
            $this->prow && $this->prow->ensure_reviewer_names();
            $this->_commenter = $this->conf->user_by_id($this->contactId, USER_SLICE)
                ?? Contact::make_deleted($this->conf, $this->contactId);
        }
        return $this->_commenter;
    }


    /** @return ?string */
    function unparse_response_text() {
        if (!($rrd = $this->response_round())) {
            return null;
        }
        $t = $rrd->unnamed ? "Response" : "{$rrd->name} Response";
        if ($this->commentType & self::CT_DRAFT) {
            $t = "Draft {$t}";
        }
        return $t;
    }

    /** @param list<CommentInfo> $crows
     * @param bool $separateColors
     * @return list<array{CommentInfo,int,string}> */
    static function group_by_identity($crows, Contact $viewer, $separateColors) {
        $known_cids = $pseudonyms = [];
        '@phan-var array<int,int> $known_cids';
        '@phan-var array<string,int> $pseudonyms';
        $result = [];
        '@phan-var list<array{CommentInfo,int,string}> $result';
        foreach ($crows as $cr) {
            $cid = 0;
            if ($viewer->can_view_comment_identity($cr->prow, $cr)) {
                $cid = $cr->contactId;
            } else if (($p = $cr->unparse_commenter_pseudonym($viewer, false))) {
                $pdn = &$pseudonyms[$p];
                $cid = $pdn = $pdn ?? -count($pseudonyms);
            }
            if ($cr->commentType & self::CT_RESPONSE) {
                if (!empty($result)) {
                    $result[count($result) - 1][2] = ";";
                }
                $connector = ";";
                $known_cids = [];
                $include = true;
                $record = false;
            } else {
                $connector = ",";
                $include = !isset($known_cids[$cid]);
                $record = true;
            }
            if ($separateColors
                && ($tags = $cr->viewable_tags($viewer))
                && $cr->conf->tags()->color_classes($tags)) {
                $include = true;
                $record = false;
            }
            if ($include) {
                $result[] = [$cr, 1, $connector];
                if ($record) {
                    $known_cids[$cid] = count($result) - 1;
                }
            } else {
                ++$result[$known_cids[$cid]][1];
            }
        }
        if (!empty($result)) {
            $result[count($result) - 1][2] = "";
        }
        return $result;
    }

    /** @param bool $idable
     * @return ?string */
    function unparse_commenter_pseudonym(ContactPermissions $viewer, $idable) {
        if (($this->commentType & self::CTM_BYAUTHOR) !== 0
            && (!$idable || $viewer->can_view_authors($this->prow))) {
            return "Author";
        }
        $shepherd = ($this->commentType & self::CT_BYSHEPHERD) !== 0
            && $this->contactId === $this->prow->shepherdContactId
            && (!$idable || $viewer->can_view_shepherd($this->prow));
        if ($shepherd
            && ($this->commentType & self::CTM_VIS) === self::CTVIS_AUTHOR) {
            return Ftext::as(0, $this->conf->_("<0>Shepherd"));
        }
        // A review pseudonym ("Reviewer A") shown next to a revealed author
        // name would deanonymize a blind review, so offer it only when the
        // identity is not already being shown ($idable false) or the viewer
        // may view that review's identity anyway.
        if (($rrow = $this->prow->review_by_user($this->contactId))
            && (!$idable || $viewer->can_view_review_identity($this->prow, $rrow))) {
            if ($rrow->reviewOrdinal
                && $viewer->can_view_review_assignment($this->prow, $rrow)) {
                return "Reviewer " . unparse_latin_ordinal($rrow->reviewOrdinal);
            } else if ($rrow->reviewType === REVIEW_META) {
                return "Metareviewer";
            }
        }
        if ($shepherd) {
            return Ftext::as(0, $this->conf->_("<0>Shepherd"));
        }
        if (($this->commentType & self::CT_BYADMINISTRATOR) !== 0) {
            return "Administrator";
        }
        return null;
    }

    /** @return bool */
    private function commenter_may_be_pseudonymous() {
        if (($this->commentType & self::CTM_VIS) < self::CTVIS_PCONLY) {
            return false;
        } else if (($this->commentType & self::CTM_BYAUTHOR) !== 0) {
            // blind to at least some potential viewers
            return $this->prow->blindness_state(false) >= 0;
        } else if (($this->commentType & self::CTM_VIS) === self::CTVIS_AUTHOR) {
            return !$this->prow->author_user()->can_view_comment_identity($this->prow, $this);
        }
        return false;
    }

    /** @return string */
    function unparse_commenter_html(Contact $viewer) {
        if ($viewer->can_view_comment_identity($this->prow, $this)) {
            $n = Text::nameo_h($this->commenter(), NAME_P|NAME_I);
        } else {
            $n = $this->unparse_commenter_pseudonym($viewer, false) ?? "anonymous";
        }
        if (($this->commentType & self::CT_RESPONSE) !== 0) {
            $n = "<i>" . $this->unparse_response_text() . "</i>"
                . ($n === "Author" ? "" : " ({$n})");
        } else if ($this->contactId === $viewer->contactId) {
            $n = "<span class=\"my-mention\" title=\"This is you\">{$n}</span>";
        }
        return $n;
    }

    /** @return string */
    function unparse_commenter_text(ContactPermissions $viewer) {
        if ($viewer->can_view_comment_identity($this->prow, $this)) {
            $n = Text::nameo($this->commenter(), NAME_P|NAME_I);
        } else {
            $n = $this->unparse_commenter_pseudonym($viewer, false) ?? "anonymous";
        }
        if (($this->commentType & self::CT_RESPONSE) !== 0) {
            $n = $this->unparse_response_text()
                . ($n === "Author" ? "" : " ({$n})");
        }
        return $n;
    }

    /** @return string */
    function all_tags_text() {
        $t = $this->commentTags ?? "";
        if ($this->commentRound !== 0) {
            if (($rrd = $this->conf->response_round_by_id($this->commentRound))) {
                $rname = $rrd->tag_name();
                $t = "{$t} response#0 {$rname}#0";
            } else {
                $t = "{$t} response#0";
            }
        }
        return $t;
    }

    /** @return ?string */
    function searchable_tags(ContactPermissions $viewer) {
        if (($tags = $this->all_tags_text()) !== ""
            && $viewer->can_view_comment_tags($this->prow, $this)) {
            return $this->conf->tags()->censor(TagMap::CENSOR_SEARCH, $tags, $viewer, $this->prow);
        }
        return null;
    }

    /** @return ?string */
    function viewable_tags(ContactPermissions $viewer) {
        if (($tags = $this->all_tags_text()) !== ""
            && $viewer->can_view_comment_tags($this->prow, $this)) {
            return $this->conf->tags()->censor(TagMap::CENSOR_VIEW, $tags, $viewer, $this->prow);
        }
        return null;
    }

    /** @return ?string */
    function viewable_nonresponse_tags(ContactPermissions $viewer) {
        if ($this->commentTags
            && $viewer->can_view_comment_tags($this->prow, $this)) {
            return $this->conf->tags()->censor(TagMap::CENSOR_VIEW, $this->commentTags, $viewer, $this->prow);
        }
        return null;
    }

    /** @param string $tag
     * @return bool */
    function has_tag($tag) {
        return ($tags = $this->all_tags_text()) !== ""
            && stripos($tags, " {$tag}#") !== false;
    }

    /** @return bool */
    function has_attachments() {
        if ($this->_old_docs !== null) {
            return !$this->attachments()->is_empty();
        }
        return ($this->commentType & self::CT_HASDOC) !== 0;
    }

    /** @return bool */
    function has_viewable_attachments(Contact $viewer) {
        // Assumes $viewer->can_view_comment($this).
        return $this->has_attachments()
            && $viewer->scope_allows(TokenScope::S_DOC_READ, $this->prow)
            && (($this->commentType & self::CTM_BYAUTHOR) === 0
                || $viewer->can_view_pdf($this->prow));
    }

    /** @return DocumentInfoSet */
    function attachments() {
        // `_docs` holds the staged set when a change is registered (so the
        // comment reads as its unsaved version, mirroring `_old_prop`),
        // otherwise it lazily caches the saved documents
        if ($this->_docs === null) {
            if (($this->commentType & self::CT_HASDOC) !== 0) {
                $this->_docs = $this->prow->linked_documents($this->commentId, DTYPE_COMMENT, $this);
            } else {
                $this->_docs = new DocumentInfoSet;
            }
        }
        return $this->_docs;
    }

    /** @return list<int> */
    function attachment_ids() {
        return $this->attachments()->document_ids();
    }

    /** Register a change to this comment's attachments. The new documents
     * replace the current ones; thereafter `attachments()` reflects them and
     * `save` rewrites the document links.
     * @param list<DocumentInfo> $docs */
    function set_attachments($docs) {
        // base = the saved attachment set, not any prior staged override
        $base = $this->_old_docs ?? $this->attachments();
        $new_ids = [];
        foreach ($docs as $doc) {
            $new_ids[] = $doc->paperStorageId;
        }
        // reflect the presence of attachments in the comment type
        $this->set_prop("commentType",
            ($this->commentType & ~self::CT_HASDOC)
            | (empty($docs) ? 0 : self::CT_HASDOC));
        if ($base->document_ids() !== $new_ids) {
            $this->_old_docs = $base;
            $dset = new DocumentInfoSet;
            foreach ($docs as $doc) {
                $dset->add($doc->with_owner($this));
            }
            $this->_docs = $dset;
        } else {
            // no net change: drop any staged override and reload the saved set
            $this->_old_docs = $this->_docs = null;
        }
    }

    /** @return bool */
    function docs_changed() {
        return $this->_old_docs !== null;
    }

    /** @param bool $editable
     * @return list<object> */
    function attachments_json($editable = false) {
        $docs = [];
        foreach ($this->attachments() as $doc) {
            $docj = $doc->unparse_json();
            if ($editable) {
                $docj->docid = $doc->paperStorageId;
            }
            $docs[] = $docj;
        }
        return $docs;
    }

    const UNPARSE_NO_CONTENT = 1;
    const UNPARSE_HARD_LIMIT = 2;
    /** @param int $flags
     * @return ?object */
    function unparse_json(Contact $viewer, $flags = 0) {
        if ($this->commentId !== 0
            && !$viewer->can_view_comment($this->prow, $this, true)) {
            return null;
        }

        $editable = $viewer->can_edit_comment($this->prow, $this);
        if ($this->commentId === 0 && !$editable) {
            return null;
        }

        $cj = ["object" => "comment", "pid" => $this->prow->paperId];
        if ($this->commentId !== 0) {
            $cj["cid"] = $this->commentId;
            if (($o = $this->unparse_ordinal()) !== null) {
                $cj["ordinal"] = $o;
            }
        } else {
            // placeholder for new comment
            $cj["is_new"] = true;
        }

        // editability
        if ($editable) {
            $cj["editable"] = true;
            if ($viewer->is_my_comment($this->prow, $this)) {
                $cj["viewer_owned"] = true;
            }
        }

        // visibility, topic
        if ($this->commentId !== 0) {
            $cj["visibility"] = self::$visibility_map[$this->commentType & self::CTM_VIS];
            if (($this->commentType & self::CTM_TOPIC) === self::CT_TOPIC_PAPER) {
                $cj["topic"] = "paper";
            } else if (($this->commentType & self::CTM_TOPIC) === self::CT_TOPIC_DECISION) {
                $cj["topic"] = "dec";
            } else {
                $cj["topic"] = "rev";
            }
        }

        // blindness, draftness, authorness, format
        if (($this->commentType & self::CT_BLIND) !== 0) {
            $cj["blind"] = true;
        }
        if (($this->commentType & self::CT_DRAFT) !== 0) {
            $cj["draft"] = true;
            if (!$this->prow->has_author($viewer)) {
                $cj["collapsed"] = true;
            }
        }
        if (($this->commentType & self::CT_RESPONSE) !== 0) {
            $rrd = $this->response_round();
            $cj["response"] = $rrd->name;
            if ($this->prow->timeSubmitted <= 0
                || !$rrd->can_author_respond($this->prow, true)) {
                $cj["author_editable"] = false;
            }
        } else if (($this->commentType & self::CTM_BYAUTHOR) !== 0) {
            $cj["by_author"] = true;
        } else if (($this->commentType & self::CT_BYSHEPHERD) !== 0) {
            $cj["by_shepherd"] = true;
        }
        if (($fmt = $this->commentFormat ?? $this->conf->default_format)) {
            $cj["format"] = $fmt;
        }

        // exit now if new-comment skeleton
        if ($this->commentId === 0) {
            if (($token = $viewer->active_review_token_for($this->prow))) {
                $cj["review_token"] = encode_token($token);
            }
            return (object) $cj;
        }

        // otherwise, viewable comment
        // tags
        if (($tags = $this->viewable_tags($viewer))) {
            $cj["tags"] = Tagger::split($tags);
            if (($cc = $this->conf->tags()->color_classes($tags))) {
                $cj["color_classes"] = $cc;
            }
        }

        // identity and time
        $idable = $viewer->can_view_comment_identity($this->prow, $this);
        $idable_override = $idable
            || (($this->commentType & self::CTM_BYAUTHOR) !== 0
                && $viewer->allow_view_authors($this->prow));
        if ($idable || $idable_override) {
            $cuser = $this->commenter();
            if (($this->commentType & self::CTM_BYAUTHOR) === 0
                && $viewer->can_view_user_tags()) {
                $cj["author"] = $viewer->reviewer_html_for($cuser);
            } else {
                $cj["author"] = Text::nameo_h($cuser, NAME_P);
            }
            if (!$cuser->is_anonymous_user()) {
                $cj["author_email"] = $cuser->email;
            } else if ($viewer->review_tokens()
                       && ($rrows = $this->prow->reviews_by_user(-1, $viewer->review_tokens()))) {
                $cj["review_token"] = encode_token($rrows[0]->reviewToken);
            }
            if (!$idable) {
                $cj["author_hidden"] = true;
            }
        }
        if (($p = $this->unparse_commenter_pseudonym($viewer, $idable))) {
            $cj["author_pseudonym"] = $p;
        }
        if ($idable && $this->commenter_may_be_pseudonymous()) {
            $cj["author_pseudonymous"] = true;
        }
        if ($this->timeModified > 0) {
            if ($idable_override) {
                $cj["modified_at"] = $this->timeModified;
            } else {
                $cj["modified_at"] = $this->conf->obscure_time($this->timeModified);
                $cj["modified_at_obscured"] = true;
            }
            $cj["modified_at_text"] = $this->conf->unparse_time_point($cj["modified_at"]);
        }

        // content
        if (($flags & self::UNPARSE_NO_CONTENT) !== 0) {
            // do not include content
        } else if ($viewer->can_view_comment_content($this->prow, $this)) {
            $ctext = $this->content($viewer);
            if (($rrd = $this->response_round())
                && $rrd->wordlimit > 0) {
                $truncation = Text::apply_wordlimit($ctext, $rrd->wordlimit, $rrd->hard_wordlimit, ($flags & self::UNPARSE_HARD_LIMIT) !== 0);
                $cj["text"] = $truncation->truncation ?? $ctext;
                $cj["word_count"] = $truncation->word_count;
                if ($truncation->overlong) {
                    $cj["overlong"] = ["text" => true];
                }
                if ($truncation->truncation !== null) {
                    $cj["truncated"] = ["text" => $truncation->truncation_band];
                }
            } else {
                $cj["text"] = $ctext;
            }
            if ($this->has_viewable_attachments($viewer)) {
                $cj["docs"] = $this->attachments_json($cj["editable"] ?? false);
            }
            if (($mentions = $this->data("mentions"))
                && ($my_mentions = $this->make_my_mentions($viewer, $mentions))) {
                $cj["my_mentions"] = $my_mentions;
            }
        } else if ($this->is_response() && $viewer->is_admin($this->prow)) {
            $cj["word_count"] = count_words($this->raw_content());
        }

        return (object) $cj;
    }

    /** @param int $flags
     * @return string */
    function unparse_text(ContactPermissions $viewer, $flags = 0) {
        if (($rrd = $this->response_round())) {
            $x = $rrd->unnamed ? "Response" : "{$rrd->name} Response";
        } else {
            $ordinal = $this->unparse_ordinal();
            $x = "Comment" . ($ordinal ? " @{$ordinal}" : "");
        }
        $idable = $viewer->can_view_comment_identity($this->prow, $this);
        $p = $this->unparse_commenter_pseudonym($viewer, $idable);
        if ($idable) {
            $n = Text::nameo($this->commenter(), NAME_EB);
            $np = $this->commenter_may_be_pseudonymous();
            if ($p && $np) {
                $x .= " by {$p} [{$n}]";
            } else if ($p) {
                $x .= " by {$n} ({$p})";
            } else if ($np) {
                $x .= " [by {$n}]";
            } else {
                $x .= " by {$n}";
            }
        } else if ($p && ($p !== "Author" || ($this->commentType & self::CT_RESPONSE) !== 0)) {
            $x .= " by {$p}";
        }
        $ctext = $this->content($viewer);
        if ($rrd && $rrd->wordlimit > 0) {
            $truncation = Text::apply_wordlimit($ctext, $rrd->wordlimit, $rrd->hard_wordlimit, ($flags & ReviewForm::UNPARSE_TRUNCATE) === 0);
            $x .= " (" . plural($truncation->word_count, "word") . ")";
            if ($truncation->truncation !== null) {
                if ($truncation->truncation_band === "hard") {
                    $ctext = rtrim($truncation->truncation) . "…\n- - - - - - - - - - - - - - Truncated for length - - - - - - - - - - - - - -\n";
                } else {
                    $ctext = rtrim($truncation->truncation) . "…\n- - - - - - - Truncated for length, more available on website - - - - - - -\n";
                }
            }
        }
        $x .= "\n" . str_repeat("-", 75) . "\n";
        $flowed = ($flags & ReviewForm::UNPARSE_FLOWED) !== 0;
        if (($flags & ReviewForm::UNPARSE_NO_TITLE) === 0) {
            $prow = $this->prow;
            $x .= prefix_word_wrap("* ", "Paper: #{$prow->paperId} {$prow->title}", 2, null, $flowed);
        }
        if (($tags = $this->viewable_nonresponse_tags($viewer))) {
            $tagger = new Tagger($viewer);
            $x .= prefix_word_wrap("* ", $tagger->unparse_hashed($tags), 2, null, $flowed);
        }
        if (($flags & ReviewForm::UNPARSE_NO_TITLE) === 0 || $tags) {
            $x .= "\n";
        }
        return rtrim($x . $ctext) . "\n";
    }

    /** @return string */
    function unparse_flow_entry(Contact $viewer) {
        // See also ReviewForm::reviewFlowEntry
        $url = $this->conf->hoturl("paper", ["p" => $this->paperId, "#" => $this->unparse_html_id()]);
        $a = '<a href="' . Ht::escape_attr($url) . '"';
        $t = "<tr class=\"pl\"><td class=\"pl_eventicon\">{$a}>"
            . Ht::img("comment48.svg", "[Comment]", ["class" => "dlimg", "width" => 24, "height" => 24])
            . "</a></td><td class=\"pl_eventid pl_rowclick\">{$a} class=\"pnum\">#{$this->paperId}</a></td><td class=\"pl_eventdesc pl_rowclick\"><small>{$a} class=\"ptitle\">"
            . htmlspecialchars(UnicodeHelper::utf8_word_abbreviate($this->prow->title, 80))
            . "</a>";
        $idable = $viewer->can_view_comment_identity($this->prow, $this);
        if ($idable || $viewer->can_view_comment_time($this->prow, $this)) {
            $time = $this->conf->unparse_time($this->timeModified);
        } else {
            $time = $this->conf->unparse_time_obscure($this->conf->obscure_time($this->timeModified));
        }
        $t .= ' <span class="barsep">·</span> ' . $time;
        if ($idable) {
            $t .= ' <span class="barsep">·</span> <span class="hint">comment by</span> ' . $viewer->reviewer_html_for($this->contactId);
        }
        return $t . "</small><br>"
            . htmlspecialchars(UnicodeHelper::utf8_word_abbreviate($this->content($viewer, 600), 300))
            . "</td></tr>";
    }


    /** @internal */
    function save_ordinal() {
        $okey = $this->commentType >= self::CTVIS_AUTHOR ? "authorOrdinal" : "ordinal";
        $this->conf->qe("update PaperComment, (select coalesce(max(PaperComment.{$okey}),0) maxOrdinal
    from Paper
    left join PaperComment on (PaperComment.paperId=Paper.paperId)
    where Paper.paperId={$this->paperId}
    group by Paper.paperId) t
set {$okey}=(t.maxOrdinal+1) where paperId={$this->paperId} and commentId={$this->commentId} and {$okey}=0");
        $this->$okey = $this->conf->fetch_ivalue("select {$okey} from PaperComment where paperId={$this->paperId} and commentId={$this->commentId}");
    }

    /** @param array $req
     * @return int */
    function requested_type($req) {
        $ctype = $this->commentType;
        if (($ctype & self::CT_RESPONSE) !== 0) {
            if ($req["submit"] ?? null) {
                $ctype &= ~self::CT_DRAFT;
            } else {
                $ctype |= self::CT_DRAFT;
            }
        }
        if ($req["blind"] ?? null) {
            $ctype |= self::CT_BLIND;
        } else {
            $ctype &= ~self::CT_BLIND;
        }
        if (($x = self::$topic_revmap[$req["topic"] ?? ""] ?? null) !== null) {
            $ctype = ($ctype & ~self::CTM_TOPIC) | $x;
        }
        if (($x = self::$visibility_revmap[$req["visibility"] ?? ""] ?? null) !== null) {
            $ctype = ($ctype & ~self::CTM_VIS) | $x;
        }
        return $this->fix_type($ctype);
    }

    /** @return string
     * @internal */
    function logid() {
        if (($this->commentType & self::CT_RESPONSE) !== 0) {
            $s = "Response {$this->commentId}";
            $rrd = $this->response_round();
            if (!$rrd->unnamed) {
                $s .= " ({$rrd->name})";
            }
        } else {
            $s = "Comment {$this->commentId}";
            if (($this->commentType & self::CT_TOPIC_PAPER) !== 0) {
                $s .= " on submission thread";
            } else if (($this->commentType & self::CT_TOPIC_DECISION) !== 0) {
                $s .= " on decision thread";
            }
        }
        return $s;
    }

    /** @param string $prop
     * @param mixed $v */
    function set_prop($prop, $v) {
        if ($this->$prop === $v) {
            return;
        }
        if ($this->_old_prop === null) {
            $this->_old_prop = [];
        }
        if (!array_key_exists($prop, $this->_old_prop)) {
            $this->_old_prop[$prop] = $this->$prop;
        } else if ($this->_old_prop[$prop] === $v) {
            unset($this->_old_prop[$prop]);
        }
        $this->$prop = $v;
    }

    /** @param string $key */
    function set_data_prop($key, $value) {
        $this->make_data();
        if ($value === null) {
            unset($this->_jdata->$key);
        } else if ($key === "mentions") {
            $this->_jdata->mentions = [];
            foreach ($value as $mn) {
                $this->_jdata->mentions[] = is_object($mn) ? $mn->jsonSerialize() : $mn;
            }
        } else {
            $this->_jdata->$key = $value;
        }
        $s = json_encode_db($this->_jdata);
        $this->set_prop("commentData", $s === "{}" ? null : $s);
    }

    /** @param string $prop
     * @return mixed */
    function base_prop($prop) {
        if ($this->_old_prop !== null
            && array_key_exists($prop, $this->_old_prop)) {
            return $this->_old_prop[$prop];
        }
        return $this->$prop;
    }

    /** @param ?string $prop
     * @return bool */
    function prop_changed($prop = null) {
        return !empty($this->_old_prop)
            && (!$prop || array_key_exists($prop, $this->_old_prop));
    }

    /** Mark this comment clean after its staged changes have been persisted.
     * `_docs` keeps the now-saved attachment set. */
    function commit_prop() {
        $this->_old_prop = $this->_old_docs = null;
    }

    function abort_prop() {
        foreach ($this->_old_prop ?? [] as $prop => $v) {
            $this->$prop = $v;
        }
        $this->_docs = $this->_old_docs;
        $this->_old_prop = $this->_old_docs = $this->_jdata = null;
    }

    /** Persist this comment's registered property and attachment changes to the
     * database and assign its ordinal. Does not write the activity log (that is
     * CommentStatus's job, which owns the change list), check permissions,
     * recompute automatic tags, or send notifications.
     * @return bool */
    function save() {
        $docs_differ = $this->docs_changed();
        if (empty($this->_old_prop) && !$docs_differ) {
            return true;
        }

        $this->set_prop("timeModified", Conf::$now);
        $inserting = !$this->commentId;
        $is_response = $this->is_response();
        if ($inserting) {
            $q = "insert into PaperComment ("
                . join(", ", array_keys($this->_old_prop))
                . ") select "
                . join(", ", array_fill(0, count($this->_old_prop), "?"));
            if ($is_response) {
                // make sure there is exactly one response
                $q .= " from dual where not exists (select * from PaperComment where paperId={$this->paperId} and (commentType&" . self::CT_RESPONSE . ")!=0 and commentRound={$this->commentRound})";
            }
        } else {
            $q = "update PaperComment set "
                . join("=?, ", array_keys($this->_old_prop))
                . "=? where paperId={$this->paperId} and commentId={$this->commentId}";
        }

        $qv = [];
        foreach ($this->_old_prop as $prop => $v) {
            $qv[] = $this->$prop;
        }
        $result = $this->conf->qe_apply($q, $qv);
        if (Dbl::is_error($result)) {
            return false;
        } else if ($inserting) {
            if ($result->affected_rows === 0) { // concurrent response insertion
                return false;
            }
            $this->commentId = (int) $result->insert_id;
        }

        // ordinal
        if ($this->ordinal_missing()) {
            $this->save_ordinal();
        }

        // document links
        if ($docs_differ) {
            $old_docids = $this->_old_docs->document_ids();
            $docs = $this->attachments()->as_list();
            if ($old_docids) {
                $this->conf->qe("delete from DocumentLink where paperId=? and linkId=? and linkType=?", $this->paperId, $this->commentId, DTYPE_COMMENT);
            }
            $update_dids = [];
            $need_mark = !!$old_docids;
            if ($docs) {
                $qv = [];
                foreach ($docs as $i => $doc) {
                    $qv[] = [$this->paperId, $this->commentId, DTYPE_COMMENT, $i, $doc->paperStorageId];
                    // in case we're linking an inactive document
                    $need_mark = $need_mark || $doc->inactive;
                    if (!in_array($doc->paperStorageId, $old_docids)) {
                        $update_dids[] = $doc->paperStorageId;
                    }
                }
                $this->conf->qe("insert into DocumentLink (paperId,linkId,linkType,linkIndex,documentId) values ?v", $qv);
            }
            if ($need_mark) {
                $this->prow->mark_inactive_linked_documents();
            }
            $this->prow->invalidate_linked_documents();
            if (!empty($update_dids)) {
                $this->conf->qe("update PaperStorage set timeReferenced=? where paperId=? and paperStorageId?a", Conf::$now, $this->prow->paperId, $update_dids);
            }
        }

        return true;
    }

    /** Delete this comment from the database and write the activity log. Does
     * not check permissions, recompute automatic tags, or send notifications.
     * The comment may have staged changes.
     * @return bool */
    function delete(Contact $acting_user) {
        if (!$this->commentId) {
            return false;
        }
        $result = $this->conf->qe("delete from PaperComment where paperId=? and commentId=?", $this->paperId, $this->commentId);
        if (Dbl::is_error($result)) {
            return false;
        }

        // log
        $acting_user->log_activity_for($this->contactId ? : $acting_user->contactId,
            $this->logid() . " deleted",
            $this->paperId);

        // document links
        if ($this->has_attachments() || $this->_old_docs !== null) {
            $this->conf->qe("delete from DocumentLink where paperId=? and linkId=? and linkType=?", $this->paperId, $this->commentId, DTYPE_COMMENT);
            $this->prow->mark_inactive_linked_documents();
            $this->prow->invalidate_linked_documents();
        }

        $this->mark_deleted();
        return true;
    }

    /** Reset this comment's in-memory state after a committed deletion.
     * @internal */
    function mark_deleted() {
        $this->commentId = 0;
        $this->comment = "";
        $this->commentTags = $this->commentData = $this->commentOverflow = $this->_jdata = null;
        $this->_old_docs = $this->_docs = null;
    }

    /** @param Contact $user
     * @param 1|2|4 $types
     * @return NotificationInfo */
    private function notification($user, $types) {
        foreach ($this->notifications as $n) {
            if ($n->user->contactId === $user->contactId) {
                $n->flags |= $types;
                return $n;
            }
        }
        $this->notifications[] = $n = new NotificationInfo($user, $types);
        return $n;
    }

    /** @param Contact $user
     * @param PaperInfo $prow
     * @param string $text
     * @param int $ctype
     * @return list<MentionPhrase> */
    static function parse_mentions($user, $prow, $text, $ctype) {
        if (strpos($text, "@") === false) {
            return [];
        }
        $mlister = new MentionLister($user, $prow, $ctype & self::CTM_VIS, MentionLister::FOR_PARSE);
        return MentionParser::parse($text, ...$mlister->list_values());
    }

    /** @param Contact $user
     * @param list<MentionPhrase> $mentions
     * @internal */
    function inform_mentions($user, $mentions) {
        foreach ($mentions as $mxm) {
            $this->conf->prefetch_user_by_id($mxm->user->contactId);
        }
        foreach ($mentions as $mxm) {
            $mentionee = $mxm->user($this->conf, USER_SLICE);
            if (!$mentionee) {
                continue;
            }
            $notification = $this->notification($mentionee, NotificationInfo::MENTION);
            if ($notification->is(NotificationInfo::ATTEMPTED)
                || $mentionee->is_dormant()) {
                continue;
            }
            $notification->flags |= NotificationInfo::ATTEMPTED;
            if (!$mxm->named()) {
                $n = substr($this->raw_content(), $mxm->pos1 + 1, $mxm->pos2 - $mxm->pos1 - 1);
                $notification->text = $n;
            }
            if (!$mentionee->can_view_comment($this->prow, $this)) {
                if (!$mxm->is_notification_viewable($user, $this)) {
                    $notification->flags |= NotificationInfo::PRETEND_SENT;
                    if ($this->content_censored($mentionee)) {
                        $notification->flags |= NotificationInfo::CENSORED;
                    }
                }
                continue;
            }
            $this->_recently_censored = 0;
            HotCRPMailer::send_to($mentionee, "@mentionnotify", [
                "prow" => $this->prow,
                "comment_row" => $this
            ]);
            $notification->flags |= NotificationInfo::SENT;
            if ($this->_recently_censored !== 0) {
                $notification->flags |= NotificationInfo::CENSORED;
            }
        }
    }

    /** @return list<Contact> */
    function followers() {
        $ctype = $this->commentType;
        $nocheck = false;
        if (($ctype & self::CT_DRAFT) !== 0) {
            $cids = [];
            if (($ctype & self::CTM_BYAUTHOR) !== 0) {
                foreach ($this->prow->contact_list() as $u) {
                    $cids[] = $u->contactId;
                }
            } else {
                $cids[] = $this->contactId;
            }
            $us = $this->prow->generic_followers($cids, "false");
        } else if (($ctype & self::CTM_VIS) === self::CTVIS_ADMINONLY) {
            $us = $this->prow->administrators();
            $nocheck = true;
        } else {
            $us = $this->prow->review_followers($ctype);
        }
        for ($i = 0; $i !== count($us); ) {
            if ($us[$i]->can_view_comment($this->prow, $this)
                && ($nocheck || $us[$i]->following_reviews($this->prow, $ctype))) {
                ++$i;
            } else {
                array_splice($us, $i, 1);
            }
        }
        return $us;
    }

    /** @param ?Contact $user */
    function notify($user) {
        $ctype = $this->commentType;
        $is_response = $this->is_response();
        if ($is_response && ($ctype & self::CT_DRAFT) !== 0) {
            $tmpl = "@responsedraftnotify";
        } else if ($is_response) {
            $tmpl = "@responsenotify";
        } else if (($ctype & self::CTM_VIS) === self::CTVIS_ADMINONLY) {
            $tmpl = "@admincommentnotify";
        } else {
            $tmpl = "@commentnotify";
        }
        $info = [
            "prow" => $this->prow,
            "comment_row" => $this,
            "combination_type" => HotCRPMailer::COMBINE_PAPER
        ];
        $preps = [];
        foreach ($this->followers() as $minic) {
            if ($user && $minic->contactId === $user->contactId) {
                continue;
            }
            $is_author = $this->prow->has_author($minic);
            $notification = $this->notification($minic, $is_author ? NotificationInfo::CONTACT : NotificationInfo::FOLLOW);
            if ($notification->is(NotificationInfo::ATTEMPTED)) {
                continue;
            }
            $notification->flags |= NotificationInfo::ATTEMPTED;
            // prepare mail
            $this->_recently_censored = 0;
            if (($p = HotCRPMailer::prepare_to($minic, $tmpl, $info))) {
                $preps[] = $p;
                $notification->flags |= NotificationInfo::SENT;
                if ($this->_recently_censored !== 0) {
                    $notification->flags |= NotificationInfo::CENSORED;
                }
            }
        }
        HotCRPMailer::send_combined_preparations($preps);
    }
}
