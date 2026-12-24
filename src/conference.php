<?php
// conference.php -- HotCRP central class representing a conference
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class Conf {
    /** @var ?mysqli
     * @readonly */
    public $dblink;
    /** @var string
     * @readonly */
    public $dbname;
    /** @var ?Dbl_ConnectionParams
     * The parameters used to connect to `dblink`, or to try to; null if the
     * options don't specify a database.
     * @readonly */
    public $dbparams;
    /** @var string
     * @readonly */
    public $confid;
    /** @var ?string
     * @readonly */
    public $session_key;

    /** @var array<string,int> */
    public $settings;
    /** @var array<string,?string> */
    private $settingTexts;
    /** @var int */
    public $sversion;
    /** @var array<string,mixed> */
    public $opt;
    /** @var array<string,mixed> */
    public $opt_override;
    /** @var string */
    public $lang = "en";
    /** @var ?int */
    private $_opt_timestamp;
    /** @var bool */
    private $_setting_lock = false;

    /** @var string
     * @readonly */
    public $short_name;
    /** @var string
     * @readonly */
    public $long_name;
    /** @var int
     * @readonly */
    public $default_format;
    /** @var string
     * @readonly */
    public $download_prefix;
    /** @var int */
    private $_permbits;
    const PB_ALL_PDF_VIEWABLE = 0x1;
    const PB_SOME_INCOMPLETE_VIEWABLE = 0x2;
    const PB_ALL_INCOMPLETE_VIEWABLE = 0x4;
    const PB_REVIEW_OPEN = 0x8;
    const PBM_TIME = 0xF;
    const PB_DISABLE_NON_PC = 0x10;
    const PB_REVIEW_SELF_ASSIGN = 0x20;
    const PB_VIEW_CONFLICTED_TAGS = 0x40;
    const PB_HAS_AUTOMATIC_TAGS = 0x80;
    const PB_UPDATING_AUTOMATIC_TAGS = 0x100;
    const PB_HAS_COMPLEX_DECISION = 0x200;
    const PB_HIDE_CONFLICT_SUB = 0x400;
    const PB_EDIT_REVPREF = 0x800;

    /** Lifetime of a stored `smsg` (in Settings or the session), seconds.
     * These messages bridge a redirect, so are normally claimed within a
     * second or two. */
    const SMSG_LIFETIME = 120;

    /** @var ?SearchTerm
     * @readonly */
    public $_au_seerev;
    /** @var ?SearchTerm
     * @readonly */
    public $_au_seedec;
    /** @var int
     * @readonly */
    public $ext_subreviews;
    /** @var int
     * @readonly */
    public $any_response_open;
    /** @var bool */
    public $sort_by_last;
    /** @var array{string,string,string,string} */
    public $snouns;
    /** @var ?string */
    private $_site_locks;
    /** @var PaperOptionList */
    private $_paper_opts;

    /** @var bool */
    public $_header_printed = false;
    /** @var ?list<array{string,int}> */
    private $_save_msgs = [];
    /** @var bool */
    private $_mx_auto = false;
    /** @var int */
    private $_save_logs_depth = 0;
    /** @var ?array<string,list<int>> */
    private $_save_logs;
    /** @var string */
    private $_assets_url = "";
    /** @var ?string */
    private $_script_assets_url;
    /** @var bool */
    private $_script_assets_site;

    /** @var ?Collator */
    private $_collator;
    /** @var ?Collator */
    private $_pcollator;
    /** @var ?SubmissionRound */
    private $_main_sub_round;
    /** @var ?list<SubmissionRound> */
    private $_sub_rounds;
    /** @var list<string> */
    private $rounds;
    /** @var ?array<int,string> */
    private $_defined_rounds;
    private $_round_settings;
    /** @var ?list<ResponseRound> */
    private $_resp_rounds;
    /** @var ?list<Track> */
    private $_tracks;
    /** @var ?list<string> */
    private $_track_tags;
    /** @var int */
    private $_track_sensitivity = 0;
    /** @var ?array<string,string> */
    private $_xtracks;
    /** @var ?TagMap */
    private $_tag_map;
    /** @var ?DecisionSet */
    private $_decision_set;
    /** @var DecisionInfo
     * @readonly */
    public $unspecified_decision;
    /** @var ?TopicSet */
    private $_topic_set;
    /** @var ?Conflict */
    private $_conflict_set;
    /** @var ?array<int,?Contact> */
    private $_user_cache;
    /** @var ?list<int|string> */
    private $_user_cache_missing;
    /** @var ?array<string,Contact> */
    private $_user_email_cache;
    /** @var ?array<int,int|list<int>> */
    private $_linked_user_cache;
    /** @var int */
    private $_slice = Contact::SLICE_MINIMAL;
    /** @var ?ContactSet */
    private $_pc_set;
    /** @var ?array<int,Contact> */
    private $_pc_members_cache;
    /** @var ?array<int,Contact> */
    private $_listed_pc_members_cache;
    /** @var ?array<string,string> */
    private $_pc_tags_cache;
    /** @var ?array<int|string,Contact> */
    private $_cdb_user_cache;
    /** @var ?list<int|string> */
    private $_cdb_user_cache_missing;
    /** @var ?Contact */
    private $_root_user;
    /** @var ?Author */
    private $_site_contact;
    /** @var ?ContactPermissions */
    private $_viewer;
    /** @var ?ReviewForm */
    private $_review_form;
    /** @var ?AbbreviationMatcher<PaperOption|ReviewField|NamedFormula> */
    private $_abbrev_matcher;
    /** @var bool */
    private $_date_format_initialized = false;
    /** @var ?DateTimeZone */
    private $_dtz;
    /** @var array<int,FormatSpec> */
    private $_formatspec_cache = [];
    /** @var false|null|Docstore */
    private $_docstore = false;
    /** @var array<string,object> */
    private $_named_searches;
    /** @var array<int,NamedFormula> */
    private $_defined_formulas;
    private $_emoji_codes;
    /** @var ?list<S3Client> */
    private $_s3_clients;
    /** @var ?Fmt */
    private $_fmt;
    /** @var ?list<string> */
    private $_fmt_override_names;
    /** @var ?array<int,TextFormat> */
    private $_format_info;
    /** @var ?DatabaseIDRandomizer */
    private $_id_randomizer;
    /** @var ?array<string,object> */
    private $_shutdown_functions;

    /** @var ?array<string,list<object>> */
    private $_xtbuild_map;
    /** @var ?list<object> */
    private $_xtbuild_factories;

    /** @var ?array<string,list<object>> */
    private $_search_keyword_base;
    /** @var ?list<object> */
    private $_search_keyword_factories;
    /** @var ?array<string,list<object>> */
    private $_formula_function_base;
    /** @var ?list<object> */
    private $_formula_function_factories;
    /** @var ?array<string,list<object>> */
    private $_assignment_parsers;
    /** @var ?array<string,list<object>> */
    private $_api_map;
    /** @var ?array<string,list<object>> */
    private $_api_x_map;
    /** @var ?array<string,list<object>> */
    private $_paper_column_map;
    /** @var ?list<object> */
    private $_paper_column_factories;
    /** @var ?array<string,object> */
    private $_option_type_map;
    /** @var ?array<string,object> */
    private $_rfield_type_map;
    /** @var ?list<object> */
    private $_token_factories;
    /** @var ?array<int,object> */
    private $_token_types;
    /** @var ?array<string,object> */
    public $_oauth_providers; // maintained externally
    /** @var ?array<string,FileFilter> */
    public $_file_filters; // maintained externally
    /** @var ?SettingInfoSet */
    public $_setting_info; // maintained externally
    /** @var ?array<string,list<object>> */
    private $_mail_keyword_map;
    /** @var ?list<object> */
    private $_mail_keyword_factories;
    /** @var ?array<string,list<object>> */
    private $_mail_template_map;
    /** @var ?array<string,object> */
    private $_autoassigners;
    /** @var DKIMSigner|null|false */
    private $_dkim_signer = false;
    /** @var ?ComponentSet */
    private $_page_components;
    /** @var ?array<string,PaperUserOption> */
    private $_paper_user_options;

    /** @var Conf */
    static public $main;
    /** @var int */
    static public $now;
    /** @var int|float */
    static public $unow;
    /** @var float */
    static public $blocked_time = 0.0;
    /** @var false|null|\mysqli */
    static private $_cdb = false;

    /** @var bool */
    static public $no_invalidate_caches = false;
    /** @var int */
    static public $next_xt_source_order = 0;
    static private $xt_require_resolved = [];

    const BLIND_NEVER = 0;          // these values are used in `msgs.json`
    const BLIND_OPTIONAL = 1;
    const BLIND_ALWAYS = 2;
    const BLIND_UNTILREVIEW = 3;

    const SEEDEC_REV = 1;
    const SEEDEC_NCREV = 3;

    const AUSEEREV_NO = 0;          // these values matter
    const AUSEEREV_YES = 2;
    const AUSEEREV_SEARCH = 3;

    const VIEWREV_DEFAULT = -2;
    const VIEWREV_NEVER = -1;
    const VIEWREV_AFTERREVIEW = 0;
    const VIEWREV_ALWAYS = 1;
    const VIEWREV_UNLESSINCOMPLETE = 3;
    const VIEWREV_UNLESSANYINCOMPLETE = 4;
    const VIEWREV_IFASSIGNED = 5;

    static public $review_deadlines = ["pcrev_soft", "pcrev_hard", "extrev_soft", "extrev_hard"];

    /** @param ?array<string,mixed> $options
     * @param bool $connect */
    function __construct($options, $connect) {
        global $Opt;
        $this->opt = $options ?? $Opt ?? [];
        // unpack dsn; reject contactdb database name
        $cp = Dbl::parse_connection_params($this->opt);
        if ($cp
            && ($dsn = $this->opt["contactdbDsn"] ?? null)
            && strlen($dsn) > strlen($cp->name)
            && $dsn[-strlen($cp->name) - 1] === "/"
            && substr_compare($dsn, $cp->name, -strlen($cp->name), null, true) === 0) {
            $cp = null;
        }
        // connect to database, load current settings
        if ($cp) {
            $this->dbparams = $cp;
            $this->dblink = $connect ? $this->dbparams->connect() : null;
            $this->dbname = $this->dbparams->name;
            $this->session_key = "@{$this->dbname}";
        }
        $this->confid = $this->opt["confid"] ?? $this->dbname ?? "";
        $this->opt["confid"] = $this->confid;
        $this->_paper_opts = new PaperOptionList($this);
        $this->unspecified_decision = new DecisionInfo(0, "Unspecified");
        if ($this->dblink && !Dbl::$default_dblink) {
            Dbl::set_default_dblink($this->dblink);
            Dbl::set_error_handler([$this, "query_error_handler"]);
        }
        if ($this->dblink) {
            Dbl::$landmark_sanitizer = "/\A(?:Dbl::|Conf::q|Conf::fetch|call_user_func)/";
            $this->load_settings();
        } else {
            $this->refresh_settings();
        }
    }

    /** @param null|int|float $t */
    static function set_current_time($t = null) {
        if ($t === null) {
            $t = microtime(true);
            if (self::$unow !== null) {
                $t = max($t, self::$unow);
            }
        }
        self::$unow = $t;
        $old_now = Conf::$now;
        Conf::$now = (int) $t;
        if (Conf::$main && Conf::$now !== $old_now) {
            Conf::$main->refresh_time_settings();
        }
    }

    /** @param null|int|float $advance_past */
    static function advance_current_time($advance_past = null) {
        $t = floor($advance_past ?? Conf::$unow) + 1;
        if ($t > Conf::$unow) {
            self::set_current_time($t);
        }
    }

    /** @suppress PhanAccessReadOnlyProperty */
    function close() {
        $this->call_shutdown_functions();
        $this->dblink->close();
        $this->dblink = null;
    }


    //
    // Initialization functions
    //

    function __load_settings() {
        // load settings from database
        $this->settings = [];
        $this->settingTexts = [];
        foreach ($this->opt_override ?? [] as $k => $v) {
            if ($v === null) {
                unset($this->opt[$k]);
            } else {
                $this->opt[$k] = $v;
            }
        }
        $this->opt_override = [];
        if ($this->_fmt) {
            $this->_fmt->remove_overrides();
        }
        $this->_fmt_override_names = null;

        $smsg_gc = false;
        $result = $this->q_raw("select name, value, data from Settings");
        while (($row = $result->fetch_row())) {
            if (str_starts_with($row[0], "__smsg.")
                && (int) $row[1] < Conf::$now - self::SMSG_LIFETIME) {
                $smsg_gc = true;
                continue;
            }
            $this->settings[$row[0]] = (int) $row[1];
            if ($row[2] !== null) {
                $this->settingTexts[$row[0]] = $row[2];
            }
            if (str_starts_with($row[0], "opt.")) {
                $okey = substr($row[0], 4);
                $this->opt_override[$okey] = $this->opt[$okey] ?? null;
                $this->opt[$okey] = ($row[2] === null ? (int) $row[1] : $row[2]);
            } else if (str_starts_with($row[0], "msg.")) {
                $this->_fmt_override_names = $this->_fmt_override_names ?? [];
                $this->_fmt_override_names[] = $row[0];
            }
        }
        Dbl::free($result);

        // GC unclaimed `smsg`s
        if ($smsg_gc) {
            $this->qe("delete from Settings where name>'__smsg.' and name<'__smsg/' and value<?", Conf::$now - self::SMSG_LIFETIME);
        }

        $this->sversion = $this->settings["allowPaperOption"] ?? 0;
    }

    function load_settings() {
        $this->__load_settings();
        if ($this->sversion < 337) {
            $old_nerrors = Dbl::$nerrors;
            while ((new UpdateSchema($this))->run()) {
                usleep(50000);
            }
            Dbl::$nerrors = $old_nerrors;
        }
        if ($this->sversion < 315) {
            $this->error_msg("<0>Warning: The database could not be upgraded to the current version; expect errors. A system administrator must solve this problem.");
        }

        // refresh after loading from backup
        if (isset($this->settings["frombackup"])) {
            // in current code, refresh_settings() suffices
            $this->qe_raw("delete from Settings where name='frombackup' and value=" . $this->settings["frombackup"]);
            unset($this->settings["frombackup"]);
        }

        $this->refresh_settings();

        // GC old capabilities
        if (($this->settings["__capability_gc"] ?? 0) < Conf::$now - 86400) {
            $this->clean_tokens();
        }

        // GC mcache
        if (($mcv = ($this->settings["__mcache"] ?? 0)) > 0
            && $mcv < Conf::$now - 7200) {
            $this->qe("delete from Settings where name='__mcache' and value=?", $mcv);
            unset($this->settings["__mcache"], $this->settingTexts["__mcache"]);
        }

        // might need to redo automatic tags
        if ($this->settings["__recompute_automatic_tags"] ?? 0) {
            $this->qe("delete from Settings where name='__recompute_automatic_tags' and value=?", $this->settings["__recompute_automatic_tags"]);
            unset($this->settings["__recompute_automatic_tags"], $this->settingTexts["__recompute_automatic_tags"]);
            $this->update_automatic_tags();
        }

        // apply conference actions
        if ($this->settingTexts["confactions"] ?? null) {
            ConfActions::execute_settings($this);
            unset($this->settings["confactions"], $this->settingTexts["confactions"]);
        }
    }

    /** @suppress PhanAccessReadOnlyProperty */
    function refresh_settings($skip_options = false) {
        // enforce invariants
        $this->settings["sub_blind"] = $this->settings["sub_blind"] ?? self::BLIND_ALWAYS;
        $this->settings["rev_blind"] = $this->settings["rev_blind"] ?? self::BLIND_ALWAYS;

        // permission bits
        $this->_permbits = 0;
        if (($this->settings["pcrev_any"] ?? 0) > 0) {
            $this->_permbits |= self::PB_REVIEW_SELF_ASSIGN;
        }
        if ($this->opt["disableNonPC"] ?? null) {
            $this->_permbits |= self::PB_DISABLE_NON_PC;
        }
        if (($this->settings["tag_seeall"] ?? 0) > 0) {
            $this->_permbits |= self::PB_VIEW_CONFLICTED_TAGS;
        }
        if (($this->settings["tag_vote"] ?? 0) > 0
            || ($this->settings["tag_approval"] ?? 0) > 0
            || ($this->settings["tag_autosearch"] ?? 0) > 0
            || !!$this->opt("definedTags")) {
            $this->_permbits |= self::PB_HAS_AUTOMATIC_TAGS;
        }
        if (strpos($this->settingTexts["outcome_map"] ?? "{", "{", 1) !== false) {
            $this->_permbits |= self::PB_HAS_COMPLEX_DECISION;
        }
        if (($this->settings["pc_confpdf"] ?? 0) > 1) {
            $this->_permbits |= self::PB_HIDE_CONFLICT_SUB;
        }
        if (($this->settings["pref_noedit"] ?? 0) <= 0) {
            $this->_permbits |= self::PB_EDIT_REVPREF;
        }

        // rounds
        $this->refresh_round_settings();

        // tracks settings
        $this->refresh_track_settings();

        // clear caches
        $this->_paper_opts->invalidate_options();
        $this->_review_form = null;
        $this->_main_sub_round = null;
        $this->_sub_rounds = null;
        $this->_defined_rounds = null;
        $this->_resp_rounds = null;
        $this->_formatspec_cache = [];
        $this->_abbrev_matcher = null;
        $this->_tag_map = null;
        $this->_search_keyword_base = null;
        $this->_named_searches = null;
        $this->_formula_function_base = null;
        $this->_assignment_parsers = null;
        $this->_decision_set = null;
        $this->_topic_set = null;
        $this->_conflict_set = null;
        $this->_oauth_providers = null;
        $this->_au_seerev = null;
        $this->_au_seedec = null;

        // digested settings
        $this->ext_subreviews = $this->settings["pcrev_editdelegate"] ?? 0;
        $this->_site_locks = $this->settingTexts["site_locks"] ?? null;

        // options unless known unneeded
        if (!$skip_options) {
            $this->refresh_options();
        }

        // time settings
        $this->refresh_time_settings();

        // randomizer
        if ($this->_id_randomizer) {
            $this->_id_randomizer->refresh_settings();
        }

        // parse searches last (parse may depend on other settings)
        $au_seerev = $this->settings["au_seerev"] ?? 0;
        if ($au_seerev === self::AUSEEREV_SEARCH) {
            if (($q = $this->settingTexts["au_seerev"] ?? null) !== null) {
                $srch = new PaperSearch($this->root_user(), $q);
                $this->_au_seerev = $srch->full_term();
            } else if (($tags = $this->settingTexts["tag_au_seerev"] ?? "") !== "") {
                $tsm = new TagSearchMatcher($this->root_user());
                foreach (explode(" ", $tags) as $t) {
                    if ($t !== "")
                        $tsm->add_tag($t);
                }
                $this->_au_seerev = new Tag_SearchTerm($tsm);
            }
        } else if ($au_seerev > 0) {
            $this->_au_seerev = new True_SearchTerm;
        }
        if ($this->_au_seerev instanceof False_SearchTerm) {
            $this->_au_seerev = null;
        }

        $au_seedec = $this->settings["au_seedec"] ?? 0;
        if ($au_seedec === 1 && ($q = $this->settingTexts["au_seedec"] ?? null) !== null) {
            $srch = new PaperSearch($this->root_user(), $q);
            $this->_au_seedec = $srch->full_term();
        } else if ($au_seedec > 0) {
            $this->_au_seedec = new True_SearchTerm;
        }
        if ($this->_au_seedec instanceof False_SearchTerm) {
            $this->_au_seedec = null;
        }
    }

    /** @suppress PhanAccessReadOnlyProperty */
    private function refresh_time_settings() {
        $this->_permbits = ($this->_permbits & ~self::PBM_TIME)
            | self::PB_ALL_PDF_VIEWABLE | self::PB_ALL_INCOMPLETE_VIEWABLE;
        foreach ($this->submission_round_list() as $sr) {
            if (!$sr->pdf_viewable) {
                $this->_permbits &= ~self::PB_ALL_PDF_VIEWABLE;
            }
            if ($sr->incomplete_viewable) {
                $this->_permbits |= self::PB_SOME_INCOMPLETE_VIEWABLE;
            } else {
                $this->_permbits &= ~self::PB_ALL_INCOMPLETE_VIEWABLE;
            }
        }

        $rot = $this->settings["rev_open"] ?? 0;
        if ($rot > 0 && $rot <= Conf::$now) {
            $this->_permbits |= self::PB_REVIEW_OPEN;
        }

        $this->any_response_open = 0;
        if (($this->settings["resp_active"] ?? 0) > 0) {
            foreach ($this->response_round_list() as $rrd) {
                if (!$rrd->time_allowed(true)) {
                    continue;
                } else if ($rrd->condition === null) {
                    $this->any_response_open = 2;
                    break;
                }
                $this->any_response_open = 1;
            }
        }
    }

    /** @param int $sr1
     * @param int $sr2
     * @return -1|0|1 */
    static function viewrev_compare($sr1, $sr2) {
        if ($sr1 == $sr2) {
            return 0;
        } else if ($sr1 == self::VIEWREV_ALWAYS || $sr2 == self::VIEWREV_ALWAYS) {
            return $sr1 == self::VIEWREV_ALWAYS ? 1 : -1;
        }
        return $sr1 > $sr2 ? 1 : -1;
    }

    private function refresh_round_settings() {
        $this->rounds = [""];
        if (isset($this->settingTexts["tag_rounds"])) {
            foreach (explode(" ", $this->settingTexts["tag_rounds"]) as $r) {
                if ($r !== "")
                    $this->rounds[] = $r;
            }
        }
        $this->_round_settings = null;
        if (isset($this->settingTexts["round_settings"])) {
            $this->_round_settings = json_decode($this->settingTexts["round_settings"]);
            $max_rs = [];
            foreach ($this->_round_settings as $rs) {
                if (!$rs) {
                    continue;
                }
                foreach (["viewrev", "viewrev_ext", "viewrevid", "viewrevid_ext", "viewmetarevid"] as $k) {
                    if (isset($rs->$k)
                        && self::viewrev_compare($rs->$k, $max_rs[$k] ?? -1) > 0) {
                        $max_rs[$k] = $rs->$k;
                    }
                }
            }
            $this->_round_settings["max"] = (object) $max_rs;
        }
    }

    /** @suppress PhanTypeArraySuspicious */
    private function refresh_track_settings() {
        $this->_tracks = null;
        $this->_track_tags = null;
        $this->_xtracks = null;
        $this->_track_sensitivity = 0;
        $j = $this->settingTexts["tracks"] ?? null;
        if (is_string($j)) {
            $j = json_decode($j);
        }
        if (!is_object($j)) {
            return;
        }
        $trest = new Track("");
        foreach ((array) $j as $tag => $rights) {
            if ($tag === "" || $tag === "_") {
                $tr = $trest;
            } else if (!($tr = $this->track($tag))) {
                $this->_tracks[] = $tr = new Track($tag);
                $this->_track_tags[] = $tag;
            }
            foreach ((array) $rights as $right => $p) {
                if ($p === null || $p === "") {
                    continue;
                } else if (($rightid = Track::parse_right($right)) !== null) {
                    $tr->perm[$rightid] = $p;
                    $this->_track_sensitivity |= 1 << $rightid;
                } else if ($tr->is_default) {
                    $this->_xtracks = $this->_xtracks ?? [];
                    $this->_xtracks[$right] = $p;
                }
            }
            if (!isset($rights->viewpdf) && isset($rights->view)) {
                $tr->perm[Track::VIEWPDF] = $tr->perm[Track::VIEW];
            }
        }
        if (!empty($this->_tracks) || !$trest->is_empty()) {
            $this->_tracks[] = $trest;
            $this->_track_tags = $this->_track_tags ?? [];
        }
    }

    /** @suppress PhanAccessReadOnlyProperty */
    private function refresh_options() {
        // set longName, downloadPrefix, etc.
        if (($this->opt["longName"] ?? "") === "") {
            if (($this->opt["shortName"] ?? "") === "") {
                $this->opt["shortNameDefaulted"] = true;
                $this->opt["shortName"] = $this->confid;
            }
            $this->opt["longName"] = $this->opt["shortName"];
        } else if (($this->opt["shortName"] ?? "") === "") {
            $this->opt["shortName"] = $this->opt["longName"];
        }
        if (($this->opt["downloadPrefix"] ?? "") === "") {
            $this->opt["downloadPrefix"] = $this->confid . "-";
        }
        $this->short_name = $this->opt["shortName"];
        $this->long_name = $this->opt["longName"];
        $this->lang = $this->opt["lang"] ?? "en";

        // set submission nouns
        if (isset($this->opt["submissionNouns"])
            && is_string_list($this->opt["submissionNouns"])
            && count($this->opt["submissionNouns"]) === 4) {
            $this->snouns = $this->opt["submissionNouns"];
        } else {
            $this->snouns = ["submission", "submissions", "Submission", "Submissions"];
        }

        // expand ${confid}, ${confshortname}
        foreach (["sessionName", "downloadPrefix", "conferenceSite",
                  "paperSite", "defaultPaperSite", "contactName",
                  "contactEmail", "docstore", "emailSender"] as $k) {
            if (is_string(($s = $this->opt[$k] ?? null))
                && strpos($s, "\$") !== false) {
                $this->opt[$k] = preg_replace_callback('/\$\{conf(?:id|shortname)\}|\$conf(?:id|shortname)\b/', function ($m) {
                    return strlen($m[0]) > 9 ? $this->short_name : $this->confid;
                }, $s);
            }
        }
        $this->download_prefix = $this->opt["downloadPrefix"];
        // NB only set assetUrl on global conf (see refresh_globals())

        // docstore, S3, dbNoPapers
        $this->_docstore = false;
        if (($this->opt["dbNoPapers"] ?? null)
            && !($this->opt["docstore"] ?? null)
            && !($this->opt["s3Clients"] ?? null)
            && !($this->opt["s3_bucket"] ?? null)) {
            unset($this->opt["dbNoPapers"]);
        }
        $this->_s3_clients = null;

        // defaultFormat
        $this->default_format = (int) ($this->opt["defaultFormat"] ?? 0);
        $this->_format_info = null;

        // author sharing
        if (!isset($this->opt["authorSharing"])) {
            $x = $this->opt["disableCapabilities"] ?? null;
            $this->opt["authorSharing"] = $x ? -1 : 1;
        }

        // defaultScoreSort should be long
        if (isset($this->opt["defaultScoreSort"])
            && strlen($this->opt["defaultScoreSort"]) === 1) {
            $this->opt["defaultScoreSort"] = ScoreInfo::parse_score_sort($this->opt["defaultScoreSort"]);
        }

        // emails
        if (($eol = $this->opt["postfixMailer"] ?? $this->opt["postfixEOL"] ?? false)) {
            $this->opt["postfixEOL"] = is_string($eol) ? $eol : PHP_EOL;
        }
        $this->_dkim_signer = false;

        // login type
        if (!array_key_exists("loginType", $this->opt)) {
            if ($this->opt["ldapLogin"] ?? false) {
                $this->opt["loginType"] = "ldap";
            } else if ($this->opt["httpAuthLogin"] ?? false) {
                $this->opt["loginType"] = "htauth";
            } else {
                $this->opt["loginType"] = null;
            }
        } else if (!$this->opt["loginType"]) {
            $this->opt["loginType"] = null;
        } else if (!in_array($this->opt["loginType"], ["oauth", "ldap", "htauth", "none"], true)) {
            // an unsupported login type disables direct sign-in
            if (!defined("HOTCRP_TESTHARNESS")) {
                error_log("{$this->dbname}: unsupported \$Opt[\"loginType\"], direct sign-in disabled");
            }
            $this->opt["loginType"] = "none";
        }
        if (($this->_slice & Contact::SLICEBIT_PREFERREDEMAIL) !== 0
            && $this->require_preferred_email()) {
            $this->_slice -= Contact::SLICEBIT_PREFERREDEMAIL;
        }

        // other caches
        $sort_by_last = !!($this->opt["sortByLastName"] ?? false);
        if (!$this->sort_by_last != !$sort_by_last) {
            $this->invalidate_caches("pc");
        }
        $this->sort_by_last = $sort_by_last;

        $this->_api_map = null;
        $this->_api_x_map = null;
        $this->_file_filters = null;
        $this->_paper_user_options = null;
        $this->_site_contact = null;
        $this->_date_format_initialized = false;
        $this->_dtz = null;

        if ($this === Conf::$main) {
            $this->refresh_globals();
        }
    }

    function refresh_globals() {
        $nav = Navigation::get();
        $base_path = $nav->base_path_relative ?? "";
        $this->_assets_url = $this->opt["assetsUrl"] ?? $base_path;
        if ($this->_assets_url !== "" && !str_ends_with($this->_assets_url, "/")) {
            $this->_assets_url .= "/";
        }
        $this->_script_assets_url = $this->opt["scriptAssetsUrl"] ?? $this->_assets_url;
        $this->_script_assets_site = $this->_script_assets_url === $base_path;
        Ht::$img_base = $this->_assets_url . "images/";
        // NB can't use assets_url, because cross-origin <use> fails
        Ht::$icons_url = $base_path . $this->decorate_asset_filename("images/icons.svg");

        if (isset($this->opt["timezone"])) {
            if (!date_default_timezone_set($this->opt["timezone"])) {
                $this->error_msg("<0>Timezone option ‘" . $this->opt["timezone"] . "’ is invalid; falling back to ‘America/New_York’");
                date_default_timezone_set("America/New_York");
            }
        } else if (!ini_get("date.timezone") && !getenv("TZ")) {
            date_default_timezone_set("America/New_York");
        }
    }


    /** @return Conf */
    static function set_main_instance(Conf $conf) {
        global $Conf;
        $Conf = Conf::$main = $conf;
        $conf->refresh_globals();
        return $conf;
    }

    /** @return ?ContactPermissions */
    function viewer() {
        return $this->_viewer;
    }

    function set_viewer(Contact $viewer) {
        $this->_viewer = $viewer;
        if ($this === Conf::$main) {
            /** @phan-suppress-next-line PhanAccessReadOnlyProperty */
            Contact::$main_user = $viewer;
        }
    }

    /** @return ?ContactPermissions */
    function swap_viewer(?ContactPermissions $viewer) {
        $old_viewer = $this->_viewer;
        $this->_viewer = $viewer;
        return $old_viewer;
    }


    /** @return list */
    function __save_settings() {
        assert(!$this->_setting_lock);
        $this->_setting_lock = true;
        return [$this->settings, $this->settingTexts, $this->opt, $this->opt_override];
    }

    /** @param list $p */
    function __restore_settings($p) {
        assert($this->_setting_lock);
        $this->_setting_lock = false;
        $this->settings = $p[0];
        $this->settingTexts = $p[1];
        $this->opt = $p[2];
        $this->opt_override = $p[3];
        $this->refresh_settings(false);
    }


    /** @return bool */
    function has_setting($name) {
        return isset($this->settings[$name]);
    }

    /** @param string $name
     * @return ?int */
    function setting($name) {
        return $this->settings[$name] ?? null;
    }

    /** @param string $name
     * @return ?string */
    function setting_data($name) {
        return $this->settingTexts[$name] ?? null;
    }

    /** @param string $name
     * @return mixed */
    function setting_json($name) {
        $x = $this->settingTexts[$name] ?? null;
        return $x !== null ? json_decode($x) : null;
    }

    /** @param string $name
     * @param ?int $value
     * @param null|string|array|object $data
     * @return bool */
    function change_setting($name, $value, $data = null) {
        if ($value === null && $data === null) {
            if (($change = isset($this->settings[$name]))) {
                unset($this->settings[$name], $this->settingTexts[$name]);
            }
        } else {
            $value = (int) $value;
            $dval = is_array($data) || is_object($data) ? json_encode_db($data) : $data;
            if (($change = ($this->settings[$name] ?? null) !== $value
                           || ($this->settingTexts[$name] ?? null) !== $dval)) {
                $this->settings[$name] = $value;
                $this->settingTexts[$name] = $dval;
            }
        }
        if ($change && str_starts_with($name, "opt.")) {
            $oname = substr($name, 4);
            if (!array_key_exists($oname, $this->opt_override)) {
                $this->opt_override[$oname] = $this->opt[$oname] ?? null;
            }
            if ($value === null && $data === null) {
                $this->opt[$oname] = $this->opt_override[$oname] ?? null;
            } else {
                $this->opt[$oname] = $data === null ? $value : $data;
            }
        }
        return $change;
    }

    /** @param string $name
     * @param ?int $value
     * @param null|string|array|object $data
     * @return bool */
    function save_setting($name, $value, $data = null) {
        assert(!$this->_setting_lock);
        if ($value === null && $data === null) {
            $result = $this->qe("delete from Settings where name=?", $name);
            $change = $result->affected_rows !== 0;
        } else {
            $value = (int) $value;
            $dval = is_array($data) || is_object($data) ? json_encode_db($data) : $data;
            $result = $this->qe("insert into Settings (name, value, data) values (?, ?, ?) ?U on duplicate key update value=?U(value), data=?U(data)", $name, $value, $dval);
            $change = $result->affected_rows !== 0;
        }
        // return if changed EITHER in database OR in this instance
        return $this->change_setting($name, $value, $data) || $change;
    }

    /** @param string $name
     * @param ?int $value
     * @return bool */
    function save_refresh_setting($name, $value, $data = null) {
        $change = $this->save_setting($name, $value, $data);
        if ($change) {
            $this->refresh_settings(!str_starts_with($name, "opt."));
        }
        return $change;
    }


    /** @param string $name
     * @return mixed */
    function opt($name) {
        return $this->opt[$name] ?? null;
    }

    /** @param string $name
     * @param mixed $value */
    function set_opt($name, $value) {
        global $Opt;
        $Opt[$name] = $this->opt[$name] = $value;
    }

    /** @return int */
    function opt_timestamp() {
        if ($this->_opt_timestamp === null) {
            $this->_opt_timestamp = 1;
            foreach ($this->opt["loaded"] ?? [] as $fn) {
                $this->_opt_timestamp = max($this->_opt_timestamp, +@filemtime($fn));
            }
        }
        return $this->_opt_timestamp;
    }


    /** @param non-empty-string $name
     * @return int */
    function site_lock($name) {
        if ($this->_site_locks === null
            || ($p = strpos($this->_site_locks, " {$name}#")) === false) {
            return 0;
        }
        return (int) substr($this->_site_locks, $p + strlen($name) + 2);
    }

    /** @param object $action */
    function append_conference_action($action) {
        assert(!$this->_setting_lock);
        $this->qe("insert into Settings (name, value, data) values ('confactions', 1, ?) ?U on duplicate key update data=concat(Settings.data,?U(data))",
            "\x1e" /* RS */ . json_encode_db($action) . "\n");
    }


    /** @return int */
    function request_mcache() {
        $v = $this->settings["__mcache"] ?? 0;
        $d = $this->settingTexts["__mcache"] ?? null;
        if ($v > 0 && $v < Conf::$now && $d) {
            return $v;
        } else if ($v < Conf::$now && !$d) {
            // Effectively compare-exchange
            if ($v === 0) {
                $this->qe("insert into Settings set name='__mcache', value=?, data='1' on duplicate key update value=value", Conf::$now);
            } else {
                $this->qe("update Settings set value=?, data='1' where name='__mcache' and value=?", Conf::$now, $v);
            }
            // Don't actually need to know if we succeeded
            $this->settings["__mcache"] = Conf::$now;
            $this->settingTexts["__mcache"] = "1";
        }
        return 0;
    }

    function invalidate_mcache() {
        if ($this->settings["__mcache"] ?? 0) {
            $this->qe("update Settings set value=?, data=null where name='__mcache'", Conf::$now);
            $this->settings["__mcache"] = Conf::$now;
            $this->settingTexts["__mcache"] = null;
        }
    }


    // shutdown functions

    /** @template T
     * @param class-string<T>|non-empty-string $name
     * @return T */
    function register_shutdown_function($name) {
        if ($this->_shutdown_functions === null) {
            $this->_shutdown_functions = [];
            register_shutdown_function([$this, "call_shutdown_functions"]);
        }
        $sf = &$this->_shutdown_functions[$name];
        if ($sf === null) {
            if (strpos($name, "::") !== false) {
                $sf = $name;
            } else {
                $sf = new $name($this);
            }
        }
        return $sf;
    }

    /** @param non-empty-string $name */
    function call_shutdown_function($name) {
        if (($sf = $this->_shutdown_functions[$name] ?? null)) {
            unset($this->_shutdown_functions[$name]);
            $sf($this);
        }
    }

    function call_shutdown_functions() {
        while (!empty($this->_shutdown_functions)) {
            $shutdown_functions = $this->_shutdown_functions;
            $this->_shutdown_functions = [];
            foreach ($shutdown_functions as $sf) {
                $sf($this);
            }
        }
    }


    // database

    /** @return Dbl_Result */
    function q(...$args /* $qstr, ... */) {
        return Dbl::do_query_on($this->dblink, $args, 0);
    }
    /** @return Dbl_Result */
    function q_raw(...$args /* $qstr */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_RAW);
    }
    /** @return Dbl_Result */
    function q_apply(...$args /* $qstr, $argv */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_APPLY);
    }

    /** @return Dbl_Result */
    function ql(...$args /* $qstr, ... */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_LOG);
    }
    /** @return Dbl_Result */
    function ql_raw(...$args /* $qstr */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_RAW | Dbl::F_LOG);
    }
    /** @return Dbl_Result */
    function ql_apply(...$args /* $qstr, $args */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_APPLY | Dbl::F_LOG);
    }
    /** @return ?Dbl_Result */
    function ql_ok(...$args /* $qstr, ... */) {
        $result = Dbl::do_query_on($this->dblink, $args, Dbl::F_LOG);
        return Dbl::is_error($result) ? null : $result;
    }

    /** @return Dbl_Result */
    function qe(...$args /* $qstr, ... */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_ERROR);
    }
    /** @return Dbl_Result */
    function qe_raw(...$args /* $qstr */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_RAW | Dbl::F_ERROR);
    }
    /** @return Dbl_Result */
    function qe_apply(...$args /* $qstr, $args */) {
        return Dbl::do_query_on($this->dblink, $args, Dbl::F_APPLY | Dbl::F_ERROR);
    }

    /** @return list<list<?string>> */
    function fetch_rows(...$args /* $qstr, ... */) {
        return Dbl::fetch_rows(Dbl::do_query_on($this->dblink, $args, Dbl::F_ERROR));
    }
    /** @return ?list<?string> */
    function fetch_first_row(...$args /* $qstr, ... */) {
        return Dbl::fetch_first_row(Dbl::do_query_on($this->dblink, $args, Dbl::F_ERROR));
    }
    /** @return ?object */
    function fetch_first_object(...$args /* $qstr, ... */) {
        return Dbl::fetch_first_object(Dbl::do_query_on($this->dblink, $args, Dbl::F_ERROR));
    }
    /** @return ?string */
    function fetch_value(...$args /* $qstr, ... */) {
        return Dbl::fetch_value(Dbl::do_query_on($this->dblink, $args, Dbl::F_ERROR));
    }
    /** @return ?int */
    function fetch_ivalue(...$args /* $qstr, ... */) {
        return Dbl::fetch_ivalue(Dbl::do_query_on($this->dblink, $args, Dbl::F_ERROR));
    }

    function db_error_html($getdb = true) {
        $text = "<p>Database error";
        if ($getdb) {
            $text .= ": " . htmlspecialchars($this->dblink->error);
        }
        return $text . "</p>";
    }

    function db_error_text($getdb = true) {
        $text = "Database error";
        if ($getdb) {
            $text .= ": " . $this->dblink->error;
        }
        return $text;
    }

    function query_error_handler($dblink, $query) {
        $landmark = caller_landmark(1, "/^(?:Dbl::|Conf::q|call_user_func)/");
        $query = Dbl::loggable_query($query, 4096);
        if (PHP_SAPI === "cli") {
            fwrite(STDERR, "{$landmark}: database error: {$dblink->error} in {$query}\n" . debug_string_backtrace());
        } else {
            error_log("{$landmark}: database error: {$dblink->error} in {$query}\n" . debug_string_backtrace());
            // query text and error can contain data the user cannot view
            if (Contact::$main_user !== null
                && Contact::$main_user->conf === $this
                && Contact::$main_user->privChair) {
                $this->error_msg("<5><p>" . htmlspecialchars($landmark) . ": database error: " . htmlspecialchars($this->dblink->error) . " in " . Ht::pre_text_wrap($query) . "</p>");
            } else {
                $this->error_msg("<0>Database error");
            }
        }
    }

    /** @return DatabaseIDRandomizer */
    function id_randomizer() {
        $this->_id_randomizer = $this->_id_randomizer ?? new DatabaseIDRandomizer($this);
        return $this->_id_randomizer;
    }


    // collation

    /** @return Collator */
    function collator() {
        if (!$this->_collator) {
            $this->_collator = new Collator("en_US.utf8");
            $this->_collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        }
        return $this->_collator;
    }

    /** @return Collator */
    static function make_name_collator() {
        $coll = new Collator("en_US.utf8");
        $coll->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        //$coll->setAttribute(Collator::ALTERNATE_HANDLING, Collator::SHIFTED);
        $coll->setStrength(Collator::QUATERNARY);
        return $coll;
    }

    /** @return Collator */
    function name_collator() {
        $this->_pcollator = $this->_pcollator ?? self::make_name_collator();
        return $this->_pcollator;
    }

    /** @param int|bool $sortspec
     * @param ?Collator $pcollator
     * @return callable(Contact|Author,Contact|Author):int */
    static function make_user_comparator($sortspec, $pcollator = null) {
        if (!is_int($sortspec)) {
            $sortspec = $sortspec ? 0312 : 0321;
        }
        $pcollator = $pcollator ?? self::make_name_collator();
        return function ($a, $b) use ($sortspec, $pcollator) {
            $as = Contact::get_sorter($a, $sortspec);
            $bs = Contact::get_sorter($b, $sortspec);
            return $pcollator->compare($as, $bs);
        };
    }

    /** @return callable(Contact|Author,Contact|Author):int */
    function user_comparator($sort_by_last = null) {
        return self::make_user_comparator($sort_by_last ?? $this->sort_by_last,
                                          $this->name_collator());
    }


    // name

    /** @return string */
    function full_name() {
        if ($this->short_name && $this->short_name != $this->long_name) {
            return "{$this->long_name} ({$this->short_name})";
        }
        return $this->long_name;
    }


    /** @return FormatSpec */
    function format_spec($dtype) {
        if (!isset($this->_formatspec_cache[$dtype])) {
            $o = $this->option_by_id($dtype);
            $spec = ($o ? $o->format_spec() : null) ?? new FormatSpec;
            if (!$spec->timestamp && $this->opt("banalAlways")) {
                $spec->timestamp = 1;
            }
            $this->_formatspec_cache[$dtype] = $spec;
        }
        return $this->_formatspec_cache[$dtype];
    }

    /** @return ?Docstore */
    function docstore() {
        if ($this->_docstore === false) {
            $this->_docstore = Docstore::make($this->opt["docstore"] ?? null, $this->opt["docstoreSubdir"] ?? null);
            if ($this->_docstore
                && ($dsbus = $this->opt["docstoreBackup"] ?? null)) {
                foreach (is_string($dsbus) ? [$dsbus] : $dsbus as $dsp) {
                    if (($ds = Docstore::make($dsp, $this->opt["docstoreSubdir"] ?? null)))
                        $this->_docstore->append_backup($ds);
                }
            }
        }
        return $this->_docstore;
    }

    /** @return ?string */
    function docstore_tempdir() {
        $ds = $this->docstore();
        return $ds ? $ds->tempdir() : null;
    }

    /** @param int $index
     * @return ?S3Client */
    function s3_client($index = 0) {
        if ($this->_s3_clients === null) {
            $this->_s3_clients = [];
            $i = 0;
            while (($config = S3Client::extract_config($this->opt, $i))) {
                if (($s3c = S3Client::make($config))) {
                    $this->_s3_clients[] = $s3c;
                } else {
                    $this->_s3_clients[] = new S3Client(["bucket" => "", "key" => ""]);
                }
                ++$i;
            }
        }
        return $this->_s3_clients[$index] ?? null;
    }

    /** @return int */
    function s3_client_count() {
        $this->s3_client();
        return count($this->_s3_clients);
    }


    /** @param ?object $xt
     * @return int|float */
    static function xt_priority($xt) {
        return $xt ? $xt->priority ?? 0 : -INF;
    }
    /** @param ?object $xta
     * @param ?object $xtb
     * @return -1|0|1 */
    static function xt_priority_compare($xta, $xtb) {
        // Return -1 if $xta is higher priority, 1 if $xtb is.
        $ap = self::xt_priority($xta);
        $bp = self::xt_priority($xtb);
        if ($ap == $bp) {
            $ap = $xta ? $xta->__source_order ?? 0 : -INF;
            $bp = $xtb ? $xtb->__source_order ?? 0 : -INF;
        }
        return $bp <=> $ap;
    }
    /** @param object $xta
     * @param object $xtb
     * @return -1|0|1 */
    static function xt_order_compare($xta, $xtb) {
        $ap = $xta->order ?? 0;
        $ap = $ap !== false ? $ap : INF;
        $bp = $xtb->order ?? 0;
        $bp = $bp !== false ? $bp : INF;
        if ($ap == $bp) {
            if (isset($xta->name)
                && isset($xtb->name)
                && ($namecmp = strnatcasecmp($xta->name, $xtb->name)) !== 0) {
                return $namecmp;
            }
            $ap = $xta->__source_order ?? 0;
            $bp = $xtb->__source_order ?? 0;
        }
        return $ap <=> $bp;
    }
    /** @param object $xta
     * @param object $xtb
     * @return -1|0|1 */
    static function xt_pure_order_compare($xta, $xtb) {
        $ap = $xta->order ?? 0;
        $ap = $ap !== false ? $ap : INF;
        $bp = $xtb->order ?? 0;
        $bp = $bp !== false ? $bp : INF;
        if ($ap == $bp) {
            $ap = $xta->__source_order ?? 0;
            $bp = $xtb->__source_order ?? 0;
        }
        return $ap <=> $bp;
    }
    /** @param array<string|int,list<object>> &$a
     * @param object $xt
     * @return true */
    static function xt_add(&$a, $name, $xt) {
        $a[$name][] = $xt;
        return true;
    }
    /** @param ?object $xt
     * @return bool */
    static function xt_enabled($xt) {
        return $xt && (!isset($xt->disabled) || !$xt->disabled);
    }
    /** @param ?object $xt
     * @return ?object */
    static function xt_resolve_require($xt) {
        if ($xt
            && isset($xt->require)
            && !isset(self::$xt_require_resolved[$xt->require])) {
            foreach (SiteLoader::expand_includes(null, $xt->require, ["autoload" => true]) as $f) {
                require_once($f);
            }
            self::$xt_require_resolved[$xt->require] = true;
        }
        return $xt && (!isset($xt->disabled) || !$xt->disabled) ? $xt : null;
    }


    // emoji codes
    function _add_emoji_code($val, $key) {
        if (is_string($val) && str_starts_with($key, ":") && str_ends_with($key, ":")) {
            $this->_emoji_codes->emoji[$key] = $val;
            return true;
        } else {
            return false;
        }
    }
    /** @return array<string,string> */
    function emoji_code_map() {
        if ($this->_emoji_codes === null) {
            $this->_emoji_codes = json_decode(file_get_contents(SiteLoader::resolve("scripts/emojicodes.json")));
            $this->_emoji_codes->emoji = (array) $this->_emoji_codes->emoji;
            if (($olist = $this->opt("emojiCodes")))
                expand_json_includes_callback($olist, [$this, "_add_emoji_code"]);
        }
        return $this->_emoji_codes->emoji;
    }


    /** @return PaperOptionList */
    function options() {
        return $this->_paper_opts;
    }

    /** @param int $id
     * @return ?PaperOption */
    function option_by_id($id) {
        return $this->_paper_opts->option_by_id($id);
    }

    /** @param int $id
     * @return PaperOption */
    function checked_option_by_id($id) {
        return $this->_paper_opts->checked_option_by_id($id);
    }


    /** @return array<int,NamedFormula> */
    function named_formulas() {
        if ($this->_defined_formulas === null) {
            $this->_defined_formulas = [];
            if ($this->setting("formulas")) {
                $result = $this->q("select * from Formula");
                while ($result && ($f = NamedFormula::fetch($this, $result))) {
                    $this->_defined_formulas[$f->formulaId] = $f;
                }
                Dbl::free($result);
                uasort($this->_defined_formulas, function ($a, $b) {
                    return strnatcasecmp($a->name, $b->name);
                });
            }
        }
        return $this->_defined_formulas;
    }

    /** @param array<int,NamedFormula> $formula_map */
    function replace_named_formulas($formula_map) {
        $this->_defined_formulas = $formula_map;
        $this->_abbrev_matcher = null;
    }

    /** Return the viewable named formula matching `$text` for `$user`. The root
     * user matches only among global configuration.
     * @param string $text
     * @return ?NamedFormula */
    function find_named_formula($text, Contact $user) {
        $nf = $this->abbrev_matcher()->find1($text, self::MFLAG_FORMULA);
        return $nf && $user->can_view_named_formula($nf) ? $nf : null;
    }

    /** @return array<int,NamedFormula> */
    function viewable_named_formulas(Contact $user) {
        return array_filter($this->named_formulas(), function ($f) use ($user) {
            return $user->can_view_named_formula($f);
        });
    }


    /** Return the per-submission, per-user options, by name.
     * @return array<string,PaperUserOption> */
    function paper_user_options() {
        if ($this->_paper_user_options === null) {
            $js = [];
            $f = function ($j) use (&$js) {
                if (PaperUserOption::valid_json($j)) {
                    $js[$j->name][] = $j;
                    return true;
                }
                return false;
            };
            expand_json_includes_callback("etc/paperuseroptions.json", $f);
            if (($x = $this->opt("paperUserOptions"))) {
                expand_json_includes_callback($x, $f);
            }
            $this->_paper_user_options = [];
            $xtp = new XtParams($this, null);
            foreach ($js as $name => $list) {
                if (($j = $xtp->search_list($list)))
                    $this->_paper_user_options[$name] = new PaperUserOption($this, $j);
            }
        }
        return $this->_paper_user_options;
    }

    /** Return the per-submission, per-user option named or numbered `$key`.
     * @param string|int $key
     * @return ?PaperUserOption */
    function paper_user_option($key) {
        foreach ($this->paper_user_options() as $puo) {
            if ($puo->name === $key || $puo->id === $key)
                return $puo;
        }
        return null;
    }

    /** @return DecisionSet */
    function decision_set() {
        if ($this->_decision_set === null) {
            $this->_decision_set = DecisionSet::make_main($this);
        }
        return $this->_decision_set;
    }

    /** @param int $decid
     * @return string */
    function decision_name($decid) {
        return $this->decision_set()->get($decid)->name;
    }

    /** @return bool */
    function has_complex_decision() {
        return ($this->_permbits & self::PB_HAS_COMPLEX_DECISION) !== 0;
    }


    /** @return bool */
    function has_topics() {
        return ($this->settings["has_topics"] ?? 0) !== 0;
    }

    /** @return TopicSet */
    function topic_set() {
        if ($this->_topic_set === null) {
            $this->_topic_set = TopicSet::make_main($this);
        }
        return $this->_topic_set;
    }


    /** @return Conflict */
    function conflict_set() {
        if ($this->_conflict_set === null) {
            $this->_conflict_set = new Conflict($this);
        }
        return $this->_conflict_set;
    }


    const MFLAG_OPTION = 1;
    const MFLAG_REVIEW = 2;
    const MFLAG_FORMULA = 4;
    const MFLAG_GLOBAL = 8;

    /** @return AbbreviationMatcher<PaperOption|ReviewField|NamedFormula> */
    function abbrev_matcher() {
        if ($this->_abbrev_matcher) {
            return $this->_abbrev_matcher;
        }
        $this->_abbrev_matcher = new AbbreviationMatcher;
        $this->_abbrev_matcher->set_priority(self::MFLAG_FORMULA, -1);
        // populate matcher with global fields
        $this->_paper_opts->populate_abbrev_matcher($this->_abbrev_matcher);
        $this->review_form()->populate_abbrev_matcher($this->_abbrev_matcher);
        $global_nf = $local_nf = [];
        foreach ($this->named_formulas() as $f) {
            if ($f->is_global()) {
                $f->populate_abbrev_matcher($this->_abbrev_matcher);
                $global_nf[] = $f;
            } else {
                $local_nf[] = $f;
            }
        }
        // assign search keywords for global fields
        $this->_paper_opts->assign_search_keywords(false, $this->_abbrev_matcher);
        $this->review_form()->assign_search_keywords($this->_abbrev_matcher);
        foreach ($global_nf as $f) {
            $f->assign_search_keyword($this->_abbrev_matcher);
        }
        // populate and assign local fields
        foreach ($local_nf as $f) {
            $f->populate_abbrev_matcher($this->_abbrev_matcher);
        }
        foreach ($local_nf as $f) {
            $f->assign_search_keyword($this->_abbrev_matcher);
        }
        return $this->_abbrev_matcher;
    }

    /** @param string $text
     * @param int $tflags
     * @return list<PaperOption|ReviewField|NamedFormula> */
    function find_all_fields($text, $tflags = 0) {
        return $this->abbrev_matcher()->find_all($text, $tflags);
    }


    /** @return null|array|object */
    function review_form_json() {
        $x = $this->settingTexts["review_form"] ?? null;
        if (is_string($x)) {
            $x = json_decode($x);
        }
        return is_array($x) || is_object($x) ? $x : null;
    }

    /** @return ReviewForm */
    function review_form() {
        if ($this->_review_form === null) {
            $this->_review_form = new ReviewForm($this, $this->review_form_json());
        }
        return $this->_review_form;
    }

    /** @return array<string,ReviewField> */
    function all_review_fields() {
        return $this->review_form()->all_fields();
    }

    /** @param string $fid
     * @return ?ReviewField */
    function review_field($fid) {
        return $this->review_form()->field($fid);
    }

    /** @param string $text
     * @return ?ReviewField */
    function find_review_field($text) {
        if ($text !== "" && $text[strlen($text) - 1] === ")") {
            $text = ReviewField::clean_name($text);
        }
        return $this->abbrev_matcher()->find1($text, self::MFLAG_REVIEW);
    }

    /** @param string $fid
     * @return ReviewField */
    function checked_review_field($fid) {
        if (($f = $this->review_form()->field($fid))) {
            return $f;
        }
        throw new Exception("Unknown review field ‘{$fid}’");
    }


    /** @return TagMap */
    function tags() {
        if (!$this->_tag_map) {
            $this->_tag_map = TagMap::make($this, true);
        }
        return $this->_tag_map;
    }

    /** @return bool */
    function pc_can_view_conflicted_tags() {
        return ($this->_permbits & self::PB_VIEW_CONFLICTED_TAGS) !== 0;
    }


    /** @return bool */
    function has_tracks() {
        return $this->_tracks !== null;
    }

    /** @return list<string> */
    function track_tags() {
        return $this->_track_tags ?? [];
    }

    /** @param string $tag
     * @return ?Track */
    function track($tag) {
        foreach ($this->_tracks ?? [] as $tr) {
            if (strcasecmp($tr->tag, $tag) === 0)
                return $tr;
        }
        return null;
    }

    /** @return list<Track>
     * @deprecated */
    function all_tracks() {
        return $this->track_list();
    }

    /** @return list<Track> */
    function track_list() {
        return $this->_tracks ?? [];
    }

    /** @param int $right
     * @return ?string */
    function permissive_track_tag_for(Contact $user, $right) {
        foreach ($this->_tracks ?? [] as $tr) {
            if ($user->has_permission($tr->perm[$right]) && !$tr->is_default) {
                return $tr->tag;
            }
        }
        return null;
    }

    /** @param int $right
     * @return bool */
    function check_tracks(PaperInfo $prow, Contact $user, $right) {
        if (($this->_track_sensitivity & (1 << $right)) === 0) {
            return true;
        }
        $unmatched = true;
        foreach ($this->_tracks as $tr) {
            if ($tr->is_default ? $unmatched : $prow->has_tag($tr->ltag)) {
                $unmatched = false;
                if ($user->has_permission($tr->perm[$right])) {
                    return true;
                }
            }
        }
        return $unmatched;
    }

    /** @param int $right
     * @return bool */
    function check_reviewer_tracks(PaperInfo $prow, Contact $user, $right) {
        if ($this->_tracks === null) {
            return true;
        }
        $unmatched = true;
        foreach ($this->_tracks as $tr) {
            if ($tr->is_default ? $unmatched : $prow->has_tag($tr->ltag)) {
                $unmatched = false;
                if ($user->isPC
                    ? $user->has_permission($tr->perm[$right])
                    : $tr->perm[$right] !== "+none") {
                    return true;
                }
            }
        }
        return $unmatched;
    }

    /** @param int $right
     * @return bool */
    function check_required_tracks(PaperInfo $prow, Contact $user, $right) {
        if (($this->_track_sensitivity & (1 << $right)) === 0) {
            return false;
        }
        $unmatched = true;
        foreach ($this->_tracks as $tr) {
            if ($tr->is_default ? $unmatched : $prow->has_tag($tr->ltag)) {
                $unmatched = false;
                if ($tr->perm[$right] && $user->has_permission($tr->perm[$right])) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return bool */
    function check_admin_tracks(PaperInfo $prow, Contact $user) {
        return $this->check_required_tracks($prow, $user, Track::ADMIN);
    }

    /** @param int $right
     * @return bool */
    function check_default_track(Contact $user, $right) {
        $required = Track::right_required($right);
        if (($this->_track_sensitivity & (1 << $right)) === 0) {
            return !$required;
        }
        /** @phan-suppress-next-line PhanTypeArraySuspiciousNullable */
        $tr = $this->_tracks[count($this->_tracks) - 1];
        $perm = $tr->perm[$right];
        return $perm ? $user->has_permission($perm) : !$required;
    }

    /** @param int $right
     * @return bool */
    function check_any_tracks(Contact $user, $right) {
        if (($this->_track_sensitivity & (Track::FM_VIEW | (1 << $right))) === 0) {
            return true;
        }
        foreach ($this->_tracks as $tr) {
            if ($user->has_permission($tr->perm[Track::VIEW])
                && ($right === Track::VIEW || $user->has_permission($tr->perm[$right]))) {
                return true;
            }
        }
        return false;
    }

    /** @param int $right
     * @return bool */
    function check_any_required_tracks(Contact $user, $right) {
        if (($this->_track_sensitivity & (1 << $right)) === 0) {
            return false;
        }
        foreach ($this->_tracks as $tr) {
            if ($tr->perm[$right] && $user->has_permission($tr->perm[$right])) {
                return true;
            }
        }
        return false;
    }

    /** @return bool */
    function check_any_admin_tracks(Contact $user) {
        return $this->check_any_required_tracks($user, Track::ADMIN);
    }

    /** @param int $right
     * @return bool */
    function check_track_sensitivity($right) {
        return ($this->_track_sensitivity & (1 << $right)) !== 0;
    }
    /** @return bool */
    function check_track_view_sensitivity() {
        return ($this->_track_sensitivity & Track::FM_VIEW) !== 0;
    }
    /** @return bool */
    function check_track_review_sensitivity() {
        return ($this->_track_sensitivity & Track::FM_REVIEW) !== 0;
    }
    /** @return bool */
    function check_track_admin_sensitivity() {
        return ($this->_track_sensitivity & Track::FM_ADMIN) !== 0;
    }

    /** @return bool */
    function check_paper_track_sensitivity(PaperInfo $prow, $right) {
        if (($this->_track_sensitivity & (1 << $right)) === 0) {
            return false;
        }
        $unmatched = true;
        foreach ($this->_tracks as $tr) {
            if ($tr->is_default ? $unmatched : $prow->has_tag($tr->ltag)) {
                $unmatched = false;
                if ($tr->perm[$right]) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @param string $tag
     * @param int $right
     * @return ?string */
    function track_permission($tag, $right) {
        foreach ($this->_tracks ?? [] as $tr) {
            if (strcasecmp($tr->tag, $tag) === 0
                || $tr->is_default /* always last */) {
                return $tr->perm[$right];
            }
        }
        return null;
    }

    /** @return int */
    function dangerous_track_mask(Contact $user) {
        $m = 0;
        $nonchair = !$user->privChair;
        if ($this->_tracks && ($nonchair || $user->contactTags)) {
            foreach ($this->_tracks as $tr) {
                foreach ($tr->perm as $i => $perm) {
                    if ($perm
                        && ($nonchair || $perm[0] === "-")
                        && !$user->has_permission($perm)) {
                        $m |= 1 << $i;
                    }
                }
            }
        }
        return $m;
    }

    /** @return bool */
    function rights_need_tags() {
        return $this->_track_tags !== null;
    }


    /** @return array<string,string> */
    function xtracks() {
        return $this->_xtracks ?? [];
    }

    /** @param string $xright
     * @return ?string */
    function xtrack_permission($xright) {
        return $this->_xtracks[$xright] ?? null;
    }


    /** @return bool */
    function has_rounds() {
        return count($this->rounds) > 1;
    }

    /** @return list<string> */
    function round_list() {
        return $this->rounds;
    }

    /** @return array<int,string> */
    function defined_rounds() {
        if ($this->_defined_rounds === null) {
            $dl = $r = [];
            foreach ($this->rounds as $i => $rname) {
                if ($i === 0 || $rname !== ";") {
                    if ($i === 0) {
                        $sfx = "";
                    } else {
                        $sfx = "_{$i}";
                        $dl[$i] = 0;
                    }
                    foreach (self::$review_deadlines as $rd) {
                        if (($t = $this->settings["{$rd}{$sfx}"] ?? null) !== null) {
                            $dl[$i] = max($dl[$i] ?? 0, $t);
                        }
                    }
                    if (isset($dl[$i])) {
                        $r[$i] = $i === 0 ? "unnamed" : $rname;
                    }
                }
            }
            uksort($r, function ($a, $b) use ($r, $dl) {
                $adl = $dl[$a] ?? null;
                $bdl = $dl[$b] ?? null;
                if ($adl && $bdl && $adl != $bdl) {
                    return $adl < $bdl ? -1 : 1;
                } else if (!$adl != !$bdl) {
                    return $adl ? -1 : 1;
                } else {
                    return strcasecmp($a ? $r[$a] : "~", $b ? $r[$b] : "~");
                }
            });
            $this->_defined_rounds = $r;
        }
        return $this->_defined_rounds;
    }

    /** @param int $roundno
     * @return string */
    function round_name($roundno) {
        if ($roundno > 0) {
            $rname = $this->rounds[$roundno] ?? null;
            if ($rname === null) {
                error_log("{$this->dbname}: round #{$roundno} undefined");
                while (count($this->rounds) <= $roundno) {
                    $this->rounds[] = null;
                }
                $this->rounds[$roundno] = ";";
            } else if ($rname !== ";") {
                return $rname;
            }
        }
        return "";
    }

    /** @param ?int $roundno
     * @return ?non-empty-string */
    function round_name_argument($roundno) {
        if ($roundno === 0) {
            return "unnamed";
        } else if ($roundno !== null
                   && ($rname = $this->rounds[$roundno] ?? ";") !== ";") {
            return $rname;
        }
        return null;
    }

    /** @param int $roundno
     * @return string */
    function round_suffix($roundno) {
        if ($roundno > 0
            && ($rname = $this->rounds[$roundno] ?? null)
            && $rname !== ";") {
            return "_{$rname}";
        }
        return "";
    }

    /** @param string $rname
     * @return string|false */
    static function round_name_error($rname) {
        // Must return HTML-safe plaintext
        // Also see `settings.js`
        if ((string) $rname === "") {
            return "Round name required";
        } else if (!preg_match('/\A[a-zA-Z](?:[a-zA-Z0-9]|[-_][a-zA-Z0-9])*\z/', $rname)) {
            return "Invalid round name (must start with a letter and contain only letters, numbers, and dashes)";
        } else if (preg_match('/\A(?:none|any|all|span|default|undefined|unnamed|.*(?:draft|response|review)|(?:draft|response).*|pri(?:mary)|sec(?:ondary)|opt(?:ional)|pc|ext(?:ernal)|meta)\z/i', $rname)) {
            return "Round name ‘{$rname}’ is reserved";
        }
        return false;
    }

    /** @param ?string $rname
     * @return string|false */
    function sanitize_round_name($rname) {
        if ($rname === null) {
            return (string) ($this->settingTexts["rev_roundtag"] ?? null);
        } else if ($rname === ""
                   || strcasecmp($rname, "(none)") === 0
                   || strcasecmp($rname, "none") === 0
                   || strcasecmp($rname, "unnamed") === 0) {
            return "";
        } else if (self::round_name_error($rname)) {
            return false;
        }
        return $rname;
    }

    /** @param int|bool $external
     * @return string */
    function assignment_round_option($external) {
        $v = $this->settingTexts["rev_roundtag"] ?? "";
        if (is_int($external) ? $external < REVIEW_PC : $external) {
            $v = $this->settingTexts["extrev_roundtag"] ?? $v;
        }
        return $v === "" ? "unnamed" : $v;
    }

    /** @param int|bool $external
     * @return int */
    function assignment_round($external) {
        return $this->round_number($this->assignment_round_option($external)) ?? 0;
    }

    /** @param string $rname
     * @return ?int */
    function round_number($rname) {
        if (!$rname) {
            return 0;
        }
        for ($i = 1; $i != count($this->rounds); ++$i) {
            if (strcasecmp($this->rounds[$i], $rname) === 0) {
                return $i;
            }
        }
        if (strcasecmp($rname, "none") === 0
            || strcasecmp($rname, "unnamed") === 0) {
            return 0;
        }
        return null;
    }

    /** @return array<string,string> */
    function round_selector_options($isexternal) {
        $opt = [];
        foreach ($this->defined_rounds() as $rname) {
            $opt[$rname] = $rname;
        }
        if (($isexternal === null || $isexternal === true)
            && ($r = $this->settingTexts["rev_roundtag"] ?? null) !== null
            && !isset($opt[$r ? : "unnamed"])) {
            $opt[$r ? : "unnamed"] = $r ? : "unnamed";
        }
        if (($isexternal === null || $isexternal === false)
            && ($r = $this->settingTexts["extrev_roundtag"] ?? null) !== null
            && !isset($opt[$r ? : "unnamed"])) {
            $opt[$r ? : "unnamed"] = $r ? : "unnamed";
        }
        return $opt;
    }

    /** @param string $name
     * @param ?int $round */
    function round_setting($name, $round) {
        if ($this->_round_settings !== null
            && $round !== null
            && isset($this->_round_settings[$round])
            && isset($this->_round_settings[$round]->$name)) {
            return $this->_round_settings[$round]->$name;
        }
        return $this->settings[$name] ?? null;
    }



    /** @return list<ResponseRound> */
    function response_round_list() {
        if ($this->_resp_rounds === null) {
            $this->_resp_rounds = $this->_response_round_list();
        }
        return $this->_resp_rounds;
    }

    /** @return list<ResponseRound> */
    private function _response_round_list() {
        $rrds = [];
        $active = ($this->settings["resp_active"] ?? 0) > 0;
        $resptext = $this->settingTexts["responses"] ?? null;
        $jresp = $resptext ? json_decode($resptext) : null;
        foreach ($jresp ?? [(object) []] as $i => $rrj) {
            $rrd = new ResponseRound;
            $rrd->id = $i + 1;
            $rrd->unnamed = $i === 0 && !isset($rrj->name);
            $rrd->name = $rrj->name ?? "1";
            $rrd->active = $active;
            $rrd->done = $rrj->done ?? 0;
            $rrd->grace = $rrj->grace ?? 0;
            $rrd->open = $rrj->open
                ?? ($rrd->done && $rrd->done + $rrd->grace >= self::$now ? 1 : 0);
            $rrd->wordlimit = $rrj->wl ?? $rrj->words ?? 500;
            $rrd->hard_wordlimit = $rrj->hwl
                ?? ($rrj->truncate ?? false ? $rrd->wordlimit : 0);
            if (($rrj->condition ?? "") !== "") {
                $rrd->condition = $rrj->condition;
            }
            $rrd->instructions = $rrj->instructions ?? null;
            $rrds[] = $rrd;
        }
        return $rrds;
    }

    /** @param string $rname
     * @return string|false */
    static function response_round_name_error($rname) {
        return self::round_name_error($rname);
    }

    /** @param string $rname
     * @return ?ResponseRound */
    function response_round($rname) {
        $rrds = $this->response_round_list();
        foreach ($rrds as $rrd) {
            if (strcasecmp($rname, $rrd->name) === 0)
                return $rrd;
        }
        if ($rrds[0]->unnamed
            && ($rname === ""
                || strcasecmp($rname, "unnamed") === 0
                || strcasecmp($rname, "none") === 0)) {
            return $rrds[0];
        }
        return null;
    }

    /** @param int $round
     * @return ?ResponseRound */
    function response_round_by_id($round) {
        $rrds = $this->response_round_list();
        return $rrds[$round - 1] ?? null;
    }


    /** @param ?int $format
     * @return ?TextFormat */
    function format_info($format) {
        if ($this->_format_info === null) {
            $this->_format_info = [];
            if (!isset($this->opt["formatInfo"])) {
                // ok
            } else if (is_array($this->opt["formatInfo"])) {
                $this->_format_info = $this->opt["formatInfo"];
            } else if (is_string($this->opt["formatInfo"])) {
                $this->_format_info = json_decode($this->opt["formatInfo"], true);
            }
            foreach ($this->_format_info as $format => &$fi) {
                $fi = new TextFormat($format, $fi);
            }
        }
        return $this->_format_info[$format ?? $this->default_format] ?? null;
    }

    /** @param ?int $format
     * @param ?string $text
     * @return int */
    function check_format($format, $text = null) {
        $format = $format ?? $this->default_format;
        if ($format
            && $text !== null
            && ($f = $this->format_info($format))
            && $f->simple_regex
            && preg_match($f->simple_regex, $text)) {
            $format = 0;
        }
        return $format;
    }


    /** @return array<string,object> */
    function named_searches() {
        if ($this->_named_searches === null) {
            $this->_named_searches = [];
            $j = $this->setting_json("named_searches");
            foreach (is_array($j) ? $j : [] as $nsj) {
                if (is_string($nsj->name ?? null))
                    $this->_named_searches[strtolower($nsj->name)] = $nsj;
            }
        }
        return $this->_named_searches;
    }

    /** @param NamedSearch_Setting|object $a
     * @param NamedSearch_Setting|object $b
     * @return int */
    function named_search_compare($a, $b) {
        $ad = $a->display ?? "default";
        $bd = $b->display ?? "default";
        if ($ad === "highlight" && $bd !== "highlight") {
            return -1;
        } else if ($bd === "highlight" && $ad !== "highlight") {
            return 1;
        }
        return $this->collator()->compare($a->name, $b->name);
    }


    /** @return null|'ldap'|'htauth'|'none'|'oauth' */
    function login_type() {
        return $this->opt["loginType"] ?? null;
    }

    /** @return bool */
    function external_login() {
        $lt = $this->login_type();
        return $lt === "ldap" || $lt === "htauth";
    }

    /** @return bool */
    function require_preferred_email() {
        return $this->external_login();
    }

    /** @return bool
     * @deprecated */
    function allow_preferred_email() {
        return $this->require_preferred_email();
    }

    /** @return bool */
    function allow_local_signin() {
        $lt = $this->login_type();
        return $lt !== "none" && $lt !== "oauth";
    }

    /** @return bool */
    function allow_user_self_register() {
        // see also Contact::allow_self_register
        return !$this->disable_non_pc() && !$this->opt("disableNewUsers");
    }

    /** @return string */
    function oauth_issuer() {
        return $this->opt["oAuthIssuer"] ?? $this->safe_baseurl() ?? $this->baseurl();
    }


    // root user, site contact

    /** @return Contact */
    function root_user() {
        if (!$this->_root_user) {
            $this->_root_user = Contact::make_root_user($this);
            $this->_root_user->set_overrides(Contact::OVERRIDE_CONFLICT);
        }
        return $this->_root_user;
    }

    /** @return Author */
    function default_site_contact() {
        $result = $this->ql("select firstName, lastName, affiliation, email from ContactInfo where roles!=0 and (roles&" . (Contact::ROLE_CHAIR | Contact::ROLE_ADMIN) . ")!=0 order by (roles&" . Contact::ROLE_CHAIR . ") desc, contactId asc limit 1");
        $chair = $result->fetch_object("Author");
        Dbl::free($result);
        return $chair;
    }

    /** @return Author */
    function site_contact() {
        if (!$this->_site_contact) {
            $e = $this->opt("contactEmail") ?? "";
            if (($e === "" || $e === "you@example.com")
                && ($dsc = $this->default_site_contact())) {
                $this->_site_contact = $dsc;
            } else {
                $this->_site_contact = Author::make_keyed([
                    "email" => $e, "name" => $this->opt("contactName")
                ]);
            }
        }
        return $this->_site_contact;
    }

    /** @return bool */
    function disable_non_pc() {
        return ($this->_permbits & self::PB_DISABLE_NON_PC) !== 0;
    }

    /** @param int $disabled
     * @param int $roles
     * @return int */
    function disablement_for($disabled, $roles) {
        if ($this->disable_non_pc() && ($roles & Contact::ROLE_PCLIKE) === 0) {
            $disabled |= Contact::CF_ROLEDISABLED;
        }
        return $disabled;
    }


    // database users

    /** @param int $slice
     * @param string $prefix
     * @return string */
    function user_query_fields($slice = Contact::SLICE_MINIMAL, $prefix = "") {
        // maybe request everything
        if (($slice & Contact::SLICEBIT_REST) === 0) {
            return "{$prefix}*, 0 _slice";
        }
        // site configuration may require preferredEmail
        if (($slice & Contact::SLICEBIT_PREFERREDEMAIL) !== 0
            && ($this->_slice & Contact::SLICEBIT_PREFERREDEMAIL) === 0
            && $this->require_preferred_email()) {
            $slice -= Contact::SLICEBIT_PREFERREDEMAIL;
        }

        $f = "{$prefix}contactId, {$prefix}email, {$prefix}firstName, {$prefix}lastName, {$prefix}affiliation, {$prefix}roles, {$prefix}primaryContactId, {$prefix}contactTags, {$prefix}cflags";
        if (($slice & Contact::SLICEBIT_PREFERREDEMAIL) === 0) {
            $f .= ", {$prefix}preferredEmail";
        }
        if (($slice & Contact::SLICEBIT_COLLABORATORS) === 0) {
            $f .= ", {$prefix}collaborators";
            if ($this->sversion >= 323) {
                $f .= ", {$prefix}collaboratorsOverflow";
            } else {
                $f .= ", null {$prefix}collaboratorsOverflow";
            }
        }
        if (($slice & Contact::SLICEBIT_PASSWORD) === 0) {
            $f .= ", {$prefix}password";
        }
        if (($slice & Contact::SLICEBIT_COUNTRY) === 0) {
            $f .= ", {$prefix}country";
        }
        if (($slice & Contact::SLICEBIT_ORCID) === 0) {
            $f .= ", {$prefix}orcid";
        }
        if (($slice & Contact::SLICEBIT_DEFAULTWATCH) === 0) {
            $f .= ", {$prefix}defaultWatch";
        }
        return "{$f}, {$slice} _slice";
    }

    /** @param string $prefix
     * @return string */
    function deleted_user_query_fields($prefix = "") {
        // site configuration may require preferredEmail
        $xf = $this->require_preferred_email() ? "null {$prefix}preferredEmail, " : "";
        return "{$prefix}contactId, {$prefix}email, {$prefix}firstName, {$prefix}lastName, {$prefix}affiliation, 0 roles, 0 primaryContactId, '' contactTags, " . Contact::CF_DELETED . " cflags, {$xf}0 _slice";
    }

    /** @param int $slice
     * @param string $prefix
     * @return string */
    function contactdb_user_query_fields($slice = Contact::SLICE_MINIMAL, $prefix = "") {
        if (($slice & Contact::SLICEBIT_REST) === 0) {
            return "{$prefix}*, 0 _slice";
        }
        $f = "{$prefix}contactDbId, {$prefix}email, {$prefix}firstName, {$prefix}lastName, {$prefix}affiliation, {$prefix}primaryContactId, {$prefix}cflags";
        if (($slice & Contact::SLICEBIT_COLLABORATORS) === 0) {
            $f .= ", {$prefix}collaborators, {$prefix}collaboratorsOverflow";
        }
        if (($slice & Contact::SLICEBIT_PASSWORD) === 0) {
            $f .= ", {$prefix}password";
        }
        if (($slice & Contact::SLICEBIT_COUNTRY) === 0) {
            $f .= ", {$prefix}country";
        }
        if (($slice & Contact::SLICEBIT_ORCID) === 0) {
            $f .= ", {$prefix}orcid";
        }
        return "{$f}, {$slice} _slice";
    }


    /** @param int $id
     * @return ?Contact */
    function fresh_user_by_id($id) {
        $result = $this->qe("select * from ContactInfo where contactId=?", $id);
        $u = Contact::fetch($result, $this);
        $result->close();
        return $u;
    }

    /** @param string $email
     * @return ?Contact */
    function fresh_user_by_email($email) {
        $email = trim((string) $email);
        if ($email === "" || !is_valid_utf8($email)) {
            return null;
        }
        $result = $this->qe("select * from ContactInfo where email=?", $email);
        $u = Contact::fetch($result, $this);
        $result->close();
        return $u;
    }

    /** @param string $email
     * @return Contact */
    function checked_user_by_email($email) {
        $acct = $this->fresh_user_by_email($email);
        if (!$acct) {
            throw new Exception("Contact::checked_user_by_email({$email}) failed");
        }
        return $acct;
    }

    /** @param string $email
     * @param ?int $cflags
     * @return ?Contact */
    function ensure_user_by_email($email, $cflags = null) {
        if (($u = $this->user_by_email($email))) {
            return $u;
        }
        $email = trim((string) $email);
        if ($email === "" || !is_valid_utf8($email)) {
            return null;
        }
        return Contact::make_email_cflags($this, $email, $cflags ?? Contact::CF_UNCONFIRMED)->store();
    }


    // user cache

    private function _ensure_user_cache() {
        if ($this->_user_cache !== null) {
            return;
        }
        $this->_user_cache = $this->_pc_set ? $this->_pc_set->as_map() : [];
    }

    private function _ensure_user_email_cache() {
        if ($this->_user_email_cache !== null) {
            return;
        }
        $this->_ensure_user_cache();
        $this->_user_email_cache = [];
        foreach ($this->_user_cache as $u) {
            if ($u !== null) {
                $this->_user_email_cache[strtolower($u->email)] = $u;
            }
        }
    }

    /** @param int $id */
    function prefetch_user_by_id($id) {
        if ($id > 0 && !array_key_exists($id, $this->_user_cache ?? [])) {
            $this->_user_cache_missing[] = $id;
        }
    }

    /** @param iterable<int> $ids */
    function prefetch_users_by_id($ids) {
        $uc = $this->_user_cache ?? [];
        foreach ($ids as $id) {
            if ($id > 0 && !array_key_exists($id, $uc)) {
                $this->_user_cache_missing[] = $id;
            }
        }
    }

    /** @param string $email */
    function prefetch_user_by_email($email) {
        if ($email !== "" && !array_key_exists($email, $this->_user_email_cache ?? [])) {
            $this->_user_cache_missing[] = $email;
        }
    }

    /** @param list<string> $emails */
    function prefetch_users_by_email($emails) {
        $uec = $this->_user_email_cache ?? [];
        foreach ($emails as $email) {
            if ($email !== "" && !array_key_exists($email, $uec)) {
                $this->_user_cache_missing[] = $email;
            }
        }
    }

    /** @param int|string $req
     * @return null|int|string */
    static private function clean_user_cache_request($req) {
        if (is_int($req) && $req > 0) {
            return $req;
        } else if (is_string($req) && $req !== "" && is_valid_utf8($req)) {
            return strtolower($req);
        }
        return null;
    }

    /** @param ?bool $require_pc
     * @param 0|1 $sliced */
    private function _refresh_user_cache($require_pc, $sliced) {
        $this->_ensure_user_cache();
        $reqids = $reqemails = [];
        foreach ($this->_user_cache_missing ?? [] as $req) {
            $req = self::clean_user_cache_request($req);
            if (is_int($req)) {
                if (!array_key_exists($req, $this->_user_cache)) {
                    $this->_user_cache[$req] = null;
                    $reqids[] = $req;
                }
            } else if (is_string($req)) {
                $this->_ensure_user_email_cache();
                if (!array_key_exists($req, $this->_user_email_cache)) {
                    $this->_user_email_cache[$req] = null;
                    $reqemails[] = $req;
                }
            }
        }
        $this->_user_cache_missing = null;
        $qf = $qv = [];
        if (!empty($reqids)) {
            $qf[] = "contactId?a";
            $qv[] = $reqids;
        }
        if (!empty($reqemails)) {
            $qf[] = "email?a";
            $qv[] = $reqemails;
        }
        $require_pc = $require_pc
            ?? ($this->_pc_set === null && !$this->opt("largePC"));
        if ($require_pc) {
            $qf[] = "(roles!=0 and (roles&" . Contact::ROLE_PCLIKE . ")!=0)";
        }
        if (empty($qf)) {
            return;
        }
        $result = $this->qe("select " . $this->user_query_fields($sliced ? $this->_slice : 0) . " from ContactInfo where " . join(" or ", $qf), ...$qv);
        foreach (ContactSet::make_result($result, $this) as $u) {
            $this->_user_cache[$u->contactId] = $u;
            if ($this->_user_email_cache !== null) {
                $this->_user_email_cache[strtolower($u->email)] = $u;
            }
        }
        if ($require_pc) {
            $this->_postprocess_pc_set();
        }
    }

    /** @param int $id
     * @param 0|1 $sliced
     * @return ?Contact */
    function user_by_id($id, $sliced = 0) {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        } else if (Contact::$main_user !== null
                   && Contact::$main_user->conf === $this
                   && Contact::$main_user->contactId === $id) {
            return Contact::$main_user;
        }
        if (!array_key_exists($id, $this->_user_cache ?? [])) {
            $this->_user_cache_missing[] = $id;
            $this->_refresh_user_cache($sliced ? null : false, $sliced);
        }
        $u = $this->_user_cache[$id] ?? null;
        if ($u && $sliced !== 1 && $u->_slice !== 0) {
            $u->unslice();
        }
        return $u;
    }

    /** @param string $email
     * @param 0|1 $sliced
     * @return ?Contact */
    function user_by_email($email, $sliced = 0) {
        if ($email === "") {
            return null;
        }
        if (Contact::$main_user !== null
            && Contact::$main_user->conf === $this
            && strcasecmp(Contact::$main_user->email, $email) === 0
            && Contact::$main_user->contactId > 0) {
            return Contact::$main_user;
        }
        $this->_ensure_user_email_cache();
        $lemail = strtolower($email);
        if (!array_key_exists($lemail, $this->_user_email_cache)) {
            $this->_user_cache_missing[] = $lemail;
            $this->_refresh_user_cache($sliced ? null : false, $sliced);
        }
        $u = $this->_user_email_cache[$lemail] ?? null;
        if ($u && $sliced !== 1 && $u->_slice !== 0) {
            $u->unslice();
        }
        return $u;
    }

    function ensure_cached_user_collaborators() {
        $this->_slice &= ~Contact::SLICEBIT_COLLABORATORS;
    }

    /** @param ?Contact $u
     * @param bool $saved */
    function invalidate_user($u, $saved = false) {
        if ($u === null) {
            return;
        } else if ($u->is_cdb_user()) {
            if ($this->_cdb_user_cache !== null) {
                $this->invalidate_cdb_user($u, $saved);
            }
        } else {
            if ($this->_user_email_cache !== null
                || $this->_user_cache !== null) {
                $this->invalidate_local_user($u, $saved);
            }
        }
    }

    /** @param int $uid */
    function invalidate_user_by_id($uid) {
        if (($u = $this->_user_cache[$uid] ?? null)) {
            $this->invalidate_local_user($u, false);
        }
    }

    /** @param int $uid */
    function invalidate_cdb_user_by_id($uid) {
        if (($u = $this->_cdb_user_cache[$uid] ?? null)) {
            $this->invalidate_cdb_user($u, false);
        }
    }

    /** @param Contact $u
     * @param bool $saved */
    private function invalidate_local_user($u, $saved) {
        if ($this->_user_email_cache !== null) {
            $lemail = strtolower($u->email);
            if ($u->contactId <= 0
                && ($cu = $this->_user_email_cache[$lemail] ?? null)
                && $cu->contactId > 0) {
                $u->contactId = $u->contactXid = $cu->contactId;
            }
            if ($saved) {
                $this->_user_email_cache[$lemail] = $u;
            } else {
                unset($this->_user_email_cache[$lemail]);
            }
        }
        if ($this->_user_cache !== null
            && $u->contactId > 0) {
            if ($saved) {
                $this->_user_cache[$u->contactId] = $u;
            } else {
                unset($this->_user_cache[$u->contactId]);
            }
        }
    }

    /** @param Contact $u
     * @param bool $saved */
    private function invalidate_cdb_user($u, $saved) {
        $lemail = strtolower($u->email);
        if ($u->contactDbId <= 0
            && ($cu = $this->_cdb_user_cache[$lemail] ?? null)
            && $cu->contactDbId > 0) {
            $u->contactDbId = $cu->contactDbId;
        }
        if ($saved) {
            $this->_cdb_user_cache[$lemail] = $u;
        } else {
            unset($this->_cdb_user_cache[$lemail]);
        }
        if ($u->contactDbId > 0) {
            if ($saved) {
                $this->_cdb_user_cache[$u->contactDbId] = $u;
            } else {
                unset($this->_cdb_user_cache[$u->contactDbId]);
            }
        }
    }

    /** @param Contact $u */
    function unslice_user($u) {
        if ($u->cdb_confid !== 0) {
            if (($m = Dbl::fetch_first_object($this->contactdb(), "select * from ContactInfo where contactDbId=?", $u->contactDbId))) {
                $u->unslice_using($m);
            } else {
                // XXX should never happen
                $u->_slice = 0;
            }
        } else if ($this->_user_cache !== null
                   && $u === ($this->_user_cache[$u->contactId] ?? null)
                   && $this->_slice !== 0) {
            // assume we'll need to unslice all cached users (likely the PC)
            $result = $this->qe("select * from ContactInfo where contactId?a", array_keys($this->_user_cache));
            while (($m = $result->fetch_object())) {
                $this->_user_cache[intval($m->contactId)]->unslice_using($m);
            }
            Dbl::free($result);
            $this->_slice = 0;
        } else if (($m = $this->fetch_first_object("select * from ContactInfo where contactId=?", $u->contactId))) {
            $u->unslice_using($m);
        } else {
            // will rarely happen -- unslicing a user who has been deleted
            $u->_slice = 0;
        }
    }

    /** @param int $uid
     * @return list<int> */
    function linked_user_ids($uid) {
        if ($this->_linked_user_cache === null) {
            $this->_linked_user_cache = [];
            $result = $this->qe("select contactId, primaryContactId from ContactPrimary");
            while (($row = $result->fetch_row())) {
                $cid = (int) $row[0];
                $pcid = (int) $row[1];
                if (!is_array($this->_linked_user_cache[$pcid] ?? null)) {
                    $this->_linked_user_cache[$pcid] = [$pcid];
                }
                $this->_linked_user_cache[$pcid][] = $cid;
                $this->_linked_user_cache[$cid] = $pcid;
            }
            $result->close();
        }
        $x = $this->_linked_user_cache[$uid] ?? [$uid];
        return is_int($x) ? $this->_linked_user_cache[$x] : $x;
    }


    // primary emails

    /** @param list<string> $emails
     * @return list<string> */
    function resolve_primary_emails($emails) {
        $cdb = $this->contactdb();

        // load users
        foreach ($emails as $email) {
            $this->prefetch_user_by_email($email);
        }

        $us = [];
        $wantcdb = false;
        foreach ($emails as $email) {
            $us[] = $u = $this->user_by_email($email, USER_SLICE);
            if (!$u && $cdb) {
                $this->prefetch_cdb_user_by_email($email);
                $wantcdb = true;
            }
        }
        if ($wantcdb) {
            foreach ($emails as $i => $email) {
                if (!$us[$i]) {
                    $us[$i] = $this->cdb_user_by_email($email);
                }
            }
        }

        // prefetch primaries
        foreach ($us as $u) {
            $this->_resolve_primary($u, 0);
        }

        // resolve emails and primary links
        foreach ($us as $i => $u) {
            if (($u = $this->_resolve_primary($u, 1))) {
                $emails[$i] = $u->email;
            }
        }

        return $emails;
    }

    private function _resolve_primary(?Contact $u, $phase) {
        if (!$u || $u->primaryContactId <= 0 || $u->is_explicitly_disabled()) {
            return $u;
        }
        if ($u->is_cdb_user() && $phase === 1) {
            $u = $this->cdb_user_by_id($u->primaryContactId) ?? $u;
        } else if ($u->is_cdb_user()) {
            $this->prefetch_cdb_user_by_id($u->primaryContactId);
        } else if ($phase === 1) {
            $u = $this->user_by_id($u->primaryContactId) ?? $u;
        } else {
            $this->prefetch_user_by_id($u->primaryContactId);
        }
        return $u;
    }


    // program committee

    /** @return ContactSet */
    function pc_set() {
        if ($this->_pc_set === null) {
            $this->_refresh_user_cache(true, 1);
        }
        return $this->_pc_set;
    }

    private function _postprocess_pc_set() {
        $this->_pc_set = new ContactSet;
        foreach ($this->_user_cache as $u) {
            if ($u !== null && ($u->roles & Contact::ROLE_PCLIKE) !== 0) {
                $this->_pc_set->add_user($u, true);
            }
        }

        // analyze set for ambiguous names, disablement
        $by_name_text = [];
        $expected_by_name_count = 0;
        foreach ($this->_pc_set as $u) {
            if (($name = $u->name()) !== "") {
                $by_name_text[strtolower($name)][] = $u;
                ++$expected_by_name_count;
            }
        }
        if ($expected_by_name_count !== count($by_name_text)) {
            foreach ($by_name_text as $us) {
                if (count($us) === 1) {
                    continue;
                }
                $nlpc = 0;
                foreach ($us as $u) {
                    $nlpc += ($u->roles & Contact::ROLE_PC /* === 1 */);
                }
                foreach ($us as $u) {
                    if ($nlpc > 1 || ($u->roles & Contact::ROLE_PC) === 0) {
                        $u->nameAmbiguous = true;
                    }
                }
            }
        }

        // sort
        $this->_pc_set->sort_by($this->user_comparator());

        // populate other caches
        $this->_pc_members_cache = [];
        $this->_listed_pc_members_cache = null;
        $next_pc_index = 0;
        foreach ($this->_pc_set as $u) {
            if (($u->roles & Contact::ROLE_ANYPC) === 0) {
                continue;
            }
            $u->pc_index = $next_pc_index;
            ++$next_pc_index;
            if (($u->roles & Contact::ROLE_PC) !== 0) {
                if ($this->_listed_pc_members_cache !== null) {
                    $this->_listed_pc_members_cache[$u->contactId] = $u;
                }
            } else if ($this->_listed_pc_members_cache === null) {
                $this->_listed_pc_members_cache = $this->_pc_members_cache;
            }
            $this->_pc_members_cache[$u->contactId] = $u;
        }
    }

    /** PC members, listed and unlisted.
     * @return array<int,Contact> */
    function pc_members() {
        $this->_pc_set || $this->pc_set();
        return $this->_pc_members_cache;
    }

    /** PC members who appear on the PC roster. Only code that renders that
     * roster should ask; everything else wants `pc_members`.
     * @return array<int,Contact> */
    function listed_pc_members() {
        $this->_pc_set || $this->pc_set();
        return $this->_listed_pc_members_cache ?? $this->_pc_members_cache;
    }

    /** @return bool */
    function has_unlisted_pc_members() {
        $this->_pc_set || $this->pc_set();
        return $this->_listed_pc_members_cache !== null;
    }

    /** The PC as this viewer may see it: unlisted PC members are included
     * only for viewers with PC-level visibility.
     * @return array<int,Contact> */
    function viewable_pc_members(Contact $viewer) {
        $roles = $viewer->viewable_roles_mask();
        if (($roles & Contact::ROLE_ANYPC) === Contact::ROLE_ANYPC) {
            return $this->pc_members();
        } else if (($roles & Contact::ROLE_PC) !== 0) {
            return $this->listed_pc_members();
        }
        return [];
    }

    /** @return bool
     * @deprecated
     * @suppress PhanDeprecatedFunction */
    function has_disabled_pc_members() {
        return count($this->pc_members()) !== count($this->enabled_pc_members());
    }

    /** @return array<int,Contact>
     * @deprecated */
    function enabled_pc_members() {
        $pcm = [];
        foreach ($this->pc_members() as $cid => $u) {
            if (!$u->is_disabled())
                $pcm[$cid] = $u;
        }
        return $pcm;
    }

    /** @param int $uid
     * @return ?Contact */
    function pc_member_by_id($uid) {
        $u = $this->pc_set()->get($uid);
        return $u && ($u->roles & Contact::ROLE_ANYPC) !== 0 ? $u : null;
    }

    /** @param int $uid
     * @return ?Contact */
    function pc_member_by_primary_id($uid) {
        $u = $this->pc_set()->get($uid);
        if ($u && ($u->roles & Contact::ROLE_ANYPC) !== 0) {
            return $u;
        }
        foreach ($this->pc_set() as $u) {
            if ($u->primaryContactId === $uid
                && ($u->roles & Contact::ROLE_ANYPC) !== 0)
                return $u;
        }
        return null;
    }

    /** @param string $email
     * @return ?Contact */
    function pc_member_by_email($email) {
        $this->_pc_set || $this->pc_set();
        if ($this->_user_email_cache === null) {
            $this->_ensure_user_email_cache();
        }
        /** @phan-suppress-next-line PhanTypeArraySuspiciousNullable */
        $u = $this->_user_email_cache[strtolower($email)] ?? null;
        return $u && ($u->roles & Contact::ROLE_ANYPC) !== 0 ? $u : null;
    }

    /** @return array<int,Contact> */
    function pc_users() {
        return $this->pc_set()->as_map();
    }

    /** @param int $uid
     * @return ?Contact */
    function pc_user_by_id($uid) {
        return $this->pc_set()->get($uid);
    }

    /** @return array<string,string> */
    private function pc_tagmap() {
        if ($this->_pc_tags_cache !== null) {
            return $this->_pc_tags_cache;
        }
        $this->_pc_tags_cache = [];
        foreach ($this->pc_users() as $u) {
            if ($u->contactTags !== null) {
                foreach (explode(" ", $u->contactTags) as $tv) {
                    list($tag, $unused) = Tagger::unpack($tv);
                    if ($tag) {
                        $this->_pc_tags_cache[strtolower($tag)] = $tag;
                    }
                }
            }
        }
        $this->collator()->asort($this->_pc_tags_cache);
        return $this->_pc_tags_cache;
    }

    /** User tags on PC members. Role tags like `pc` are not included.
     * @return list<string> */
    function pc_tags() {
        return array_values($this->pc_tagmap());
    }

    /** Return true if `$tag` names a set of PC members: a role tag, or a user
     * tag some PC member has.
     * @param string $tag
     * @return bool */
    function pc_tag_exists($tag) {
        $ltag = strtolower($tag);
        return in_array($ltag, Contact::ROLE_TAGS, true)
            || isset(($this->pc_tagmap())[$ltag]);
    }

    /** @return list<string> */
    function viewable_user_tags(Contact $viewer) {
        if ($viewer->privChair) {
            return $this->pc_tags();
        } else if ($viewer->can_view_user_tags()
                   && ($tags = $this->pc_tags())) {
            $t = " " . join("#0 ", $tags) . "#0";
            $t = $this->tags()->censor(TagMap::CENSOR_VIEW, $t, $viewer, null);
            return $t === "" ? [] : explode("#0 ", substr($t, 1, -2));
        }
        return [];
    }


    // contactdb

    /** @param array<string,mixed> $opt
     * @return ?Dbl_ConnectionParams */
    static function contactdb_connection_params($opt) {
        if (($dsn = $opt["contactdbDsn"] ?? null)) {
            return Dbl::parse_connection_params([
                "dsn" => $dsn,
                "dbSocket" => $opt["contactdbSocket"] ?? $opt["dbSocket"] ?? null
            ]);
        }
        return null;
    }

    /** @return ?\mysqli */
    static function main_contactdb() {
        global $Opt;
        if (self::$_cdb === false) {
            $cp = self::contactdb_connection_params(Conf::$main ? Conf::$main->opt : $Opt);
            self::$_cdb = $cp ? $cp->connect() : null;
        }
        return self::$_cdb;
    }

    /** @return Dbl_Result */
    static function main_cdb_qe(...$args) {
        if (($cdb = self::main_contactdb())) {
            return Dbl::do_query_on($cdb, $args, Dbl::F_ERROR);
        }
        return Dbl_Result::make_error();
    }

    /** @return ?\mysqli */
    function contactdb() {
        return self::$_cdb === false ? self::main_contactdb() : self::$_cdb;
    }

    /** @return string */
    function cdb_confuid() {
        return $this->opt["contactdbConfuid"] ?? $this->dbname;
    }

    /** @return int */
    function cdb_confid() {
        if (($confid = $this->opt["contactdbConfid"] ?? null) !== null) {
            return $confid;
        }
        if (($cdb = $this->contactdb())) {
            $confid = Dbl::fetch_ivalue($cdb, "select confid from Conferences where confuid=?", $this->cdb_confuid());
        }
        $this->opt["contactdbConfid"] = $confid ?? -1;
        return $confid ?? -1;
    }

    /** @param ?list<int> $ids
     * @param ?list<string> $emails
     * @return list<Contact> */
    private function _fresh_cdb_user_list($ids, $emails) {
        $cdb = $this->contactdb();
        if (!$cdb || (empty($ids) && empty($emails))) {
            return [];
        }
        $this->call_shutdown_function("CdbUserUpdate");
        $q = "select ContactInfo.*, roles, " . Contact::ROLE_CDBMASK . " role_mask, activity_at";
        if (($confid = $this->opt("contactdbConfid") ?? 0) > 0) {
            $q .= ", ? cdb_confid from ContactInfo left join Roles on (Roles.contactDbId=ContactInfo.contactDbId and Roles.confid=?)";
            $qv = [$confid, $confid];
        } else {
            $q .= ", coalesce(Conferences.confid,-1) cdb_confid from ContactInfo left join Conferences on (Conferences.confuid=?) left join Roles on (Roles.contactDbId=ContactInfo.contactDbId and Roles.confid=Conferences.confid)";
            $qv = [$this->cdb_confuid()];
        }
        $q .= " where ";
        if (!empty($ids)) {
            $q .= "ContactInfo.contactDbId?a";
            $qv[] = $ids;
        }
        if (!empty($emails)) {
            $q .= (empty($ids) ? "" : " or ") . "email?a";
            $qv[] = $emails;
        }
        $result = Dbl::qe($cdb, $q, ...$qv);
        $us = [];
        while (($u = Contact::fetch($result, $this))) {
            if ($confid <= 0 && $u->cdb_confid > 0) {
                $confid = $this->opt["contactdbConfid"] = $u->cdb_confid;
            }
            $us[] = $u;
        }
        Dbl::free($result);
        return $us;
    }

    private function _refresh_cdb_user_cache() {
        $reqids = $reqemails = [];
        $this->_cdb_user_cache = $this->_cdb_user_cache ?? [];
        foreach ($this->_cdb_user_cache_missing as $req) {
            $req = self::clean_user_cache_request($req);
            if ($req !== null
                && !array_key_exists($req, $this->_cdb_user_cache)) {
                $this->_cdb_user_cache[$req] = null;
                if (is_int($req)) {
                    $reqids[] = $req;
                } else {
                    $reqemails[] = $req;
                }
            }
        }
        $this->_cdb_user_cache_missing = null;
        foreach ($this->_fresh_cdb_user_list($reqids, $reqemails) as $u) {
            $this->_cdb_user_cache[$u->contactDbId] = $u;
            $this->_cdb_user_cache[strtolower($u->email)] = $u;
        }
    }

    /** @param int $id
     * @return bool */
    function prefetch_cdb_user_by_id($id) {
        if (array_key_exists($id, $this->_cdb_user_cache ?? [])) {
            return false;
        }
        $this->_cdb_user_cache_missing[] = $id;
        return true;
    }

    /** @param string $email
     * @return bool */
    function prefetch_cdb_user_by_email($email) {
        if (array_key_exists($email, $this->_cdb_user_cache ?? [])) {
            return false;
        }
        $this->_cdb_user_cache_missing[] = $email;
        return true;
    }

    /** @param iterable<string> $emails */
    function prefetch_cdb_users_by_email($emails) {
        $cuc = $this->_cdb_user_cache ?? [];
        foreach ($emails as $email) {
            if (!array_key_exists($email, $cuc)) {
                $this->_cdb_user_cache_missing[] = $email;
            }
        }
    }

    /** @param int $id
     * @return ?Contact */
    function cdb_user_by_id($id) {
        if ($id <= 0) {
            return null;
        }
        if (!array_key_exists($id, $this->_cdb_user_cache ?? [])) {
            $this->_cdb_user_cache_missing[] = $id;
            $this->_refresh_cdb_user_cache();
        }
        return $this->_cdb_user_cache[$id] ?? null;
    }

    /** @param int $id
     * @return ?Contact */
    function fresh_cdb_user_by_id($id) {
        if ($id <= 0) {
            return null;
        }
        $us = $this->_fresh_cdb_user_list([$id], null);
        return $us[0] ?? null;
    }

    /** @param string $email
     * @return ?Contact */
    function cdb_user_by_email($email) {
        if ($email === "" || Contact::is_anonymous_email($email)) {
            return null;
        }
        $lemail = strtolower($email);
        if (!array_key_exists($lemail, $this->_cdb_user_cache ?? [])) {
            $this->_cdb_user_cache_missing[] = $lemail;
            $this->_refresh_cdb_user_cache();
        }
        return $this->_cdb_user_cache[$lemail] ?? null;
    }

    /** @param string $email
     * @return ?Contact */
    function fresh_cdb_user_by_email($email) {
        if ($email === "" || !is_valid_utf8($email)) {
            return null;
        }
        $us = $this->_fresh_cdb_user_list(null, [$email]);
        return $us[0] ?? null;
    }

    /** @param string $email
     * @return Contact */
    function checked_cdb_user_by_email($email) {
        $acct = $this->fresh_cdb_user_by_email($email);
        if (!$acct) {
            throw new Exception("Contact::checked_cdb_user_by_email({$email}) failed");
        }
        return $acct;
    }

    const CDB_UPDATE_ROLES = 0;
    const CDB_UPDATE_PROFILE = 1;
    const CDB_UPDATE_PLACEHOLDER = 2;
    const CDB_UPDATE_CONFIRMED = 3;

    /** @param Contact $user
     * @param 0|1|2|3 $type */
    function register_cdb_user_update($user, $type) {
        $this->register_shutdown_function("CdbUserUpdate")->add($user, $type);
    }


    // settings

    /** @param string $name
     * @param string $existsq
     * @param int $adding */
    private function update_setting_exists($name, $existsq, $adding) {
        if ($adding >= 0) {
            $this->qe_raw("insert into Settings (name, value) select '{$name}', 1 from dual where {$existsq} on duplicate key update value=1");
        }
        if ($adding <= 0) {
            $this->qe_raw("delete from Settings where name='{$name}' and not ({$existsq})");
        }
        $this->settings[$name] = (int) $this->fetch_ivalue("select value from Settings where name='{$name}'");
    }

    // update the 'papersub' setting: are there any submitted papers?
    /** @param int $adding */
    function update_papersub_setting($adding) {
        if (($this->setting("no_papersub") ?? 0) <= 0 ? $adding <= 0 : $adding >= 0) {
            $this->update_setting_exists("no_papersub", "not exists (select * from Paper where timeSubmitted>0)", -$adding);
        }
    }

    /** @param int $adding */
    function update_paperacc_setting($adding) {
        if (($this->setting("paperacc") ?? 0) <= 0 ? $adding >= 0 : $adding <= 0) {
            $this->update_setting_exists("paperacc", "exists (select * from Paper where outcome>0 and timeSubmitted>0)", $adding);
        }
    }

    /** @param int $adding */
    function update_rev_tokens_setting($adding) {
        if (($this->setting("rev_tokens") ?? 0) === -1) {
            $adding = 0;
        }
        if (($this->setting("rev_tokens") ?? 0) <= 0 ? $adding >= 0 : $adding <= 0) {
            $this->update_setting_exists("rev_tokens", "exists (select * from PaperReview where reviewToken!=0)", $adding);
        }
    }

    /** @param int $pid
     * @param int $cid
     * @return null|-1|0|1 */
    function compute_secondary_review_needs_submit($pid, $cid) {
        $secondary = REVIEW_SECONDARY;
        $row = Dbl::fetch_first_row($this->qe("select sum(reviewType={$secondary} and contactId={$cid} and reviewSubmitted<=0), sum(reviewType>0 and reviewType<{$secondary} and requestedBy={$cid} and reviewSubmitted>0), sum(reviewType>0 and reviewType<{$secondary} and requestedBy={$cid}) from PaperReview where paperId={$pid}"));
        if (!$row || !$row[0]) {
            return null;
        } else if ($row[1]) {
            return 0;
        }
        return $row[2] ? -1 : 1;
    }

    /** @param int $pid
     * @param int $cid
     * @param 2|1|0|-1|-2 $direction */
    function update_review_delegation($pid, $cid, $direction) {
        if ($cid <= 0) {
            // do nothing
        } else if ($direction === 2) {
            $this->qe("update PaperReview set reviewNeedsSubmit=0 where paperId=? and reviewType=" . REVIEW_SECONDARY . " and contactId=?", $pid, $cid);
        } else if ($direction === 1) {
            $this->qe("update PaperReview set reviewNeedsSubmit=-1 where paperId=? and reviewType=" . REVIEW_SECONDARY . " and contactId=? and reviewNeedsSubmit=1", $pid, $cid);
        } else {
            $rns = $this->compute_secondary_review_needs_submit($pid, $cid);
            if ($rns === null
                || ($direction === -1 && $rns === 0)
                || ($direction === -2 && $rns === 1)) {
                return;
            }
            $this->qe("update PaperReview set reviewNeedsSubmit=if(reviewSubmitted,0,?) where paperId=? and reviewType=" . REVIEW_SECONDARY . " and contactId=?", $rns, $pid, $cid);
        }
    }

    /** @param int $adding */
    function update_paperlead_setting($adding) {
        if (($this->setting("paperlead") ?? 0) <= 0 ? $adding >= 0 : $adding <= 0) {
            $this->update_setting_exists("paperlead", "exists (select * from Paper where leadContactId>0 or shepherdContactId>0)", $adding);
        }
    }

    /** @param int $adding */
    function update_papermanager_setting($adding) {
        if (($this->setting("papermanager") ?? 0) <= 0 ? $adding >= 0 : $adding <= 0) {
            $this->update_setting_exists("papermanager", "exists (select * from Paper where managerContactId>0)", $adding);
        }
    }

    /** @param int $adding */
    function update_metareviews_setting($adding) {
        if (($this->setting("metareviews") ?? 0) <= 0 ? $adding >= 0 : $adding <= 0) {
            $this->update_setting_exists("metareviews", "exists (select * from PaperReview where reviewType=" . REVIEW_META . ")", $adding);
        }
    }

    /** @param null|int|list<int>|PaperInfo $paper
     * @param ?int $about */
    function update_automatic_tags($paper = null, $about = null) {
        if (($this->_permbits & self::PB_UPDATING_AUTOMATIC_TAGS)
            || $this->_setting_lock) {
            return;
        }
        $this->invalidate_mcache();
        if (!($this->_permbits & self::PB_HAS_AUTOMATIC_TAGS)) {
            return;
        }
        $csv = ["paper,tag,tag value"];
        if ($paper === null) {
            foreach ($this->tags()->entries_having(TagInfo::TF_AUTOMATIC) as $dt) {
                $csv[] = CsvGenerator::quote("storedtag:{$dt->tag}") . "," . CsvGenerator::quote($dt->tag) . ",clear";
                $csv[] = CsvGenerator::quote($dt->automatic_search()) . "," . CsvGenerator::quote($dt->tag) . "," . CsvGenerator::quote($dt->automatic_formula_expression());
            }
        } else if (!empty($paper)) {
            if (is_int($paper)) {
                $pids = [$paper];
            } else if (is_object($paper)) {
                $pids = [$paper->paperId];
            } else {
                $pids = $paper;
            }
            $sqi = new SearchQueryInfo($this->root_user(), SearchQueryInfo::CTX_ANY);
            foreach ($this->tags()->entries_having(TagInfo::TF_AUTOMATIC) as $dt) {
                $dt->automatic_search_term()->sqlexpr($sqi);
            }
            $sqi->query_options["paperId"] = $pids;
            $rowset = $this->paper_set($sqi->query_options);
            foreach ($this->tags()->entries_having(TagInfo::TF_AUTOMATIC) as $dt) {
                $fexpr = $dt->automatic_formula_expression();
                foreach ($rowset as $prow) {
                    $test = $dt->automatic_search_term()->test($prow, null);
                    $value = $prow->tag_value($dt->tag);
                    if ($test
                        ? $fexpr !== "0" || $value !== 0.0
                        : $value !== null) {
                        $csv[] = "{$prow->paperId}," . CsvGenerator::quote($dt->tag) . "," . ($test ? CsvGenerator::quote($fexpr) : "clear");
                    }
                }
            }
        }
        $this->_update_automatic_tags_csv($csv);
    }

    /** @param list<string> $csv */
    function _update_automatic_tags_csv($csv) {
        if (count($csv) <= 1) {
            return;
        }
        $this->_permbits |= self::PB_UPDATING_AUTOMATIC_TAGS;
        $aset = new AssignmentSet($this->root_user());
        $aset->set_override_conflicts(true);
        $aset->set_search_type("all");
        $aset->parse($csv);
        $aset->execute();
        $this->_permbits &= ~self::PB_UPDATING_AUTOMATIC_TAGS;
    }

    /** @return bool */
    function is_updating_automatic_tags() {
        return ($this->_permbits & self::PB_UPDATING_AUTOMATIC_TAGS) !== 0;
    }

    /** @param bool $x
     * @return bool */
    function set_updating_automatic_tags($x) {
        $r = $this->is_updating_automatic_tags();
        $this->_permbits = ($this->_permbits & ~self::PB_UPDATING_AUTOMATIC_TAGS)
            | ($x ? self::PB_UPDATING_AUTOMATIC_TAGS : 0);
        return $r;
    }


    /** @param int $n
     * @return bool */
    function update_schema_version($n) {
        if (!$n) {
            $n = $this->fetch_ivalue("select value from Settings where name='allowPaperOption'");
        }
        if ($n && $this->ql_ok("update Settings set value=? where name='allowPaperOption'", $n)) {
            $this->sversion = $this->settings["allowPaperOption"] = $n;
            return true;
        }
        return false;
    }

    /** @param 'all'|'autosearch'|'rf'|'tags'|'cdb'|'users'|'cdb_users'|'pc'|'options'|'linked_users'|'named_searches' ...$caches */
    function invalidate_caches(...$caches) {
        if (self::$no_invalidate_caches) {
            return;
        }
        if (count($caches) === 1 && is_array($caches[0])) { // XXX backward compat
            $caches = array_keys($caches[0]);
        }
        $all = empty($caches) || in_array("all", $caches, true);
        $users = $all || in_array("users", $caches, true);
        $cdb = in_array("cdb", $caches, true);
        if ($all || in_array("pc", $caches, true) || $users) {
            $this->_pc_set = null;
            $this->_pc_members_cache = $this->_listed_pc_members_cache = $this->_pc_tags_cache = null;
            $this->_user_cache = $this->_user_email_cache = null;
        }
        if ($all || $users || $cdb || in_array("cdb_users", $caches, true)) {
            $this->_cdb_user_cache = null;
        }
        if ($cdb) {
            unset($this->opt["contactdbConfid"]);
            self::$_cdb = false;
        }
        if ($all || $users || in_array("linked_users", $caches, true)) {
            $this->_linked_user_cache = null;
        }
        // NB All setting-related caches cleared here should also be cleared
        // in refresh_settings().
        if ($all || in_array("options", $caches, true)) {
            $this->_paper_opts->invalidate_options();
            $this->_formatspec_cache = [];
            $this->_abbrev_matcher = null;
            $this->_topic_set = null;
        }
        if ($all || in_array("rf", $caches, true)) {
            $this->_review_form = null;
            $this->_defined_rounds = null;
            $this->_abbrev_matcher = null;
        }
        if ($all || in_array("tags", $caches, true)) {
            $this->_tag_map = null;
        }
        if ($all || in_array("named_searches", $caches, true)) {
            $this->_named_searches = null;
        }
        if ($all) {
            $this->_paper_user_options = null;
            $this->_search_keyword_base = null;
            $this->_formula_function_base = null;
            $this->_assignment_parsers = null;
            Contact::update_rights();
        }
        if (in_array("autosearch", $caches, true)) {
            $this->update_automatic_tags();
        }
    }


    // times

    /** @return DateTimeZone */
    function timezone() {
        if ($this->_dtz === null) {
            $this->_dtz = timezone_open($this->opt["timezone"] ?? date_default_timezone_get());
        }
        return $this->_dtz;
    }

    /** @param int|float $t
     * @param string $format
     * @return string */
    function format_time($t, $format) {
        if ($this !== self::$main && !$this->_dtz && isset($this->opt["timezone"])) {
            $this->timezone();
        }
        if ($this->_dtz) {
            $dt = new DateTime("@" . (int) $t);
            $dt->setTimeZone($this->_dtz);
            return $dt->format($format);
        } else {
            return date($format, $t);
        }
    }

    /** @param int|float $t
     * @param 'zone'|'short'|'obscure'|'timestamp'|'long' $type
     * @return string */
    private function _date_unparse($t, $type) {
        if (!$this->_date_format_initialized) {
            if (!isset($this->opt["time24hour"]) && isset($this->opt["time24Hour"])) {
                $this->opt["time24hour"] = $this->opt["time24Hour"];
            }
            if (!isset($this->opt["dateFormatLong"]) && isset($this->opt["dateFormat"])) {
                $this->opt["dateFormatLong"] = $this->opt["dateFormat"];
            }
            if (!isset($this->opt["dateFormat"])) {
                $this->opt["dateFormat"] = ($this->opt["time24hour"] ?? false) ? "M j, Y, H:i:s" : "M j, Y, g:i:s A";
            }
            if (!isset($this->opt["dateFormatLong"])) {
                $this->opt["dateFormatLong"] = "l " . $this->opt["dateFormat"];
            }
            if (!isset($this->opt["dateFormatObscure"])) {
                $this->opt["dateFormatObscure"] = "M j, Y";
            }
            if (!isset($this->opt["timestampFormat"])) {
                $this->opt["timestampFormat"] = $this->opt["dateFormat"];
            }
            if (!isset($this->opt["dateFormatSimplifier"])) {
                $this->opt["dateFormatSimplifier"] = ($this->opt["time24hour"] ?? false) ? "/:00(?!:)/" : "/:00(?::00|)(?= ?[AaPp][Mm])/";
            }
            $this->_date_format_initialized = true;
        }
        if ($type === "timestamp") {
            $f = $this->opt["timestampFormat"];
        } else if ($type === "obscure") {
            $f = $this->opt["dateFormatObscure"];
        } else if ($type === "long") {
            $f = $this->opt["dateFormatLong"];
        } else if ($type === "zone") {
            $f = "T";
        } else {
            $f = $this->opt["dateFormat"];
        }
        return $this->format_time($t, $f);
    }

    /** @param int|float $value
     * @return string */
    private function _unparse_timezone($value) {
        $z = $this->opt["dateFormatTimezone"] ?? null;
        if ($z === null) {
            $z = $this->_date_unparse($value, "zone");
            if ($z === "-12") {
                $z = "AoE";
            } else if ($z && ($z[0] === "+" || $z[0] === "-")) {
                $z = "UTC" . $z;
            }
        }
        return $z;
    }

    /** @param int $value
     * @param bool $include_zone
     * @return string */
    function parseableTime($value, $include_zone) {
        $d = $this->_date_unparse($value, "short");
        if ($this->opt["dateFormatSimplifier"]) {
            $d = preg_replace($this->opt["dateFormatSimplifier"], "", $d);
        }
        if ($include_zone && ($z = $this->_unparse_timezone($value))) {
            $d .= " {$z}";
        }
        return $d;
    }

    /** @param string $d
     * @param ?int $reference
     * @return int|float|false */
    function parse_time($d, $reference = null) {
        $reference = $reference ?? Conf::$now;
        if (!isset($this->opt["dateFormatTimezoneRemover"])) {
            $x = [];
            if (function_exists("timezone_abbreviations_list")) {
                $mytz = date_default_timezone_get();
                foreach (timezone_abbreviations_list() as $tzname => $tzinfo) {
                    foreach ($tzinfo as $tz) {
                        if ($tz["timezone_id"] == $mytz) {
                            $x[] = preg_quote($tzname);
                        }
                    }
                }
            }
            if (empty($x)) {
                $x[] = preg_quote($this->_unparse_timezone($reference));
            }
            $this->opt["dateFormatTimezoneRemover"] =
                "/(?:\\s|\\A)(?:" . join("|", $x) . ")(?=\\s|\\z)/i";
        }
        if ($this->opt["dateFormatTimezoneRemover"]) {
            $d = preg_replace($this->opt["dateFormatTimezoneRemover"], "", $d);
        }
        $d = trim($d);
        if (strlen($d) > 200) {
            // no valid time is this long; avoid superlinear `strtotime` behavior
            return false;
        }
        if (str_ends_with($d, " ago")) {
            [$y, $m, $s] = SettingParser::parse_duration_yms(substr($d, 0, -4));
            if ($y === null) {
                return false;
            }
            if ($y > 0 || $m > 0) {
                $reference = strtotime("{$y} years {$m} months ago", $reference);
            }
            return $reference - $s;
        }
        if (!preg_match('/\A(.*)\b(utc(?=[-+])|aoe(?=\s|\z))(.*)\z/i', $d, $m)) {
            return strtotime($d, $reference);
        }
        if (strcasecmp($m[2], "aoe") !== 0) {
            return strtotime($m[1] . "GMT" . $m[3], $reference);
        }
        $t = strtotime($m[1] . "GMT-1200" . $m[3], $reference);
        if ($t !== false
            && $t % 86400 == 43200
            && ($tx = strtotime($m[1] . " T23:59:59 GMT-1200" . $m[3], $reference)) === $t + 86399) {
            return $tx;
        }
        return $t;
    }

    // NB must return HTML-safe plaintext
    /** @param int $timestamp
     * @param 'long'|'timestamp'|'obscure' $type
     * @return string */
    private function unparse_time_as($timestamp, $type) {
        if ($timestamp <= 0) {
            return "N/A";
        }
        $t = $this->_date_unparse($timestamp, $type);
        if ($this->opt["dateFormatSimplifier"]) {
            $t = preg_replace($this->opt["dateFormatSimplifier"], "", $t);
        }
        if ($type !== "obscure" && ($z = $this->_unparse_timezone($timestamp))) {
            $t .= " {$z}";
        }
        return $t;
    }

    /** @param int|float|null $timestamp
     * @return ?int */
    function obscure_time($timestamp) {
        if ($timestamp !== null) {
            $timestamp = (int) ($timestamp + 0.5);
        }
        if ($timestamp > 0) {
            $offset = 0;
            if (($zone = $this->timezone())) {
                $offset = $zone->getOffset(new DateTimeImmutable("@{$timestamp}")); // XXX createFromTimestmap available only as of PHP 8.4
            }
            $timestamp += 43200 - ($timestamp + $offset) % 86400;
        }
        return $timestamp;
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time_long($timestamp) {
        return $this->unparse_time_as($timestamp, "long");
    }

    /** @param int $timestamp
     * @param string $suffix
     * @return string */
    function unparse_time_with_local_span($timestamp, $suffix = "") {
        $s = $this->unparse_time_as($timestamp, "long");
        return "<span class=\"need-usertime\" data-ts=\"{$timestamp}\">{$s}{$suffix}</span>";
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time($timestamp) {
        return $this->unparse_time_as($timestamp, "timestamp");
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time_obscure($timestamp) {
        return $this->unparse_time_as($timestamp, "obscure");
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time_point($timestamp) {
        return $this->format_time($timestamp, "M j, Y");
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time_log($timestamp) {
        return $this->format_time($timestamp, "Y-m-d H:i:s O");
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time_iso($timestamp) {
        return $this->format_time($timestamp, "Ymd\\THis");
    }

    /** @param int $timestamp
     * @return string */
    function unparse_time_iso8601($timestamp) {
        return $this->format_time($timestamp, "c");
    }

    /** @param int $timestamp
     * @param int $reference
     * @return string */
    function unparse_time_relative($timestamp, $reference = 0, $format = 0) {
        $reference = $reference ? : Conf::$now;
        $d = abs($timestamp - $reference);
        if ($d >= 5227200) {
            if (!($format & 1)) {
                return ($format & 8 ? "on " : "") . $this->_date_unparse($timestamp, "obscure");
            }
            $unit = 5;
        } else if ($d >= 259200) {
            $unit = 4;
        } else if ($d >= 28800) {
            $unit = 3;
        } else if ($d >= 3630) {
            $unit = 2;
        } else if ($d >= 180.5) {
            $unit = 1;
        } else if ($d >= 1) {
            $unit = 0;
        } else {
            return "now";
        }
        $units = [1, 60, 1800, 3600, 86400, 604800];
        $x = $units[$unit];
        $d = ceil(($d - $x / 2) / $x);
        if ($unit === 2) {
            $d /= 2;
        }
        if ($format & 4) {
            $d .= substr("smhhdw", $unit, 1);
        } else {
            $unit_names = ["second", "minute", "hour", "hour", "day", "week"];
            $d .= " " . $unit_names[$unit] . ($d == 1 ? "" : "s");
        }
        if ($format & 2) {
            return $d;
        }
        return $timestamp < $reference ? $d . " ago" : "in " . $d;
    }

    /** @param string $lo
     * @param ?int $time
     * @return bool */
    function time_after_setting($lo, $time = null) {
        $time = $time ?? Conf::$now;
        $t = $this->settings[$lo] ?? 0;
        return $t > 0 && $time >= $t;
    }


    /** @return bool */
    function has_named_submission_rounds() {
        return isset($this->settingTexts["submission_rounds"]);
    }

    /** @return SubmissionRound */
    function unnamed_submission_round() {
        if (!$this->_main_sub_round) {
            $this->_main_sub_round = SubmissionRound::make_main($this);
        }
        return $this->_main_sub_round;
    }

    /** @return list<SubmissionRound> */
    function submission_round_list() {
        if ($this->_sub_rounds === null) {
            $this->_sub_rounds = [];
            $main_sr = $this->unnamed_submission_round();
            if (($t = $this->settingTexts["submission_rounds"] ?? null)
                && ($j = json_decode($t))
                && is_array($j)) {
                foreach ($j as $jx) {
                    if (($sr = SubmissionRound::make_json($jx, $main_sr, $this)))
                        $this->_sub_rounds[] = $sr;
                }
            }
            $this->_sub_rounds[] = $main_sr;
        }
        return $this->_sub_rounds;
    }

    /** @param ?string $t
     * @param bool $extended
     * @return ?SubmissionRound */
    function submission_round_by_tag($t, $extended = false) {
        if ($t === null || $t === "") {
            return $this->unnamed_submission_round();
        }
        foreach ($this->submission_round_list() as $sr) {
            if (strcasecmp($t, $sr->tag) === 0)
                return $sr;
        }
        if (strcasecmp($t, "unnamed") === 0
            || strcasecmp($t, "none") === 0
            || ($extended && strcasecmp($t, "undefined") === 0)
            || ($extended && strcasecmp($t, "default") === 0)) {
            return $this->unnamed_submission_round();
        }
        return null;
    }

    /** @return bool */
    function allow_final_versions() {
        return $this->setting("final_open") > 0;
    }
    /** @return bool */
    function time_some_author_view_review() {
        return $this->any_response_open || $this->_au_seerev;
    }
    /** @return bool */
    function time_some_author_view_decision() {
        return $this->_au_seedec !== null;
    }
    /** @return bool */
    function time_all_author_view_decision() {
        return $this->_au_seedec instanceof True_SearchTerm;
    }
    /** @param bool $pc
     * @param bool $conflicted
     * @return bool */
    function time_reviewer_view_decision($pc, $conflicted) {
        $sd = $this->settings["seedec"] ?? 0;
        return $sd > 0
            && ($sd !== Conf::SEEDEC_NCREV || !$conflicted)
            && ($pc || ($this->settings["viewrev_ext"] ?? 0) >= 0);
    }
    /** @return bool */
    function time_review_open() {
        return ($this->_permbits & self::PB_REVIEW_OPEN) !== 0;
    }
    /** Return the review flags that mark a review as live. A review is a
     * ghost if none of its rflags are in this mask. While reviewing is open,
     * ghosts are reviews without `RF_LIVE`; otherwise, ghosts are empty
     * reviews.
     * @return int */
    function ghost_review_flags() {
        return $this->time_review_open() ? ReviewInfo::RF_LIVE : ReviewInfo::RFM_NONEMPTY;
    }
    /** @return bool */
    function allow_self_assignment() {
        return ($this->_permbits & self::PB_REVIEW_SELF_ASSIGN) !== 0;
    }
    /** @param ?int $round
     * @param bool|int $reviewType
     * @param bool $hard
     * @return string */
    function review_deadline_name($round, $reviewType, $hard) {
        $isPC = is_bool($reviewType) ? $reviewType : $reviewType >= REVIEW_PC;
        if ($round === null) {
            $round = $this->assignment_round(!$isPC);
        } else if (is_object($round)) { /* XXX backward compat */
            $round = $round->reviewRound ? : 0;
        }
        return ($isPC ? "pcrev_" : "extrev_") . ($hard ? "hard" : "soft")
            . ($round ? "_{$round}" : "");
    }
    /** @param ?int $round
     * @param bool|int $reviewType
     * @param bool $hard
     * @return int */
    function review_deadline($round, $reviewType, $hard) {
        $dn = $this->review_deadline_name($round, $reviewType, $hard);
        $dv = $this->settings[$dn] ?? null;
        if ($dv === null && str_starts_with($dn, "extrev_")) {
            $dv = $this->settings["pcrev_" . substr($dn, 7)] ?? null;
        }
        return $dv ?? 0;
    }
    /** @param ?int $round
     * @param bool|int $reviewType
     * @param bool $hard
     * @return bool */
    function missed_review_deadline($round, $reviewType, $hard) {
        if (!$this->time_review_open()) {
            return true;
        }
        $dv = $this->review_deadline($round, $reviewType, $hard);
        return $dv > 0 && $dv < Conf::$now;
    }
    /** @param ?int $round
     * @param bool|int $reviewType
     * @param bool $hard
     * @return bool */
    function time_review($round, $reviewType, $hard) {
        return !$this->missed_review_deadline($round, $reviewType, $hard);
    }

    /** @return bool */
    function timePCReviewPreferences() {
        return ($this->_permbits & self::PB_EDIT_REVPREF) !== 0
            && ($this->can_pc_view_some_incomplete()
                || $this->has_any_submitted());
    }

    /** @return bool */
    function allow_pc_edit_preference() {
        return ($this->_permbits & self::PB_EDIT_REVPREF) !== 0;
    }

    /** @return bool */
    function allow_conflicted_pc_view() {
        return ($this->_permbits & self::PB_HIDE_CONFLICT_SUB) === 0;
    }
    /** @param bool $pdf
     * @return bool */
    function time_pc_view(PaperInfo $prow, $pdf) {
        if ($prow->timeSubmitted > 0) {
            return !$pdf
                || ($this->_permbits & self::PB_ALL_PDF_VIEWABLE) !== 0
                || $prow->submission_round()->pdf_viewable;
        } else if ($prow->timeWithdrawn <= 0) {
            return !$pdf
                && ($this->_permbits & self::PB_SOME_INCOMPLETE_VIEWABLE) !== 0
                && $prow->submission_round()->incomplete_viewable;
        }
        return false;
    }
    /** @param bool $pc
     * @return bool */
    function time_some_reviewer_view_authors($pc) {
        return $this->submission_blindness() !== self::BLIND_ALWAYS
            || (($pc || ($this->setting("viewrev_ext") ?? 0) >= 0)
                && $this->has_any_accepted()
                && $this->time_some_author_view_decision()
                && !$this->setting("seedec_hideau"));
    }

    /** @return int */
    function submission_blindness() {
        return $this->settings["sub_blind"];
    }
    /** @return bool */
    function subBlindAlways() {
        return $this->settings["sub_blind"] === self::BLIND_ALWAYS;
    }

    /** @param ?bool $rrow_blind
     * @return bool */
    function is_review_blind($rrow_blind) {
        $rb = $this->settings["rev_blind"];
        if ($rb === self::BLIND_NEVER) {
            return false;
        } else if ($rb !== self::BLIND_OPTIONAL) {
            return true;
        }
        return $rrow_blind !== false;
    }
    /** @return int */
    function review_blindness() {
        return $this->settings["rev_blind"];
    }
    /** @return bool */
    function time_some_external_reviewer_view_comment() {
        return ($this->settings["viewrev_ext"] ?? 0) >= 0
            && (($this->settings["cmt_revid"] ?? 0) > 0
                || ($this->settings["viewrevid_ext"] ?? 0) >= 0);
    }

    /** @return 0|-1|1 */
    function review_ratings() {
        $rs = $this->settings["rev_ratings"] ?? 0;
        return $rs > 1 ? -1 : $rs;
    }

    /** @return 0|-1|1 */
    function review_ratings_visible() {
        if ($this->review_ratings() < 0) {
            return -1;
        }
        return $this->settings["rev_seeratings"] ?? 0;
    }

    /** @return bool */
    function has_any_submitted() {
        return !($this->settings["no_papersub"] ?? false);
    }
    /** @return bool */
    function has_any_accepted() {
        return !!($this->settings["paperacc"] ?? false);
    }

    /** @return array{int,int} */
    function count_submitted_accepted() {
        $dlt = $this->setting("sub_sub");
        $result = $this->qe("select outcome, count(paperId) from Paper where timeSubmitted>0 " . ($dlt ? "or (timeSubmitted=-100 and timeWithdrawn>=$dlt) " : "") . "group by outcome");
        $n = $nyes = 0;
        while (($row = $result->fetch_row())) {
            $n += $row[1];
            if ($row[0] > 0) {
                $nyes += $row[1];
            }
        }
        Dbl::free($result);
        return [$n, $nyes];
    }

    /** @return bool */
    function has_any_lead_or_shepherd() {
        return !!($this->settings["paperlead"] ?? false);
    }

    /** @return bool */
    function has_any_manager() {
        return ($this->_track_sensitivity & Track::FM_ADMIN) !== 0
            || !!($this->settings["papermanager"] ?? false);
    }

    /** @return bool */
    function has_any_explicit_manager() {
        return !!($this->settings["papermanager"] ?? false);
    }

    /** @return bool */
    function has_any_metareviews() {
        return !!($this->settings["metareviews"] ?? false);
    }

    /** @return bool */
    function can_pc_view_some_incomplete() {
        return ($this->_permbits & self::PB_SOME_INCOMPLETE_VIEWABLE) !== 0;
    }

    /** @return bool */
    function can_pc_view_all_incomplete() {
        return ($this->_permbits & self::PB_ALL_INCOMPLETE_VIEWABLE) !== 0;
    }


    /** @return string */
    function baseurl() {
        $u = $this->opt["paperSite"] ?? "";
        if ($u === ""
            && $this === Conf::$main
            && ($nav = Navigation::get())
            && $nav->server !== null) {
            $u = $nav->server . $nav->base_path;
        }
        if ($u === "") {
            $u = $this->opt["defaultPaperSite"] ?? "";
        }
        if ($u === ""
            && !$this->contactdb()
            && !$this->opt("chairHidePasswords")) {
            $u = $this->opt["observedPaperSite"] ?? "";
        }
        while (str_ends_with($u, "/")) {
            $u = substr($u, 0, -1);
        }
        return $u;
    }

    /** @return ?string */
    function safe_baseurl() {
        $u = $this->opt["paperSite"] ?? "";
        if ($u === "") {
            $u = $this->opt["defaultPaperSite"] ?? "";
        }
        if ($u === ""
            && !$this->contactdb()
            && !$this->opt("chairHidePasswords")) {
            $u = $this->opt["observedPaperSite"] ?? "";
        }
        while (str_ends_with($u, "/")) {
            $u = substr($u, 0, -1);
        }
        return $u !== "" ? $u : null;
    }

    /** @param NavigationState $nav
     * @param ?string $url */
    function set_site_path_relative($nav, $url) {
        $old_baseurl = $nav->base_path_relative;
        $nav->set_site_path_relative($url);
        if ($this->_assets_url === $old_baseurl) {
            $this->_assets_url = $nav->base_path_relative;
            Ht::$img_base = $this->_assets_url . "images/";
        }
        if ($this->_script_assets_site) {
            $this->_script_assets_url = $nav->base_path_relative;
        }
        Ht::$icons_url = $nav->base_path_relative . $this->decorate_asset_filename("images/icons.svg");
    }

    const HOTURL_RAW = 0;              // XXX backward compatibility
    const HOTURL_POST = 2;             // include `post=` CSRF token
    const HOTURL_ABSOLUTE = 4;         // generate absolute URL
    const HOTURL_SITEREL = 8;          // generate site-relative URL (no `../../`)
    const HOTURL_SITE_RELATIVE = 8;
    const HOTURL_SERVERREL = 16;       // generate server-relative URL (start with sitepath)
    const HOTURL_NO_DEFAULTS = 32;     // do not include user default params
    const HOTURL_REDIRECTABLE = 64;    // in qrequrl, use `redirect` parameter if safe
    const HOTURL_MAYBE_POST = 128;     // include `post=` CSRF token if exists
    const HOTURL_PLACEHOLDERS = 256;   // do not encode `{{PLACEHOLDER}}` strings (for mail templates)
    const HOTURL_SAFE_ABSOLUTE = 512;  // generate URL using `safe_baseurl()` (or "")

    /** Return a URL for `$page`. With `HOTURL_SAFE_ABSOLUTE`, or for a `Conf`
     * other than `Conf::$main`, the URL is based on `safe_baseurl()`; if the
     * site has no safe base URL, the result is "". Callers that must tell the
     * difference should check `safe_baseurl()` first.
     * @param string $page
     * @param ?array $params
     * @param int $flags
     * @return string */
    function hoturl($page, $params = null, $flags = 0) {
        if (is_string($params)) {
            error_log("hoturl \$params is string at " . debug_string_backtrace());
            parse_str($params, $xparams);
            $params = $xparams;
        }
        $qreq = Qrequest::$main_request;
        if (str_starts_with($page, "=")) {
            if ($page[1] === "?") {
                $flags |= self::HOTURL_MAYBE_POST;
                $page = substr($page, 2);
            } else {
                $page = substr($page, 1);
            }
            $flags |= self::HOTURL_POST;
        }
        $pm = [];
        foreach ($params ?? [] as $k => $v) {
            if ($v !== null) {
                $pm[$k] = $v;
            }
        }
        if (($flags & self::HOTURL_NO_DEFAULTS) === 0
            && $qreq
            && $qreq->user()) {
            foreach ($qreq->user()->hoturl_defaults() as $k => $v) {
                if (!array_key_exists($k, $params ?? [])) {
                    $pm[$k] = $v;
                }
            }
        }
        $fragment = "";
        if (isset($pm["#"])) {
            $fragment = "#" . $pm["#"];
            unset($pm["#"]);
        }
        if (($flags & (self::HOTURL_POST | self::HOTURL_MAYBE_POST)) !== 0) {
            if (($flags & self::HOTURL_MAYBE_POST) !== 0) {
                $post = $qreq->maybe_post_value();
            } else {
                $post = $qreq->post_value();
            }
            $pm["post"] = $post;
        }
        // append forceShow to links to same paper if appropriate
        $is_paper_page = in_array($page, ["paper", "review", "assign"], true);
        if ($is_paper_page
            && $qreq
            && ($paper = $qreq->paper())
            && $paper->conf === $this
            && Contact::$main_user
            && Contact::$main_user->conf === $this
            && Contact::$main_user->is_admin($paper)
            && $paper->has_conflict(Contact::$main_user)
            && ($pm["p"] ?? null) == (string) $paper->paperId
            && !array_key_exists("forceShow", $params)) {
            $pm["forceShow"] = 1;
        }
        // create slash-based URLs if appropriate
        $tp = "";
        if ($params) {
            if ($is_paper_page) {
                if (isset($pm["p"])
                    && (is_int($pm["p"])
                        || ctype_digit($pm["p"])
                        || $pm["p"] === "new"
                        || (($flags & self::HOTURL_PLACEHOLDERS) !== 0
                            && preg_match('/\A(?:%\w++%|\{\{\w++\}\})\z/', $pm["p"])))) {
                    $pid = (string) $pm["p"];
                    $tp = "/" . $pid;
                    unset($pm["p"]);
                    if ($page === "review"
                        && isset($pm["r"])
                        && str_starts_with($pm["r"], $pid)
                        && preg_match('/\G([A-Z]++|r\d++|rnew)\z/', $pm["r"], $m, 0, strlen($pid))) {
                        $tp .= $m[1];
                        unset($pm["r"]);
                    } else if ($page === "paper"
                               && isset($pm["m"])
                               && ctype_alnum($pm["m"])) {
                        $tp .= "/" . $pm["m"];
                        unset($pm["m"]);
                    }
                }
            } else if ($page === "help" || $page === "users") {
                if (isset($pm["t"])
                    && ctype_alnum($pm["t"])) {
                    $tp = "/" . $pm["t"];
                    unset($pm["t"]);
                }
            } else if ($page === "settings" || $page === "graph") {
                if (isset($pm["group"])
                    && ctype_alnum($pm["group"])) {
                    $tp = "/" . $pm["group"];
                    unset($pm["group"]);
                }
            } else if ($page === "doc") {
                if (isset($pm["file"])) {
                    $tp = "/" . str_replace("%2F", "/", rawurlencode($pm["file"]));
                    unset($pm["file"]);
                }
            } else if ($page === "profile") {
                if (isset($pm["u"])
                    && strpos($pm["u"], "/") === false) {
                    $tp = "/" . rawurlencode($pm["u"]);
                    unset($pm["u"]);
                }
                if (isset($pm["t"])
                    && ctype_alnum($pm["t"])) {
                    $tp .= "/" . $pm["t"];
                    unset($pm["t"]);
                }
            } else if ($page === "api") {
                if (isset($pm["fn"])
                    && preg_match('/\A\w++\z/', $pm["fn"])) {
                    if (isset($pm["p"])
                        && (is_int($pm["p"]) || ctype_digit($pm["p"]))) {
                        $tp = "/" . $pm["p"];
                        unset($pm["p"]);
                    }
                    $tp .= "/" . $pm["fn"];
                    unset($pm["fn"]);
                }
            }
            if (isset($pm["__PATH__"])) {
                $path = "/" . str_replace("%2F", "/", rawurlencode($pm["__PATH__"]));
                if ($tp === "" || $tp === $path) {
                    $tp = $path;
                    unset($pm["__PATH__"]);
                }
            }
        }
        // prepare $t; insert php_suffix before any slash in the page
        $t = $page;
        $nav = $qreq ? $qreq->navigation() : Navigation::get();
        if ($nav->php_suffix !== "") {
            $slen = strlen($nav->php_suffix);
            $slash = strlpos($t, "/");
            if ($slash < $slen
                || substr_compare($t, $nav->php_suffix, $slash - $slen, $slen) !== 0) {
                $t = $slash === strlen($t)
                    ? $t . $nav->php_suffix
                    : substr($t, 0, $slash) . $nav->php_suffix . substr($t, $slash);
            }
        }
        $t .= $tp;
        if (!empty($pm)) {
            $qt = http_build_query($pm);
            if (($flags & self::HOTURL_PLACEHOLDERS) !== 0) {
                $qt = preg_replace_callback('/=(?:%7B%7B\w++%7D%7D|%25\w++%25)(?=&|\z)/',
                    function ($m) {
                        return urldecode($m[0]);
                    }, $qt);
            }
            $t .= "?" . $qt;
        }
        if ($fragment !== "") {
            $t .= $fragment;
        }
        if ($flags & self::HOTURL_SITEREL) {
            return $t;
        } else if ($flags & self::HOTURL_SERVERREL) {
            return $nav->site_path . $t;
        }
        $need_site_path = false;
        if ($page === "index") {
            $expect = "index" . $nav->php_suffix;
            $lexpect = strlen($expect);
            if (str_starts_with($t, $expect)
                && ($t === $expect || $t[$lexpect] === "?" || $t[$lexpect] === "#")) {
                $need_site_path = true;
                $t = substr($t, $lexpect);
            }
        }
        if (($flags & self::HOTURL_SAFE_ABSOLUTE) !== 0
            || $this !== Conf::$main) {
            $b = $this->safe_baseurl();
            return $b !== null ? $b . "/" . $t : "";
        } else if (($flags & self::HOTURL_ABSOLUTE) !== 0) {
            return $this->baseurl() . "/" . $t;
        }
        $siteurl = $nav->site_path_relative;
        if ($need_site_path && $siteurl === "") {
            $siteurl = $nav->site_path;
        }
        return $siteurl . $t;
    }

    /** @param string $page
     * @param ?array $param
     * @param int $flags
     * @return string
     * @deprecated */
    function hoturl_raw($page, $param = null, $flags = 0) {
        return $this->hoturl($page, $param, $flags);
    }

    /** @param int|float|string $html
     * @param string $page
     * @param ?array $param
     * @param ?array $js
     * @return string */
    function hotlink($html, $page, $param = null, $js = null) {
        return Ht::link($html, $this->hoturl($page, $param), $js);
    }

    /** @param string $page
     * @param ?array $param
     * @param ?array $js
     * @return string */
    function hotform($page, $param = null, $js = null) {
        return Ht::form($this->hoturl($page, $param), $js);
    }


    static $selfurl_safe = [
        "p" => true, "paperId" => "p", "pap" => "p",
        "r" => true, "reviewId" => "r",
        "c" => true, "commentId" => "c",
        "m" => true, "mode" => true, "u" => true, "g" => true,
        "q" => true, "t" => true, "qa" => true, "qo" => true, "qx" => true, "qt" => true,
        "fx" => true, "fy" => true,
        "forceShow" => true, "tab" => true, "atab" => true, "sort" => true,
        "group" => true, "monreq" => true, "noedit" => true,
        "contact" => true, "reviewer" => true,
        "editcomment" => true
    ];

    /** @param Qrequest $qreq
     * @param array $param
     * @param int $flags
     * @return string */
    private function qrequrl($qreq, $param, $flags) {
        if (($flags & self::HOTURL_REDIRECTABLE) !== 0
            && ($url = $this->qreq_redirect_url($qreq))) {
            return $url;
        }
        $x = [];
        foreach ($qreq as $k => $v) {
            $ak = self::$selfurl_safe[$k] ?? false;
            if ($ak === true) {
                $ak = $k;
            }
            if ($ak
                && ($ak === $k || !isset($qreq[$ak]))
                && !array_key_exists($ak, $param)) {
                $x[$ak] = $v;
            }
        }
        foreach ($param as $k => $v) {
            $x[$k] = $v;
        }
        // the page name may come from the URL, so `=` is not a POST marker
        return $this->hoturl(ltrim($qreq->page() ?? "", "="), $x, $flags);
    }

    /** @param Qrequest $qreq
     * @param ?array $param
     * @param int $flags
     * @return string */
    function selfurl(Qrequest $qreq, $param = null, $flags = 0) {
        if (($qreq->page() ?? "") === "" || $qreq->page() === "api") {
            error_log("selfurl for bad page: " . debug_string_backtrace());
        }
        return $this->qrequrl($qreq, $param ?? [], $flags);
    }

    /** @param string $html
     * @param Qrequest $qreq
     * @param ?array $param
     * @param ?array $js
     * @return string */
    function selflink($html, Qrequest $qreq, $param = null, $js = null) {
        return Ht::link($html, $this->qrequrl($qreq, $param ?? [], 0), $js);
    }

    /** @return $this */
    function saved_messages_begin() {
        $this->_save_msgs = $this->_save_msgs ?? [];
        return $this;
    }

    /** @return list<array{string,int}> */
    function claim_saved_messages() {
        $ml = $this->_save_msgs ?? [];
        $this->_save_msgs = null;
        return $ml;
    }

    /** @return int */
    function saved_messages_status() {
        $st = 0;
        foreach ($this->_save_msgs ?? [] as $mx) {
            $st = max($st, $mx[1]);
        }
        return $st;
    }

    /** @return int */
    function report_saved_messages() {
        $st = $this->saved_messages_status();
        echo '<div id="h-messages"', $this->_mx_auto ? ' class="want-mx-auto"' : '', '>';
        foreach ($this->claim_saved_messages() as $mx) {
            self::msg_on($this, $mx[0], $mx[1]);
        }
        echo '</div>';
        return $st;
    }

    /** @param Qrequest $qreq */
    function saved_messages_commit($qreq) {
        if ($this->_save_msgs) {
            // Committed sessions use Settings; this allows early session close
            $qs = $qreq->qsession();
            if ($qs->is_writable()
                || !$qs->is_readable()
                || $this->store_setting_smsg($qreq, $this->_save_msgs) === null) {
                $qreq->open_session();
                $qreq->set_csession("msgs", $this->_save_msgs);
            }
            $this->_save_msgs = null;
        }
        $qreq->qsession()->commit();
    }

    /** Store messages to be shown after a redirect, without the session.
     *
     * Like `api/stashmessages`, this sets a `hotcrp-smsg-ID` cookie, but the
     * messages live in Settings, under `__smsg.ID`, rather than the session;
     * a request that has committed its session (to let other requests from
     * the same browser proceed) need not reopen it. ID has 96 random bits,
     * so only the cookie's holder can name the row, which expires after
     * `SMSG_LIFETIME` seconds.
     *
     * @param Qrequest $qreq
     * @param list<array{string,int}> $ml
     * @return ?string */
    function store_setting_smsg($qreq, $ml) {
        $data = json_encode_db($ml);
        if (strlen($data) > 32000) {
            return null;
        }
        Conf::set_current_time(); // update current time
        $k = base48_encode(random_bytes(12));
        $sk = "__smsg.{$k}";
        $result = $this->qe("insert into Settings (name, value, data) values (?, ?, ?)",
            $sk, Conf::$now, $data);
        if ($result->affected_rows !== 1) {
            return null;
        }
        $this->settings[$sk] = Conf::$now;
        $this->settingTexts[$sk] = $data;
        $qreq->set_cookie_opt("hotcrp-smsg-{$k}", self::smsg_cookie_value(), [
            "expires" => Conf::$now + self::SMSG_LIFETIME, "httponly" => true
        ]);
        return $k;
    }

    /** Return the value for a `hotcrp-smsg-` cookie set by the server: the
     * current time in milliseconds, like the cookies `api/stashmessages`
     * clients set, so that messages from either source sort together.
     * @return string */
    static function smsg_cookie_value() {
        return (string) (int) (Conf::$unow * 1000);
    }

    function activate_smsgs(Qrequest $qreq) {
        $want = $have = [];
        foreach ($_COOKIE as $ck => $cv) {
            // The value, a timestamp in milliseconds, orders messages.
            // Server and client clocks can differ, but usually not by much.
            if (!str_starts_with($ck, "hotcrp-smsg-")
                || !ctype_digit($cv)) {
                continue;
            }
            $k = substr($ck, 12);
            $want[$k] = (float) $cv;

            // extract smsgs from settings
            $sk = "__smsg.{$k}";
            if (isset($this->settings[$sk])
                && is_array(($jm = json_decode($this->settingTexts[$sk] ?? "")))) {
                // only display to the page load that deletes the setting
                unset($this->settings[$sk], $this->settingTexts[$sk]);
                if ($this->save_setting($sk, null, null)) {
                    $have[$k] = $jm;
                }
            }
        }

        // extra smsgs from session
        if (($cmsgs = $qreq->gsession("smsg"))) {
            $ncmsgs = [];
            foreach (is_array($cmsgs) ? $cmsgs : [] as $m) {
                if (!is_array($m)
                    || count($m) < 2
                    || !is_string($m[0])
                    || !is_int($m[1])
                    || $m[1] < Conf::$now - Conf::SMSG_LIFETIME) {
                    continue;
                }
                if (isset($want[$m[0]])) {
                    for ($i = 2; $i !== count($m); ++$i) {
                        $have[$m[0]][] = $m[$i];
                    }
                } else {
                    $ncmsgs[] = $m;
                }
            }
            if (empty($ncmsgs)) {
                $qreq->unset_gsession("smsg");
            } else if ($ncmsgs !== $cmsgs) {
                $qreq->set_gsession("smsg", $ncmsgs);
            }
        }

        asort($want);
        foreach (array_keys($want) as $k) {
            foreach ($have[$k] ?? [] as $x) {
                if (is_array($x)
                    && count($x) >= 2
                    && is_string($x[0])
                    && is_int($x[1])) {
                    Conf::msg_on($this, $x[0], $x[1]);
                }
            }
        }
    }

    /** @param ?string $url
     * @param 301|302|303|307|308 $status
     * @return never
     * @throws Redirection
     * @deprecated */
    function redirect($url = null, $status = 302) {
        Qrequest::$main_request->redirect($url, $status);
    }

    /** @param string $page
     * @param ?array $param
     * @return never
     * @throws Redirection
     * @deprecated
     * @suppress PhanDeprecatedFunction */
    function redirect_hoturl($page, $param = null) {
        $this->redirect($this->hoturl($page, $param));
    }

    /** @param Qrequest $qreq
     * @param ?array $param
     * @return never
     * @throws Redirection
     * @deprecated
     * @suppress PhanDeprecatedFunction */
    function redirect_self(Qrequest $qreq, $param = null) {
        $qreq->redirect_self($param);
    }

    /** @param Qrequest $qreq
     * @return ?string */
    function qreq_redirect_url($qreq) {
        if (($r = $qreq->redirect ?? "") !== ""
            && $r !== "1"
            && is_valid_utf8($r)) {
            $nav = $qreq->navigation();
            return $nav->resolve_within($r, $nav->base_path);
        }
        return null;
    }


    /** @param string $basename
     * @param int $flags
     * @return CsvGenerator */
    function make_csvg($basename, $flags = 0) {
        $csv = new CsvGenerator($flags);
        $csv->set_filename($this->download_prefix . $basename . $csv->extension());
        return $csv;
    }

    /** @param string $basename
     * @return Downloader */
    function make_text_downloader($basename) {
        return (new Downloader)
            ->set_filename($this->download_prefix . $basename . ".txt")
            ->set_mimetype(Mimetype::TXT_UTF8_TYPE)
            ->set_attachment(true);
    }


    /** @return 'sha1'|'sha256' */
    function content_hash_algorithm() {
        $sha1 = ($this->opt["contentHashMethod"] ?? "") === "sha1";
        return $sha1 ? "sha1" : "sha256";
    }


    //
    // Paper search
    //

    /** @return string */
    function rating_signature_query() {
        if ($this->review_ratings() >= 0) {
            return "coalesce((select group_concat(contactId, ' ', rating) from ReviewRating force index (primary) where paperId=PaperReview.paperId and reviewId=PaperReview.reviewId),'')";
        }
        return "''";
    }

    /** @return string */
    function all_reviewer_preference_query() {
        return "group_concat(contactId,' ',preference,' ',coalesce(expertise,'.'))";
    }

    /** @return string */
    function document_query_fields() {
        return "paperId, paperStorageId, timestamp"
            . ($this->sversion >= 316 ? ", timeReferenced" : "")
            . ($this->sversion >= 335 ? ", timeChecked" : "")
            . ", mimetype, compression"
            . ($this->sversion >= 337 ? ", dflags" : "")
            . ", sha1, crc32, documentType, filename, infoJson"
            . ($this->sversion >= 335 ? ", infoJsonOverflow" : "")
            . ", size, filterType, originalStorageId, inactive, npages, width, height";
    }

    /** @return string */
    function document_metadata_query_fields() {
        return "infoJson"
            . ($this->sversion >= 335 ? ", infoJsonOverflow" : "")
            . ", npages, width, height";
    }


    /** @return list<SearchTerm> */
    function rights_terms() {
        return $this->_au_seedec ? [$this->_au_seedec] : [];
    }


    /** Yield the papers matching `$options`, or, if `$fill_set` is given,
     * add them to it instead.
     * @param array{paperId?:list<int>|PaperIDSet,where?:string} $options
     * @param ?PaperInfoSet $fill_set
     * @param bool $allow_cache
     * @return \Generator<PaperInfo> */
    private function fetch_papers($options, ?Contact $user, ?PaperInfoSet $fill_set, $allow_cache) {
        // Options:
        //   "paperId" => $pids Only papers in list<int>|PaperIDSet $pids
        //   "finalized"        Only submitted papers
        //   "unsub"            Only unsubmitted papers
        //   "decision"         Only papers matching all specified decisions
        //                      - Argument is list<string|list<int>>
        //   "active"           Only nonwithdrawn papers
        //   "author"           Only papers authored by $user
        //   "myReviewRequests" Only reviews requested by $user
        //   "myReviews"        All reviews authored by $user
        //   "myOutstandingReviews" All unsubmitted reviews auth by $user
        //   "myConflicts"      Only conflicted papers
        //   "commenterName"    Include commenter names
        //   "tags"             Include paperTags
        //   "minimal"          Only include minimal paper fields
        //   "topics"
        //   "options"
        //   "scores" => list<ReviewField>
        //   "assignments"
        //   "where" => $sql    SQL 'where' clause
        //   "order" => $sql    $sql is SQL 'order by' clause (or empty)
        //   "limit" => $sql    SQL 'limit' clause (not with a "paperId"
        //                      set whose SQL predicate is imprecise)

        $cxid = $user ? $user->contactXid : -2;
        assert($cxid > 0 || $cxid < -1);

        // paper selection
        $paperset = null;
        '@phan-var null|list<int>|PaperIDSet $paperset';
        if (isset($options["paperId"])) {
            $paperset = $options["paperId"];
        }
        if (isset($options["reviewId"]) || isset($options["commentId"])) {
            throw new Exception("unexpected reviewId/commentId argument to Conf::fetch_papers");
        }

        // return known-empty result
        if (($cxid < 0
             && (($options["myReviewRequests"] ?? false)
                 || ($options["myManaged"] ?? false)
                 || ($options["myWatching"] ?? false)
                 || ($options["myConflicts"] ?? false)))
            || $paperset === []) {
            return;
        }

        // prepare query: basic tables
        // * Every table in `$joins` can have at most one row per paperId,
        //   except for `PaperReview`.
        $where = $qv = [];
        $joins = ["Paper"];

        if ($options["minimal"] ?? false) {
            $cols = ["Paper.paperId, Paper.timeSubmitted, Paper.timeWithdrawn, Paper.outcome, Paper.leadContactId, Paper.managerContactId"];
            if ($this->submission_blindness() === self::BLIND_OPTIONAL) {
                $cols[] = "Paper.blind";
            }
            foreach (["title", "authorInformation", "shepherdContactId", "timeAcceptNotified"] as $k) {
                if ($options[$k] ?? false)
                    $cols[] = "Paper.{$k}";
            }
        } else {
            $cols = ["Paper.*"];
        }

        // author options
        $author = $options["author"] ?? false;
        $aucondition = $user && $author ? $user->is_author_view_sql("PaperConflict", true) : null;
        if ($aucondition) {
            $where[] = $aucondition;
        } else if ($author && $cxid < 0) {
            return;
        }
        if ($cxid > 0) {
            $j = $author && !$aucondition ? "join" : "left join";
            $t = $author && !$aucondition ? " and PaperConflict.conflictType>=" . CONFLICT_AUTHOR : "";
            $joins[] = "{$j} PaperConflict on (PaperConflict.paperId=Paper.paperId and PaperConflict.contactId={$cxid}{$t})";
            $cols[] = "PaperConflict.conflictType";
        } else {
            $cols[] = "null as conflictType";
        }

        // reviewer options
        $recondition = $user ? $user->act_reviewer_sql("PaperReview", false) : "false";
        $no_paperreview = $paperreview_is_my_reviews = false;
        if (($options["myReviews"] ?? false)
            || ($options["myOutstandingReviews"] ?? false)) {
            $cond = $recondition;
            $paperreview_is_my_reviews = true;
            if ($user && $user->reviewer_capability_paper_ids()) {
                $cond = $user->act_reviewer_sql("PaperReview", true);
                $paperreview_is_my_reviews = false;
            }
            if ($cond === "false") {
                return;
            }
            if (!($options["myReviews"] ?? false)) {
                $cond .= " and reviewNeedsSubmit!=0";
            }
            $joins[] = "join PaperReview on (PaperReview.paperId=Paper.paperId and {$cond})";
        } else if ($options["myReviewRequests"] ?? false) {
            $joins[] = "join PaperReview on (PaperReview.paperId=Paper.paperId and requestedBy={$cxid} and reviewType=" . REVIEW_EXTERNAL . ")";
        } else {
            $no_paperreview = true;
        }

        // review signatures
        if (($options["reviewSignatures"] ?? false)
            || ($options["scores"] ?? null)
            || ($options["reviewWordCounts"] ?? false)) {
            $cols[] = "coalesce((select " . ReviewInfo::review_signature_sql($this, $options["scores"] ?? null) . " from PaperReview r force index (primary) where r.paperId=Paper.paperId), '') reviewSignatures";
            if ($options["reviewWordCounts"] ?? false) {
                $cols[] = "coalesce((select group_concat(coalesce(reviewWordCount,'.') order by reviewId) from PaperReview force index (primary) where PaperReview.paperId=Paper.paperId), '') reviewWordCountSignature";
            }
        } else if (!$user) {
            // no myReviewPermissions required
        } else if ($recondition === "false") {
            $cols[] = "'' as myReviewPermissions";
        } else {
            // need myReviewPermissions
            if ($no_paperreview) {
                $joins[] = "left join PaperReview on (PaperReview.paperId=Paper.paperId and {$recondition})";
                $no_paperreview = false;
                $paperreview_is_my_reviews = true;
            }
            if ($paperreview_is_my_reviews) {
                $cols[] = "coalesce(" . PaperInfo::my_review_permissions_sql("PaperReview.") . ", '') myReviewPermissions";
            } else {
                $cols[] = "coalesce((select " . PaperInfo::my_review_permissions_sql() . " from PaperReview force index (primary) where PaperReview.paperId=Paper.paperId and {$recondition} group by paperId), '') myReviewPermissions";
            }
        }

        // fields
        if ($options["topics"] ?? false) {
            if ($this->has_topics()) {
                $cols[] = "coalesce((select group_concat(topicId) from PaperTopic force index (primary) where PaperTopic.paperId=Paper.paperId), '') topicIds";
            } else {
                $cols[] = "'' as topicIds";
            }
        }

        if ($options["options"] ?? false) {
            if ((isset($this->settingTexts["options"]) || isset($this->opt["fixedOptions"]))
                && $this->_paper_opts->has_universal()) {
                $cols[] = "coalesce((select group_concat(PaperOption.optionId, '#', value) from PaperOption force index (primary) where paperId=Paper.paperId), '') optionIds";
            } else {
                $cols[] = "'' as optionIds";
            }
        }

        if (($options["tags"] ?? false)
            || ($user && $user->isPC)
            || $this->rights_need_tags()) {
            $cols[] = "coalesce((select group_concat(' ', tag, '#', tagIndex separator '') from PaperTag force index (primary) where PaperTag.paperId=Paper.paperId), '') paperTags";
        }

        if ($options["reviewerPreference"] ?? false) {
            if ($cxid > 0) {
                $joins[] = "left join PaperReviewPreference force index (primary) on (PaperReviewPreference.paperId=Paper.paperId and PaperReviewPreference.contactId={$cxid})";
                $cols[] = "coalesce(PaperReviewPreference.preference, 0) as myReviewerPreference";
                $cols[] = "PaperReviewPreference.expertise as myReviewerExpertise";
            } else {
                $cols[] = "0 as myReviewerPreference";
                $cols[] = "null as myReviewerExpertise";
            }
        }

        if ($options["allReviewerPreference"] ?? false) {
            $cols[] = "coalesce((select " . $this->all_reviewer_preference_query() . " from PaperReviewPreference force index (primary) where PaperReviewPreference.paperId=Paper.paperId), '') allReviewerPreference";
        }

        if ($options["allConflictType"] ?? false) {
            // See also SearchQueryInfo::add_allConflictType_column
            $cols[] = "coalesce((select group_concat(contactId, ' ', conflictType) from PaperConflict force index (paperId) where PaperConflict.paperId=Paper.paperId), '') allConflictType";
        }

        if ($options["myWatch"] ?? false) {
            if ($cxid > 0) {
                $cols[] = "coalesce((select watch from PaperWatch force index (primary) where PaperWatch.paperId=Paper.paperId and PaperWatch.contactId={$cxid}), 0) watch";
            } else {
                $cols[] = "0 as watch";
            }
        }

        // conditions
        $paperset_precise = true;
        if (is_array($paperset) && count($paperset) > 2000) {
            sort($paperset);
            $ps = new PaperIDSet;
            foreach ($paperset as $pid) {
                $ps->add($pid);
            }
            $paperset = $ps;
        }
        if (is_array($paperset)) {
            $where[] = "Paper.paperId?a";
            $qv[] = $paperset;
        } else if ($paperset) {
            $where[] = $paperset->sql_predicate("Paper.paperId");
            $paperset_precise = $paperset->is_sql_predicate_precise();
            // filtering after a `limit` would return too few papers
            assert($paperset_precise || !isset($options["limit"]));
        }
        if ($options["finalized"] ?? false) {
            $where[] = "timeSubmitted>0";
        }
        if ($options["unsub"] ?? false) {
            $where[] = "timeSubmitted<=0";
        }
        if ($options["active"] ?? false) {
            $where[] = "timeWithdrawn<=0";
        }
        foreach ($options["decision"] ?? [] as $d) {
            $where[] = $this->decision_set()->sqlexpr($d);
        }
        if ($options["anyLead"] ?? false) {
            $where[] = "leadContactId!=0";
        }
        if ($options["anyShepherd"] ?? false) {
            $where[] = "shepherdContactId!=0";
        }
        if ($options["myManaged"] ?? false) {
            $where[] = "managerContactId={$cxid}";
        }
        if ($options["myWatching"] ?? false) {
            assert($paperreview_is_my_reviews);
            // return the papers with explicit or implicit WATCH_REVIEW
            // (i.e., author/reviewer/commenter); or explicitly managed
            // papers
            $owhere = [
                "PaperConflict.conflictType>=" . CONFLICT_AUTHOR,
                "PaperReview.reviewType>0",
                "exists (select * from PaperComment where paperId=Paper.paperId and contactId={$cxid})",
                "exists (select * from PaperWatch where paperId=Paper.paperId and contactId={$cxid} and (watch&" . Contact::WATCH_REVIEW . ")!=0)"
            ];
            if ($this->has_any_lead_or_shepherd()) {
                $owhere[] = "leadContactId={$cxid}";
            }
            if ($this->has_any_manager()) {
                $owhere[] = "managerContactId={$cxid}";
            }
            $where[] = "(" . join(" or ", $owhere) . ")";
        }
        if ($options["myConflicts"] ?? false) {
            $where[] = "PaperConflict.conflictType>" . CONFLICT_MAXUNCONFLICTED;
        }
        if (isset($options["where"]) && $options["where"]) {
            if (strpos($options["where"], "?") !== false
                && !($options["where_safe"] ?? false)) {
                error_log(debug_string_backtrace());
                return;
            }
            $where[] = "(?R)";
            $qv[] = $options["where"];
        }

        // use authored papers if already loaded
        if ($author
            && empty($where)
            && $user->has_authored_papers()
            && $allow_cache
            && $fill_set) {
            // `authored_papers()` itself should be immutable
            foreach ($user->authored_papers() as $prow) {
                $fill_set->add_paper($prow);
            }
            return;
        }

        $pq = "select " . join(",\n    ", $cols)
            . "\nfrom " . join("\n    ", $joins);
        if (!empty($where)) {
            $pq .= "\nwhere " . join("\n    and ", $where);
        }

        $pq .= "\ngroup by Paper.paperId\n";
        // This `having` is probably faster than a `where exists` if most papers
        // have at least one tag.
        if (($options["tags"] ?? false) === "require") {
            $pq .= "having paperTags!=''\n";
        }
        $pq .= ($options["order"] ?? "order by Paper.paperId") . "\n"
            . ($options["limit"] ?? "");

        //Conf::msg_debugt($pq);
        $result = $this->qe_apply($pq, $qv);
        while (($prow = PaperInfo::fetch($result, $user, $this, $fill_set))) {
            if (!$paperset_precise && !$paperset->contains($prow->paperId)) {
                if ($fill_set) {
                    $fill_set->remove_last_paper($prow);
                }
            } else if (!$fill_set) {
                yield $prow;
            }
        }
        $result->close();
    }

    /** @param array{paperId?:list<int>|PaperIDSet} $options
     * @return \Generator<PaperInfo> */
    function paper_stream($options, ?Contact $user = null) {
        yield from $this->fetch_papers($options, $user, null, false);
    }

    /** @param array{paperId?:list<int>|PaperIDSet} $options
     * @return void */
    function extend_paper_set(PaperInfoSet $prows, $options, ?Contact $user = null) {
        foreach ($this->fetch_papers($options, $user, $prows, true) as $row) {
        }
    }

    /** @param array<string,mixed> $options
     * @return PaperInfoSet|Iterable<PaperInfo> */
    function paper_set($options, ?Contact $user = null) {
        $prows = new PaperInfoSet($this);
        foreach ($this->fetch_papers($options, $user, $prows, true) as $row) {
        }
        return $prows;
    }

    /** @param int $pid
     * @return ?PaperInfo */
    function paper_by_id($pid, ?Contact $user = null, $options = []) {
        $options["paperId"] = [$pid];
        $prow = null;
        foreach ($this->fetch_papers($options, $user, null, false) as $row) {
            $prow = $prow ?? $row;
        }
        return $prow;
    }

    /** @param int $pid
     * @return PaperInfo */
    function checked_paper_by_id($pid, ?Contact $user = null, $options = []) {
        $prow = $this->paper_by_id($pid, $user, $options);
        if (!$prow) {
            throw new Exception("Conf::checked_paper_by_id({$pid}) failed");
        }
        return $prow;
    }

    /** @return ?PaperInfo */
    function set_paper_request(Qrequest $qreq, Contact $user) {
        $qreq->set_paper(null);
        $prow = null;
        if ((string) $qreq->p !== "") {
            $pid = stoi($qreq->p) ?? 0;
            if ($pid > 0 && $pid <= PaperInfo::PID_MAX) {
                $prow = $this->paper_by_id($pid, $user);
            }
            if (($whynot = $user->perm_view_paper($prow, false, $qreq->p))) {
                $qreq->set_annex("paper_whynot", $whynot);
                $prow = null;
            }
        }
        $qreq->set_paper($prow);
        return $prow;
    }


    //
    // Message routines
    //

    /** @param string $text
     * @param int $type */
    static function msg_on(?Conf $conf, $text, $type) {
        assert(is_int($type) && is_string($text ?? ""));
        if (($text ?? "") === "") {
            // do nothing
        } else if (PHP_SAPI === "cli" && Navigation::$test_mode !== 2) {
            if ($type >= 2) {
                fwrite(STDERR, "{$text}\n");
            } else if ($type === 1 || Navigation::$test_mode <= 0) {
                fwrite(STDOUT, "{$text}\n");
            }
        } else if ($conf && $conf->_save_msgs !== null) {
            $conf->_save_msgs[] = [$text, $type];
        } else {
            $k = Ht::msg_class($type, $conf && $conf->_mx_auto ? "mx-auto" : "");
            echo "<div class=\"{$k}\">{$text}</div>";
        }
    }

    /** @return bool */
    function mx_auto() {
        return $this->_mx_auto;
    }

    /** @param bool $mx_auto */
    function set_mx_auto($mx_auto) {
        $this->_mx_auto = $mx_auto;
    }

    /** @param MessageItem|iterable<MessageItem>|MessageSet ...$mls */
    function feedback_msg(...$mls) {
        if (($mx = Ht::fmt_feedback_msg_content($this, ...$mls))) {
            self::msg_on($this, $mx[0], $mx[1]);
        }
    }

    /** @param string $msg */
    function error_msg($msg, ...$args) {
        $this->feedback_msg(MessageItem::error($msg, ...$args));
    }

    /** @param string $msg */
    function warning_msg($msg, ...$args) {
        $this->feedback_msg(MessageItem::warning($msg, ...$args));
    }

    /** @param string $msg */
    function success_msg($msg, ...$args) {
        $this->feedback_msg(MessageItem::success($msg, ...$args));
    }

    /** @param mixed $text */
    static function msg_debugt($text) {
        if (is_object($text) || is_array($text) || $text === null || $text === false || $text === true) {
            $text = json_encode_browser($text);
        }
        self::msg_on(self::$main, Ht::pre_text_wrap($text), 2);
        return false;
    }

    function post_missing_msg() {
        $this->feedback_msg(
            MessageItem::error("<0>Uploaded data was not received"),
            MessageItem::inform("<0>This can happen on unusually slow connections, or if you tried to upload a file larger than I can accept.")
        );
    }


    //
    // Conference header, footer
    //

    /** @param string $asset
     * @return string */
    function decorate_asset_filename($asset) {
        if (($mtime = @filemtime(SiteLoader::resolve($asset))) !== false) {
            if ($this->opt["assetsPathMtime"] ?? false) {
                $asset = "@{$mtime}/{$asset}";
            } else {
                $asset .= "?mtime={$mtime}";
            }
        }
        return $asset;
    }

    /** @param array $x
     * @return string */
    function make_css_link($x) {
        $x["rel"] = $x["rel"] ?? "stylesheet";
        $url = $x["href"];
        if ($url[0] !== "/"
            && (($url[0] !== "h" && $url[0] !== "H")
                || (substr_compare($url, "http:", 0, 5, true) !== 0
                    && substr_compare($url, "https:", 0, 6, true) !== 0))) {
            $x["href"] = $this->_assets_url . $this->decorate_asset_filename($url);
        }
        return "<link" . Ht::extra($x) . ">";
    }

    /** @param non-empty-string $url
     * @return string */
    function make_script_file($url, $no_strict = false, $integrity = null) {
        if (str_starts_with($url, "scripts/")) {
            $mtime = @filemtime(SiteLoader::resolve($url));
            if (($this->opt["strictJavascript"] ?? false) && !$no_strict) {
                $url = $this->_script_assets_url . "cacheable.php/"
                    . str_replace("%2F", "/", urlencode($url))
                    . "?strictjs=1";
                if ($mtime !== false) {
                    $url .= "&mtime={$mtime}";
                }
            } else {
                if ($mtime !== false) {
                    if ($this->opt["assetsPathMtime"] ?? false) {
                        $url = "@{$mtime}/{$url}";
                    } else {
                        $url .= "?mtime={$mtime}";
                    }
                }
                $url = $this->_script_assets_url . $url;
            }
            if ($this->_script_assets_site) {
                return Ht::script_file($url, ["integrity" => $integrity]);
            }
        }
        return Ht::script_file($url, ["crossorigin" => "anonymous", "integrity" => $integrity]);
    }

    private function make_jquery_script_file($jqueryVersion) {
        $integrity = null;
        if ($jqueryVersion === "3.7.1") {
            $integrity = "sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=";
        } else if ($jqueryVersion === "3.6.4") {
            $integrity = "sha256-oP6HI9z1XaZNBrJURtCoUT5SUnxFr8s3BzRl+cbzUq8=";
        } else if ($jqueryVersion === "3.6.0") {
            $integrity = "sha256-/xUj+3OJU5yExlq6GSYGSHk7tPXikynS7ogEvDej/m4=";
        } else if ($jqueryVersion === "1.12.4") {
            $integrity = "sha256-ZosEbRLbNQzLpnKIkEdrPv7lOy9C27hHQ+Xp8a4MxAQ=";
        }
        if ($this->opt["jqueryCdn"] ?? $this->opt["jqueryCDN"] ?? false) {
            $jquery = "//code.jquery.com/jquery-{$jqueryVersion}.min.js";
        } else {
            $jquery = "scripts/jquery-{$jqueryVersion}.min.js";
        }
        '@phan-var non-empty-string $jquery';
        return $this->make_script_file($jquery, true, $integrity);
    }

    /** @param string $csp
     * @return string */
    static private function process_content_security_policy($csp) {
        if (($pos = strpos($csp, "'js-nonce'")) !== false) {
            if (Ht::$script_nonce === null) {
                Ht::set_script_nonce(base64_encode(random_bytes(16)));
            }
            $csp = str_replace("'js-nonce'", "'nonce-" . Ht::$script_nonce . "'", $csp);
        }
        return $csp;
    }

    function emit_security_headers() {
        $sts = $this->opt["httpStrictTransportSecurity"] ?? false;
        if ($sts !== false && $sts !== "") {
            Navigation::header("Strict-Transport-Security: " . $sts);
        }
    }

    /** @param Qrequest $qreq */
    function emit_browser_security_headers($qreq) {
        $csp = $this->opt["httpContentSecurityPolicy"] ?? true;
        if ($csp === true) {
            // disallow frame embedding by default
            Navigation::header("Content-Security-Policy: frame-ancestors 'none'");
        } else if ($csp !== false && $csp !== "") {
            Navigation::header("Content-Security-Policy: " . self::process_content_security_policy($csp));
        }
        $csp = $this->opt["httpContentSecurityPolicyReportOnly"] ?? null;
        if (is_string($csp) && $csp !== "") {
            Navigation::header("Content-Security-Policy-Report-Only: " . self::process_content_security_policy($csp));
        }
        $coop = $this->opt["httpCrossOriginOpenerPolicy"] ?? "same-origin";
        if ($coop !== false && $coop !== "") {
            Navigation::header("Cross-Origin-Opener-Policy: " . $coop);
        }
        $re = $this->opt["httpReportingEndpoints"] ?? false;
        if ($re !== false && $re !== "") {
            $re = str_replace("\${siteurl}", $qreq->navigation()->site_absolute(), $re);
            Navigation::header("Reporting-Endpoints: " . $re);
        }
        $ctopt = $this->opt["httpXContentTypeOptions"] ?? "nosniff";
        if ($ctopt !== false && $ctopt !== "") {
            Navigation::header("X-Content-Type-Options: " . $ctopt);
        }
        // drop cross-origin `Referer` (review confidentiality); we need local
        // Referer for `/u/NNN` preferences
        $rpol = $this->opt["httpReferrerPolicy"] ?? "same-origin";
        if ($rpol !== false && $rpol !== "") {
            Navigation::header("Referrer-Policy: " . $rpol);
        }
    }

    /** Headers for a page that authenticates a user or authorizes a client:
     * refuse to be framed (RFC 9700 §4.16) and keep the URL out of `Referer`.
     *
     * Browsers enforce every `Content-Security-Policy` header they are given,
     * so this binds beside a site `httpContentSecurityPolicy` that omits
     * `frame-ancestors`. */
    function emit_credential_page_headers() {
        Navigation::header("Content-Security-Policy: frame-ancestors 'none'", false);
        Navigation::header("X-Frame-Options: DENY");
        // These URLs carry `code=`, `token=`, and the like, so the site's
        // `httpReferrerPolicy` does not get to loosen them.
        Navigation::header("Referrer-Policy: same-origin");
    }

    /** @param Qrequest $qreq
     * @param string|list<string> $title */
    function print_head_tag($qreq, $title, $extra = []) {
        // clear session list cookies
        foreach ($_COOKIE as $k => $v) {
            if (str_starts_with($k, "hotlist-info")
                || str_starts_with($k, "hc-uredirect-")
                || str_starts_with($k, "hotcrp-smsg-"))
                $qreq->set_cookie($k, "", Conf::$now - 86400);
        }

        echo "<!DOCTYPE html>\n<html lang=\"{$this->lang}\">\n<head>\n",
            "<meta http-equiv=\"content-type\" content=\"text/html; charset=utf-8\">\n";

        // gather stylesheets
        $cssx = [];
        $has_default_css = $has_media = false;
        foreach ($this->opt("stylesheets") ?? [] as $css) {
            if (is_string($css)) {
                $css = ["href" => $css];
            }
            $cssx[] = $this->make_css_link($css);
            $has_default_css = $has_default_css || $css["href"] === "stylesheets/style.css";
            $has_media = $has_media || ($css["media"] ?? null) !== null;
        }

        // meta elements
        $meta = $this->opt("metaTags") ?? [];
        if ($has_media) {
            $meta["viewport"] = $meta["viewport"] ?? "width=device-width, initial-scale=1";
        }
        foreach ($meta as $key => $value) {
            if ($value === false) {
                // nothing
            } else if (is_int($key)) {
                assert(str_starts_with($value, "<meta"));
                echo $value, "\n";
            } else if ($key === "default-style" || $key === "content-security-policy") {
                echo "<meta http-equiv=\"", $key, "\" content=\"", htmlspecialchars($value), "\">\n";
            } else {
                echo "<meta name=\"", htmlspecialchars($key), "\" content=\"", htmlspecialchars($value), "\">\n";
            }
        }

        // session theme
        $theme = ($user = $qreq->user()) ? $user->session_theme($qreq) : null;
        if ($theme === "dark") {
            echo "<style id=\"p-theme\">@supports (color: light-dark(red, blue)) { @layer theme, dark-mode; }</style>\n";
        } else if ($theme === "light") {
            echo "<style id=\"p-theme\">@layer dark-mode, theme;</style>\n";
        }

        // css references
        if (!$has_default_css) {
            echo $this->make_css_link(["href" => "stylesheets/style.css"]), "\n";
        }
        foreach ($cssx as $css) {
            echo $css, "\n";
        }

        // favicon
        $favicon = $this->opt("favicon") ?? "images/review48.svg";
        if ($favicon) {
            if (strpos($favicon, "://") === false && $favicon[0] != "/") {
                if (substr($favicon, 0, 7) === "images/") {
                    $favicon = $this->_assets_url . $favicon;
                } else {
                    $favicon = $qreq->navigation()->siteurl() . $favicon;
                }
            }
            $favicon = htmlspecialchars($favicon);
            if (substr($favicon, -4) == ".svg") {
                echo "<link rel=\"icon\" type=\"image/svg+xml\" href=\"{$favicon}\">\n";
            } else if (substr($favicon, -4) == ".png") {
                echo "<link rel=\"icon\" type=\"image/png\" href=\"{$favicon}\">\n";
            } else if (substr($favicon, -4) == ".ico") {
                echo "<link rel=\"shortcut icon\" href=\"{$favicon}\">\n";
            } else if (substr($favicon, -4) == ".gif") {
                echo "<link rel=\"icon\" type=\"image/gif\" href=\"{$favicon}\">\n";
            } else {
                echo "<link rel=\"icon\" href=\"{$favicon}\">\n";
            }
        }

        // title
        echo "<title>";
        if ($title) {
            if (is_array($title)) {
                if (count($title) === 3 && $title[2]) {
                    $title = $title[1] . " - " . $title[0];
                } else {
                    $title = $title[0];
                }
            }
            $title = preg_replace("/<([^>\"']|'[^']*'|\"[^\"]*\")*>/", "", $title);
        }
        if ($title && $title !== "Home" && $title !== "Sign in") {
            echo $title, " - ";
        }
        echo htmlspecialchars($this->short_name), "</title>\n</head>\n";

        // jQuery
        $stash = Ht::unstash();
        if (($jqurl = $this->opt["jqueryUrl"] ?? null)) {
            Ht::stash_html($this->make_script_file($jqurl, true) . "\n");
        } else {
            $jqueryVersion = $this->opt["jqueryVersion"] ?? "3.7.1";
            if ($jqueryVersion[0] === "3") {
                Ht::stash_html("<!--[if lt IE 9]>" . $this->make_jquery_script_file("1.12.4") . "<![endif]-->\n");
                Ht::stash_html("<![if !IE|gte IE 9]>" . $this->make_jquery_script_file($jqueryVersion) . "<![endif]>\n");
            } else {
                Ht::stash_html($this->make_jquery_script_file($jqueryVersion) . "\n");
            }
        }
        if ($this->opt("jqueryMigrate")) {
            Ht::stash_html($this->make_script_file("//code.jquery.com/jquery-migrate-3.0.0.js", true));
        }

        // Javascript settings to set before script.js
        $nav = $qreq->navigation();
        $siteinfo = [
            "site" => $nav->site_path,
            "site_relative" => $nav->site_path_relative,
            "base" => $nav->base_path,
            "suffix" => $nav->php_suffix,
            "assets" => $this->_assets_url,
            "icons_url" => Ht::$icons_url,
            "cookie_params" => "",
            "postvalue" => $qreq->maybe_post_value(),
            "download_prefix" => $this->download_prefix,
            "snouns" => $this->snouns
        ];
        $userinfo = [];
        if (($x = $this->opt("sessionDomain"))) {
            $siteinfo["cookie_params"] .= "; Domain={$x}";
        }
        if ($this->opt("sessionSecure")) {
            $siteinfo["cookie_params"] .= "; Secure";
        }
        if (($samesite = $this->opt("sessionSameSite") ?? "Lax")) {
            $siteinfo["cookie_params"] .= "; SameSite={$samesite}";
        }
        if (($user = $qreq->user())) {
            if ($user->email) {
                $userinfo["email"] = $user->email;
            }
            if ($user->is_pclike()) {
                $userinfo["is_pclike"] = true;
            }
            if ($user->has_account_here()) {
                $userinfo["cid"] = $user->contactId; // XXX backward compat
                $userinfo["uid"] = $user->contactId;
            }
            if ($user->is_actas_user()) {
                $userinfo["is_actas"] = true;
            }
            if ($user->tracker_kiosk_state > 0) {
                $userinfo["tracker_kiosk"] = true;
            }
            if (($uindex = $user->session_index()) > 0
                || $qreq->navigation()->shifted_path !== "") {
                $userinfo["session_index"] = $uindex;
            }
            $susers = Contact::session_emails($qreq);
            if ($user->is_actas_user() || count($susers) > 1) {
                $userinfo["session_users"] = $susers;
            }
            if (($defaults = $user->hoturl_defaults())) {
                $siteinfo["defaults"] = $defaults;
            }
        }
        $siteinfo["user"] = $userinfo;

        $pid = stoi($extra["paperId"] ?? 0) ?? 0;
        if ($pid > 0 && $qreq->paper()) {
            $pid = $qreq->paper()->paperId;
        }
        if ($pid > 0) {
            $siteinfo["paperid"] = $pid;
            if ($user && $user->is_override_conflict()) {
                $siteinfo["want_override_conflict"] = true;
            }
        }

        Ht::stash_script("window.siteinfo=" . json_encode_browser($siteinfo));

        // script.js
        if (!$this->opt("noDefaultScript")) {
            Ht::stash_html($this->make_script_file("scripts/script.js") . "\n");
        }

        // other scripts
        foreach ($this->opt("scripts") ?? [] as $s) {
            if ($s[0] === "{") {
                Ht::stash_script($s);
            } else {
                Ht::stash_html($this->make_script_file($s) . "\n");
            }
        }

        if ($stash) {
            Ht::stash_html($stash);
        }
    }

    /** @return bool */
    function has_active_tracker() {
        return (($this->settings["__tracker"] ?? 0) & 1) !== 0;
    }

    /** @param Contact $user
     * @param string $html
     * @param string $page
     * @param ?array $param */
    private function _print_profilemenu_link_if_enabled($user, $html, $page, $param = null) {
        $attr = ["role" => "menuitem", "class" => "qx"];
        if ($user->is_disabled()) {
            $attr["aria-disabled"] = "true";
            $attr["class"] .= " disabled";
            $t = Ht::button($html, $attr);
        } else {
            $t = $this->hotlink($html, $page, $param, $attr);
        }
        echo '<li role="none">', $t, '</li>';
    }

    /** @param ComponentSet $pagecs */
    function print_profilemenu_actas(Contact $user, Qrequest $qreq, $pagecs) {
        if ($user->is_actas_user()) {
            $pagecs->mark_separator("actas");
            echo '<li role="none"><em>', $this->selflink("Return to " . htmlspecialchars($user->base_user()->email), $qreq, ["actas" => null], ["role" => "menuitem", "class" => "qx"]), '</em></li>';
            return;
        }
        if (!$user->privChair
            || !($actas_email = $qreq->gsession("last_actas"))
            || Contact::session_index_by_email($qreq, $actas_email) >= 0) {
            return;
        }
        $pagecs->mark_separator("actas");
        echo '<li role="none"><em>', $this->selflink("Act as ". htmlspecialchars($actas_email), $qreq, ["actas" => $actas_email], ["role" => "menuitem", "class" => "qx"]), '</em></li>';
    }

    /** @param ComponentSet $pagecs */
    function print_profilemenu_item(Contact $user, Qrequest $qreq, $pagecs, $gj) {
        $itemid = substr($gj->name, 14); // NB 14 === strlen("__profilemenu/")
        if ($itemid === "profile") {
            $this->_print_profilemenu_link_if_enabled($user, "Account settings", "profile");
        } else if ($itemid === "other_accounts") {
            $base_email = $user->base_user()->email;
            $nav = $qreq->navigation();
            $sfx = $this->selfurl($qreq, ["actas" => null], self::HOTURL_SITEREL);
            if ($sfx === "index" . $nav->php_suffix) {
                $sfx = "";
            }
            foreach (Contact::session_emails($qreq) as $i => $email) {
                if ($email !== "" && strcasecmp($email, $base_email) !== 0) {
                    echo '<li role="none">', Ht::link("Switch to " . htmlspecialchars($email), "{$nav->base_path_relative}u/{$i}/{$sfx}", ["role" => "menuitem", "class" => "qx"]), '</li>';
                }
            }
            $t = $user->has_email() ? "Add another account" : "Sign in";
            echo '<li role="none">', $this->hotlink($t, "signin", ["actas" => null], ["role" => "menuitem", "class" => "qx"]), '</li>';
        } else if ($itemid === "my_submissions") {
            $this->_print_profilemenu_link_if_enabled($user, "Your submissions", "search", ["t" => "a"]);
        } else if ($itemid === "my_reviews") {
            $this->_print_profilemenu_link_if_enabled($user, "Your reviews", "search", ["t" => "r"]);
        } else if ($itemid === "search") {
            $this->_print_profilemenu_link_if_enabled($user, "Search", "search");
        } else if ($itemid === "help") {
            $this->_print_profilemenu_link_if_enabled($user, "Help", "help");
        } else if ($itemid === "settings") {
            $this->_print_profilemenu_link_if_enabled($user, "Settings", "settings");
        } else if ($itemid === "users") {
            $this->_print_profilemenu_link_if_enabled($user, "Users", "users");
        } else if ($itemid === "assignments") {
            $this->_print_profilemenu_link_if_enabled($user, "Assignments", "autoassign");
        } else if ($itemid === "signout") {
            if (!$user->has_email()) {
                return;
            }
            echo '<li role="none">',
                $this->hotform("=signout", ["cap" => null]),
                Ht::button("Sign out", ["type" => "submit", "class" => "qx", "role" => "menuitem"]),
                '</form></li>';
        }
    }

    /** @param string $id */
    private function print_header_profile($id, Qrequest $qreq, Contact $user) {
        assert($user && !$user->is_empty());

        if ($user->is_actas_user()) {
            $details_id = " id=\"h-actas\"";
            $details_class = " need-banner-offset";
            $details_prefix = "<span class=\"warning-mark\"></span> Acting as ";
            $details_suffix = "";
            $button_class = "q d-inline-block";
        } else {
            $details_id = $details_class = $details_prefix = "";
            $details_suffix = '<svg class="licon licon-m ml-1" viewBox="0 0 16 16" preserveAspectRatio="none" role="none"><path d="M2 3h12M2 8h12M2 13h12" stroke="currentColor" stroke-width="2" /></svg>';
            $button_class = "profile-dropmenu-menubutton btn-t";
        }
        $user_html = $user->has_email() ? htmlspecialchars($user->email) : "Not signed in";

        $pagecs = $this->page_components($user, $qreq);
        $old_separator = $pagecs->swap_separator('<li role="separator"></li>');
        echo '<div', $details_id, ' class="dropmenu-details', $details_class, '">',
            '<button type="button" id="h-usermenubutton" class="ui uikd js-dropmenu-button ', $button_class, '" aria-haspopup="menu" aria-controls="h-usermenu" aria-expanded="false">',
            $details_prefix, $user_html, $details_suffix,
            '</button><div class="dropmenu-container dropmenu-sw" hidden><ul id="h-usermenu" class="dropmenu need-dropmenu-events" role="menu" aria-label="Site menu">';
        $pagecs->print_members("__profilemenu");
        $pagecs->swap_separator($old_separator);
        echo '</ul></div></div>';

        if ($user->is_actas_user()) {
            // reserve space in the header so JS can prepend a deadline notification
            // (the actas button is fixed-position, so does not reserve space)
            echo '<div class="dropmenu-details invisible" role="none">',
                '<button type="button" class="profile-dropmenu-summary">',
                $details_prefix, $user_html, $details_suffix,
                '</button></div>';
        }
    }

    /** @param $round_ini bool
     * @return int|float */
    function upload_max_filesize($round_ini = false) {
        if (($x = $this->opt["uploadMaxFilesize"] ?? null) !== null) {
            return ini_get_bytes(null, $x);
        } else if ($round_ini) {
            return ini_get_bytes("upload_max_filesize") / 1.024;
        }
        return ini_get_bytes("upload_max_filesize");
    }

    private function print_header_site_page() {
        $sn = htmlspecialchars($this->short_name);
        echo '<div id="h-site" class="header-site-page">',
            $this->hotlink("<span class=\"header-site-name\">{$sn}</span>",
                           "index", ["cap" => null], ["class" => "q"]),
            '</div>';
    }

    /** @param Qrequest $qreq
     * @param string|list<string> $title */
    private function print_body_header($qreq, $title, $id, $extra) {
        if ($id === "home" || ($extra["hide_title"] ?? false)) {
            $sn = htmlspecialchars($this->short_name);
            echo '<div id="h-site" class="header-site-home"><h1>',
                $this->hotlink($sn, "index", ["cap" => null], ["class" => "q"]),
                '</h1></div>';
        } else {
            $this->print_header_site_page();
        }

        echo '<div id="h-right">';
        if (($user = $qreq->user()) && !$user->is_empty()) {
            $this->print_header_profile($id, $qreq, $user);
        }
        echo '</div>';
        if (!($extra["hide_title"] ?? false)) {
            $title_div = $extra["title_div"] ?? null;
            if ($title_div === null) {
                if (($subtitle = $extra["subtitle"] ?? null)) {
                    $title .= " <span class=\"pl-2 pr-2\">&#x2215;</span> <strong>{$subtitle}</strong>";
                }
                if ($title && $title !== "Home") {
                    $title_div = "<div id=\"h-page\"><h1 id=\"h-title\">{$title}</h1></div>";
                }
            }
            echo $title_div ?? "";
        }
        $ab = $extra["action_bar"] ?? "quicklinks";
        if (str_starts_with($ab, "quicklinks")) {
            $abt = strlen($ab) === 10 ? null : substr($ab, 11);
            echo QuicklinksRenderer::make($qreq, $abt);
        } else {
            echo $ab;
        }
        echo "<hr class=\"c\">\n";
    }

    /** @param Qrequest $qreq
     * @param string|list<string> $title */
    function print_body_entry($qreq, $title, $id, $extra = []) {
        $user = $qreq->user();
        $list = $qreq->active_list();
        $need_unstash = false;

        $class = $extra["body_class"] ?? "";
        $body_elt_class = $list ? Ht::add_tokens($class, "has-hotlist") : $class;
        $body_class = "";
        if ($class !== "") {
            foreach (explode(" ", $class) as $k) {
                if (str_starts_with($k, "paper")
                    || str_starts_with($k, "body")
                    || $k === "leftmenu") {
                    $body_class = $body_class === "" ? $k : "{$body_class} {$k}";
                }
            }
        }

        echo "<body";
        if ($id) {
            echo ' id="m-', $id, '"';
        }
        if ($body_elt_class !== "") {
            echo ' class="', $body_elt_class, '"';
        }
        if ($list) {
            echo ' data-hotlist="', htmlspecialchars($list->info_string()), '"';
        }
        echo ' data-upload-limit="', ini_get_bytes("upload_max_filesize"), '"';
        if (($x = $this->opt["uploadMaxFilesize"] ?? null) !== null) {
            echo ' data-document-max-size="', ini_get_bytes(null, $x), '"';
        }
        if (!isset($this->opt["docstore"])) {
            echo ' data-blob-limit="0"';
        }
        echo '><div id="p-page" class="',
            Ht::add_tokens($body_class, "need-banner-offset"),
            '"><header id="p-header"><hr class="c">';

        // initial load (JS's timezone offsets are negative of PHP's)
        Ht::stash_script("hotcrp.onload.time(" . (-(int) date("Z", Conf::$now) / 60) . "," . ($this->opt("time24hour") ? 1 : 0) . ")");

        // deadlines settings, banners
        if ($user) {
            $my_deadlines = $user->status_json([], $qreq->paper());
            if (isset($this->settings["banners"])) {
                $cb = new CustomBanners($this, $user, $qreq);
                $my_deadlines->banners = $cb->active_json();
                $my_deadlines->bannertoken = $cb->token();
                $need_unstash = !empty($cb->active());
            }
            Ht::stash_script("hotcrp.init_deadlines(" . json_encode_browser($my_deadlines) . ")");
        }

        if ($extra["hide_header"] ?? false) {
            $this->print_header_site_page();
        } else {
            $this->print_body_header($qreq, $title, $id, $extra);
        }
        $this->_header_printed = true;

        // Update saved messages
        $save_messages = $extra["save_messages"] ?? false;
        if (($mm = $this->opt("maintenance"))) {
            if (is_string($mm)) {
                $mm = Ht::is_block($mm) ? $mm : "<p>{$mm}</p>";
            } else {
                $mm = "<p class=\"is-error\"><span class=\"urgent-note-mark mr-1\"></span><strong>This site is under maintenance.</strong> Please check back later.</p>";
            }
            if (!$save_messages) {
                array_unshift($this->_save_msgs, [$mm, 2]);
            } else {
                echo '<div class="msg msg-error mx-auto">', $mm, '</div>';
            }
        }
        if ($qreq->has_annex("upload_errors")
            && ($mx = Ht::fmt_feedback_msg_content($this, $qreq->annex("upload_errors")))) {
            $this->_save_msgs[] = $mx;
        }
        if ($user && $user->data("alerts")) {
            $ca = new ContactAlerts($user);
            array_push($this->_save_msgs, ...$ca->qreq_msg_content_list($qreq));
        }
        if (!$save_messages) {
            $this->_mx_auto = true;
            $this->report_saved_messages();
        }
        $this->_mx_auto = strpos($body_elt_class, "error") !== false;
        echo "</header>\n";

        // Maybe send browser the script immediately
        if (str_starts_with($extra["action_bar"] ?? "", "quicklinks:")
            && strpos($extra["action_bar"], ":", 11) !== false) {
            Ht::stash_script("hotcrp.add_quicklinks()");
            $need_unstash = true;
        }
        if ($need_unstash
            || ($this->has_active_tracker()
                && MeetingTracker::session_owns_tracker($this, $qreq))) {
            echo Ht::unstash();
        }

        // Start the `<main>`
        echo "<main id=\"p-body\"";
        if ($body_class !== "") {
            echo " class=\"{$body_class}\"";
        }
        echo ">\n";

        // Callback for version warnings
        if ($user
            && $user->privChair
            && $qreq->qsession()->is_writable()
            && (!$qreq->has_gsession("updatecheck")
                || $qreq->gsession("updatecheck") + ($this->opt["updatesSiteFrequency"] ?? 3600) <= Conf::$now)
            && (!isset($this->opt["updatesSite"]) || $this->opt["updatesSite"])) {
            $s = $this->opt["updatesSite"] ?? true;
            $m = $s === true ? "https://hotcrp.lcdf.org/updates" : $s;
            $m .= (strpos($m, "?") === false ? "?" : "&")
                . "addr=" . urlencode($_SERVER["SERVER_ADDR"])
                . "&base=" . urlencode($qreq->navigation()->siteurl())
                . "&version=" . HOTCRP_VERSION;
            $v = HOTCRP_VERSION;
            if (is_dir(SiteLoader::resolve(".git"))) {
                $args = [];
                exec("export GIT_DIR=" . escapeshellarg(SiteLoader::$root) . "/.git; git rev-parse HEAD 2>/dev/null; git merge-base origin/master HEAD 2>/dev/null", $args);
                if (count($args) >= 1) {
                    $m .= "&git-head=" . urlencode($args[0]);
                    $v .= " " . $args[0];
                }
                if (count($args) >= 2) {
                    $m .= "&git-upstream=" . urlencode($args[1]);
                    $v .= " " . $args[1];
                }
            }
            Ht::stash_script("hotcrp.check_version(\"{$m}\",\"{$v}\")");
            $qreq->set_gsession("updatecheck", Conf::$now);
        }
    }

    static function git_status() {
        $args = [];
        if (is_dir(SiteLoader::resolve(".git"))) {
            exec("export GIT_DIR=" . escapeshellarg(SiteLoader::$root) . "/.git; git rev-parse HEAD 2>/dev/null; git rev-parse v" . HOTCRP_VERSION . " 2>/dev/null", $args);
        }
        return count($args) == 2 ? $args : null;
    }

    const PCJ_EMAIL = 0x1;
    const PCJ_AFFILIATION = 0x2;
    const PCJ_ORCID = 0x4;
    const PCJ_UID = 0x8;
    const PCJM_DEFAULT = 0x7;
    const PCJM_UI = 0x9;

    /** @param ?Contact $viewer
     * @param Contact $user
     * @param int $flags
     * @return object */
    private function user_json($viewer, $user, $flags) {
        $name = $viewer ? $viewer->name_text_for($user) : Text::nameo($user, NAME_P);
        if ($name === "" && ($flags & self::PCJ_EMAIL) !== 0) {
            $name = $user->email;
        }
        $j = (object) ["name" => $name];
        if (($flags & self::PCJ_EMAIL) !== 0) {
            $j->email = $user->email;
        }
        if ($this->sort_by_last && $user->lastName !== "") {
            if (strlen($user->lastName) !== strlen($name)) {
                $j->lastpos = UnicodeHelper::utf16_strlen($user->firstName) + 1;
            }
            if (($user->nameAmbiguous ?? false) && $name !== "" && ($j->email ?? "") !== "") {
                $j->emailpos = UnicodeHelper::utf16_strlen($name) + 1;
            }
        }
        if (($flags & self::PCJ_AFFILIATION) !== 0) {
            $j->affiliation = $user->affiliation;
        }
        if (($flags & self::PCJ_ORCID) !== 0 && ($orcid = $user->orcid())) {
            $j->orcid = $orcid;
        }
        if (($flags & self::PCJ_UID) !== 0) {
            $j->uid = $user->contactId;
        }
        return $j;
    }

    /** @param Contact $viewer
     * @param Contact $user
     * @param int $flags
     * @return object */
    private function pc_json_item($viewer, $user, $flags) {
        $j = $this->user_json($viewer, $user, $flags);
        if (($color_classes = $user->viewable_color_classes($viewer))) {
            $j->color_classes = $color_classes;
        }
        if (($user->roles & Contact::ROLE_CHAIR) !== 0) {
            $j->roles = "chair";
        }
        return $j;
    }

    /** @param int $flags
     * @return object */
    function hotcrp_pc_json(Contact $viewer, $flags) {
        if (!$viewer->isPC) {
            $flags &= ~(self::PCJ_EMAIL | self::PCJ_UID);
        }
        $pcj = $otherj = [];
        $pcm = $this->viewable_pc_members($viewer);
        foreach ($pcm as $pc) {
            $pcj[] = $this->pc_json_item($viewer, $pc, $flags);
        }
        $rj = ["ok" => true, "pc" => $pcj];
        if ($this->sort_by_last) {
            $rj["sort"] = "last";
        }
        if ($viewer->can_view_user_tags()) {
            // the client filters role tags where they don't belong
            $tags = array_merge($this->viewable_user_tags($viewer), ["pc", "listedpc", "unlistedpc", "bot"]);
            $this->collator()->sort($tags);
            $rj["tags"] = $tags;
        }
        if (($pj = $this->hotcrp_pc_assignable_json($viewer, $flags, $pcm))) {
            $rj["p"] = $pj;
        }
        return (object) $rj;
    }

    private function hotcrp_pc_assignable_json(Contact $viewer, $flags, $pcm) {
        $paper = Qrequest::$main_request ? Qrequest::$main_request->paper() : null;
        if (!$paper || $paper->conf !== $this) {
            return null;
        }
        $admin = $viewer->allow_admin($paper);
        if (!$admin && !$viewer->privChair) {
            return null;
        }
        $m = $admin ? "pc_assignable" : "pc_track_assignable";
        $assignable = [];
        foreach ($pcm as $pc) {
            if ($pc->$m($paper)) {
                $assignable[] = $pc->contactId;
            }
        }
        $pj = ["assignable" => $assignable];
        if ($admin && $this->setting("extrev_shepherd")) {
            $paper->ensure_reviewer_names();
            $erlist = $ercids = [];
            foreach ($paper->reviews_as_display() as $rrow) {
                if ($rrow->reviewType === REVIEW_EXTERNAL
                    && !$rrow->reviewToken
                    && !in_array($rrow->contactId, $ercids, true)) {
                    $erlist[] = $this->user_json(null, $rrow->reviewer(), $flags);
                    $ercids[] = $rrow->contactId;
                }
            }
            if (!empty($erlist)) {
                $pj["extrev"] = $erlist;
            }
        }
        return [$paper->paperId => $pj];
    }

    function stash_hotcrp_pc(Contact $viewer, $always = false) {
        if (($always || !$this->opt("largePC"))
            && $viewer->can_view_pc()
            && Ht::mark_stash("hotcrp_pc")) {
            Ht::stash_script("hotcrp.demand_load.pc(" . json_encode_browser($this->hotcrp_pc_json($viewer, self::PCJM_UI)) . ");");
        }
    }


    //
    // Action recording
    //

    const action_log_query = "insert into ActionLog (ipaddr, contactId, destContactId, trueContactId, paperId, timestamp, action)";
    const action_log_query_action_index = 6;

    function pause_log() {
        ++$this->_save_logs_depth;
    }

    function resume_log() {
        if ($this->_save_logs_depth > 0) {
            --$this->_save_logs_depth;
        }
        if ($this->_save_logs_depth > 0 || empty($this->_save_logs)) {
            return;
        }
        $qv = [];
        '@phan-var-force list<list<string>> $qv';
        $cur_users = $cur_what = $cur_pids = null;
        foreach ($this->_save_logs as $cid_text => $pids) {
            $pos = strpos($cid_text, "|");
            $users = substr($cid_text, 0, $pos);
            $what = substr($cid_text, $pos + 1);
            array_sort_unique($pids);
            // combine `Tag` messages on the same user & papers
            if ($cur_what !== null
                && str_starts_with($what, "Tag ")
                && str_starts_with($cur_what, "Tag ")
                && $cur_users === $users
                && $cur_pids === $pids) {
                $cur_what .= substr($what, 3);
                continue;
            }
            if ($cur_what !== null) {
                [$user, $dest_user, $true_user] = explode(",", $cur_users);
                array_push($qv, ...self::format_log_values($cur_what, $user, $dest_user, $true_user, $cur_pids));
            }
            $cur_users = $users;
            $cur_what = $what;
            $cur_pids = $pids;
        }
        if ($cur_what !== null) {
            [$user, $dest_user, $true_user] = explode(",", $cur_users);
            array_push($qv, ...self::format_log_values($cur_what, $user, $dest_user, $true_user, $cur_pids));
        }
        if (!empty($qv)) {
            $this->qe(self::action_log_query . " values ?v", $qv);
        }
        $this->_save_logs = null;
    }

    /** @deprecated */
    function delay_logs() {
        $this->pause_log();
    }

    /** @deprecated */
    function release_logs() {
        $this->resume_log();
    }

    private static function log_clean_user($user, &$text) {
        if (!$user) {
            return 0;
        } else if (is_numeric($user)) {
            return $user;
        }
        if ($user->email
            && !$user->contactId
            && !$user->is_root_user()) {
            $suffix = " <{$user->email}>";
            if (!str_ends_with($text, $suffix)) {
                $text .= $suffix;
            }
        }
        return $user->contactId;
    }

    /** @param null|int|Contact $user
     * @param null|int|Contact $dest_user
     * @param string $text
     * @param null|int|PaperInfo|list<int|PaperInfo> $pids
     * @param bool $dedup */
    function log_for($user, $dest_user, $text, $pids = null, $dedup = false) {
        if (is_object($pids)) {
            $pids = [$pids->paperId];
        } else if (is_array($pids)) {
            foreach ($pids as &$p) {
                $p = is_object($p) ? $p->paperId : $p;
            }
            unset($p);
        } else if ($pids === null || $pids <= 0) {
            $pids = [];
        } else {
            $pids = [$pids];
        }
        '@phan-var-force list<int> $pids';

        $true_user = 0;
        if ($user && is_object($user)) {
            if ($user->is_actas_user()) {
                $true_user = $user->base_user()->contactId;
            } else if (!$user->contactId
                       && !empty($pids)
                       && $user->has_capability_for($pids[0])) {
                $true_user = -1; // indicate download via link
            } else if ($user->is_bearer_authorized()) {
                $true_user = -2; // indicate bearer token
            } else if (PHP_SAPI === "cli") {
                $true_user = -3; // indicate command line
            }
        }
        $user = self::log_clean_user($user, $text);
        $dest_user = self::log_clean_user($dest_user, $text);

        if ($this->_save_logs_depth > 0) {
            $key = "{$user},{$dest_user},{$true_user}|{$text}";
            $this->_save_logs = $this->_save_logs ?? [];
            $pl = &$this->_save_logs[$key];
            $pl = $pl ?? [];
            if (!empty($pids)) {
                array_push($pl, ...$pids);
            }
            return;
        }

        $values = self::format_log_values($text, $user, $dest_user, $true_user, $pids);
        if ($dedup && count($values) === 1) {
            if ($this->fetch_ivalue("select logId from ActionLog
                where logId>=coalesce((select max(logId) from ActionLog),0)-199
                and ipaddr<=>? and contactId<=>? and destContactId<=>? and trueContactId<=>?
                and paperId<=>? and timestamp>=?-3600 and action<=>?", ...$values[0])) {
                return;
            }
        }
        $this->qe(self::action_log_query . " values ?v", $values);
    }

    /** @return list<list<string>> */
    private static function format_log_values($text, $user, $dest_user, $true_user, $pids) {
        if (empty($pids)) {
            $pids = [null];
        }
        $addr = $_SERVER["REMOTE_ADDR"] ?? null;
        $user = (int) $user;
        $dest_user = (int) $dest_user;
        if ($dest_user === 0 || $dest_user === $user) {
            $dest_user = null;
        }
        $true_user = (int) $true_user;
        if ($true_user === 0) {
            $true_user = null;
        }
        $l = 0;
        $n = count($pids);
        $result = [];
        while ($l < $n) {
            $t = $text;
            $r = $n;
            while ($l + 1 !== $r) {
                $t = $text . " (papers ";
                if ($l === 0 && $r === $n) {
                    $t .= join(", ", $pids);
                } else {
                    $t .= join(", ", array_slice($pids, $l, $r - $l, true));
                }
                $t .= ")";
                if (strlen($t) <= 4096) {
                    break;
                }
                $r = $l + max(1, ($r - $l) >> 1);
            }
            if ($l + 1 === $r) {
                $pid = $pids[$l];
                $t = substr($text, 0, 4096);
            } else {
                $pid = null;
                $t = substr($t, 0, 4096);
            }
            $result[] = [$addr, $user, $dest_user, $true_user, $pid, Conf::$now, $t];
            $l = $r;
        }
        return $result;
    }


    // messages

    /** @return Fmt */
    function fmt() {
        if (!$this->_fmt) {
            $this->_fmt = new Fmt($this);
            $this->_fmt->add_requirement_resolver([$this, "resolve_fmt_requirement"]);
            $m = ["?etc/msgs.json"];
            if ($this->lang !== "en") {
                $m[] = "?etc/msgs.{$this->lang}.json";
            }
            $this->_fmt->set_default_priority(-1.0);
            expand_json_includes_callback($m, [$this->_fmt, "addj"]);
            $this->_fmt->set_default_priority(0.0);
            if (($mlist = $this->opt("messageOverrides"))) {
                expand_json_includes_callback($mlist, [$this->_fmt, "addj"]);
            }
            $this->_fmt->define("site", FmtItem::make_template("<0>" . $this->baseurl(), FmtItem::EXPAND_NONE));
            if (($n = $this->opt["messageRecordSources"] ?? null)) {
                $this->_fmt->record_sources($n);
            }
        }
        if ($this->_fmt_override_names !== null) {
            foreach ($this->_fmt_override_names as $id) {
                $this->_fmt->define_override(substr($id, 4), "<6>" . $this->settingTexts[$id]);
            }
            $this->_fmt_override_names = null;
        }
        return $this->_fmt;
    }

    /** @param string $out
     * @return string */
    function _x($out, ...$args) {
        return $this->fmt()->_x($out, ...$args);
    }

    /** @param string $in
     * @return string */
    function _($in, ...$args) {
        return $this->fmt()->_($in, ...$args);
    }

    /** @param string $context
     * @param string $in
     * @return string */
    function _c($context, $in, ...$args) {
        return $this->fmt()->_c($context, $in, ...$args);
    }

    /** @param string $id
     * @return ?string */
    function _i($id, ...$args) {
        return $this->fmt()->_i($id, ...$args);
    }

    /** @param string $context
     * @param string $id
     * @return ?string
     * @deprecated */
    function _ci($context, $id, ...$args) {
        return $this->fmt()->_ci($context, $id, ...$args);
    }

    /** @param string $in
     * @return string */
    function _5($in, ...$args) {
        return Ftext::as(5, $this->fmt()->_($in, ...$args));
    }

    /** @param string $context
     * @param string $in
     * @return string */
    function _c5($context, $in, ...$args) {
        return Ftext::as(5, $this->fmt()->_c($context, $in, ...$args));
    }

    /** @param string $id
     * @return ?string */
    function _i5($id, ...$args) {
        return Ftext::as(5, $this->fmt()->_i($id, ...$args));
    }

    /** @param string $s
     * @return false|array{true,mixed} */
    function resolve_fmt_requirement($s) {
        if (str_starts_with($s, "setting.")) {
            return [true, $this->setting(substr($s, 8))];
        } else if (str_starts_with($s, "opt.")) {
            return [true, $this->opt(substr($s, 4))];
        } else if ($s === "lang") {
            return [true, $this->lang];
        } else {
            return false;
        }
    }


    // search keywords

    function _xtbuild_add($j) {
        if (is_string($j->name ?? null)) {
            $this->_xtbuild_map[$j->name][] = $j;
            return true;
        } else if (is_string($j->match ?? null)) {
            $this->_xtbuild_factories[] = $j;
            return true;
        }
        return false;
    }
    /** @param list<string> $defaults
     * @param ?string $optname
     * @return array{array<string,list<object>>,list<object>} */
    function _xtbuild($defaults, $optname) {
        $this->_xtbuild_map = $this->_xtbuild_factories = [];
        expand_json_includes_callback($defaults, [$this, "_xtbuild_add"]);
        if ($optname && ($olist = $this->opt($optname))) {
            expand_json_includes_callback($olist, [$this, "_xtbuild_add"]);
        }
        usort($this->_xtbuild_factories, "Conf::xt_priority_compare");
        $a = [$this->_xtbuild_map, $this->_xtbuild_factories];
        $this->_xtbuild_map = $this->_xtbuild_factories = null;
        return $a;
    }
    /** @param list<string> $defaults
     * @param ?string $optname
     * @return array<string,object> */
    function _xtbuild_resolve($defaults, $optname) {
        list($x, $unused) = $this->_xtbuild($defaults, $optname);
        $a = [];
        $xtp = new XtParams($this, null);
        foreach (array_keys($x) as $name) {
            if (($uf = $xtp->search_name($x, $name)))
                $a[$name] = $uf;
        }
        uasort($a, "Conf::xt_pure_order_compare");
        return $a;
    }

    private function make_search_keyword_map() {
        [$this->_search_keyword_base, $this->_search_keyword_factories] =
            $this->_xtbuild(["etc/searchkeywords.json"], "searchKeywords");
    }
    /** @return ?object */
    function search_keyword($keyword, ?Contact $user = null) {
        if ($this->_search_keyword_base === null) {
            $this->make_search_keyword_map();
        }
        $xtp = (new XtParams($this, $user))->set_warn_deprecated(true);
        $uf = $xtp->search_name($this->_search_keyword_base, $keyword);
        $ufs = $xtp->search_factories($this->_search_keyword_factories, $keyword, $uf);
        return self::xt_resolve_require($ufs[0]);
    }


    // assignment parsers

    /** @return array<string,list<object>> */
    function assignment_parser_map() {
        require_once("assignmentset.php");
        if ($this->_assignment_parsers === null) {
            [$this->_assignment_parsers, $unused] =
                $this->_xtbuild(["etc/assignmentparsers.json"], "assignmentParsers");
        }
        return $this->_assignment_parsers;
    }

    /** @param string $keyword
     * @return ?AssignmentParser */
    function assignment_parser($keyword, ?Contact $user = null) {
        $xtp = new XtParams($this, $user);
        $uf = $xtp->search_name($this->assignment_parser_map(), $keyword);
        if (($uf = self::xt_resolve_require($uf))) {
            $p = $uf->parser_class;
            return new $p($this, $uf);
        }
        return null;
    }


    // autoassigners

    /** @return array<string,object> */
    function autoassigner_map() {
        if ($this->_autoassigners === null) {
            $this->_autoassigners = $this->_xtbuild_resolve(["etc/autoassigners.json"], "autoassigners");
        }
        return $this->_autoassigners;
    }

    /** @param string $name
     * @return ?object */
    function autoassigner($name) {
        return ($this->autoassigner_map())[$name] ?? null;
    }


    // formula functions

    /** @return ?object */
    function formula_function($fname, Contact $user) {
        if ($this->_formula_function_base === null) {
            [$this->_formula_function_base, $this->_formula_function_factories] =
                $this->_xtbuild(["etc/formulafunctions.json"], "formulaFunctions");
        }
        $xtp = new XtParams($this, $user);
        $uf = $xtp->search_name($this->_formula_function_base, $fname);
        $ufs = $xtp->search_factories($this->_formula_function_factories, $fname, $uf);
        return self::xt_resolve_require($ufs[0]);
    }


    // API

    /** Return a `WWW-Authenticate` header for a 401 response.
     * @param ?string $error
     * @param ?Qrequest $qreq
     * @param mixed $scope
     * @return string */
    #[\NoDiscard]
    function www_authenticate_header($error, $qreq, $scope = null) {
        $issuer = $this->oauth_issuer();
        $rest = "";
        if ($error) {
            $rest .= ", error=\"{$error}\"";
        }
        if ($error === "insufficient_scope") {
            if (is_int($scope)) {
                $bx = TokenScope::unparse_missing_bits($scope);
                $scope = $bx ? join(" ", $bx) : null;
            }
            if ($scope) {
                $rest .= ", scope=\"{$scope}\"";
            }
        }
        if ($this->opt("oAuthClients")) {
            $qreq = $qreq ?? Qrequest::$main_request;
            if ($qreq && $qreq->page() === "api") {
                $nav = $qreq->navigation();
                $rest .= ", resource_metadata=\"{$nav->server}/.well-known/oauth-protected-resource{$nav->base_path}api\"";
            }
        }
        return "WWW-Authenticate: Bearer realm=\"{$issuer}\"{$rest}";
    }

    /** @param ?Qrequest $qreq
     * @return JsonResult */
    function invalid_token_error($qreq) {
        return JsonResult::make_error(401, "<0>Missing credentials")
            ->set_header($this->www_authenticate_header("invalid_token", $qreq));
    }

    /** @return array<string,list<object>> */
    function api_map() {
        if ($this->_api_map === null) {
            [$this->_api_map, $unused] =
                $this->_xtbuild(["etc/apifunctions.json"], "apiFunctions");
        }
        return $this->_api_map;
    }
    /** @return bool */
    function has_api($fn, ?Contact $user = null, $method = null) {
        return !!$this->api($fn, $user, $method);
    }
    /** @param string $fn
     * @param ?string $method
     * @return ?object */
    function api($fn, ?Contact $user = null, $method = null) {
        $xtp = (new XtParams($this, $user))->set_require_key_for_method($method);
        $uf = $xtp->search_name($this->api_map(), $fn);
        return self::xt_enabled($uf) ? $uf : null;
    }
    /** @param string $fn
     * @param ?string $method
     * @return ?object */
    function api_expansion($fn, $method = null) {
        if ($this->_api_x_map === null) {
            [$this->_api_x_map, $unused] =
                $this->_xtbuild(["etc/apiexpansions.json"], "apiExpansions");
        }
        $xtp = (new XtParams($this, null))->set_require_key_for_method($method);
        $uf = $xtp->search_name($this->_api_x_map, $fn);
        return self::xt_enabled($uf) ? $uf : null;
    }
    /** @return JsonResult|Downloader|PageCompletion */
    function call_api_on($uf, $fn, Contact $user, Qrequest $qreq) {
        // NOTE: Does not check $user->can_view_paper($qreq->paper()).
        // Expects $qreq->paper() to have been set by Conf::set_paper_request,
        // which checks $user->can_view_paper().
        $method = $qreq->method();
        $getlike = $method === "GET" || $method === "HEAD" || $method === "OPTIONS";
        if ((!$uf || ($uf->auth ?? null) !== false)
            && ((!$getlike && !$qreq->valid_token())
                || $user->is_empty()
                || $user->is_disabled())) {
            return $this->invalid_token_error($qreq);
        }
        if (($scope = $user->scope())
            && $uf
            && isset($uf->scope)) {
            if ($uf->scope !== false) {
                $bits = TokenScope::parse_basic($uf->scope);
            } else if ($getlike) {
                $bits = TokenScope::S_OTH_READ;
            } else {
                $bits = TokenScope::S_OTH_WRITE;
            }
            $sprow = ($uf->paper ?? false) ? $qreq->paper() : null;
            if (!$scope->allows($bits, $sprow)) {
                return JsonResult::make_scope_error($qreq, $bits);
            }
        }
        if (!$uf) {
            if ($this->has_api($fn, $user, null)) {
                return JsonResult::make_error(405, "<0>Method not supported");
            } else if ($this->has_api($fn, null, $qreq->method())) {
                return JsonResult::make_error(403, "<0>Permission error");
            }
            return JsonResult::make_error(404, "<0>Function not found");
        }
        $prow = $qreq->paper();
        if (!$prow && ($uf->paper ?? false)) {
            return self::paper_error_json_result($qreq->annex("paper_whynot"));
        }
        if (!is_string($uf->function)) {
            return JsonResult::make_error(404, "<0>Function not found");
        }
        if (($uf->session ?? null) === false) {
            $qreq->commit_session();
        }
        try {
            self::xt_resolve_require($uf);
            $j = call_user_func($uf->function, $user, $qreq, $prow, $uf);
            if (is_array($j) || $j instanceof \stdClass) {
                return new JsonResult($j);
            }
            return $j;
        } catch (JsonCompletion $ex) {
            return $ex->result;
        }
    }
    /** @param ?FailureReason $whynot
     * @return JsonResult */
    static function paper_error_json_result($whynot) {
        $result = ["ok" => false, "message_list" => []];
        if ($whynot) {
            $status = $whynot->response_code();
            array_push($result["message_list"], ...$whynot->message_list(null, 2));
            if (isset($whynot["signin"])) {
                $result["loggedout"] = true;
            }
        } else {
            $status = 400;
            $result["message_list"][] = MessageItem::error_at("p", "<0>Parameter missing");
        }
        $jr = new JsonResult($status, $result);
        if ($whynot && isset($whynot["scope"])) {
            $jr->set_header($whynot->conf->www_authenticate_header("insufficient_scope", null, $whynot["scope"]));
        }
        return $jr;
    }


    // paper columns

    /** @return array<string,list<object>> */
    function paper_column_map() {
        if ($this->_paper_column_map === null) {
            require_once("papercolumn.php");
            [$this->_paper_column_map, $this->_paper_column_factories] =
                $this->_xtbuild(["etc/papercolumns.json"], "paperColumns");
        }
        return $this->_paper_column_map;
    }
    /** @return list<object> */
    function paper_column_factories() {
        if ($this->_paper_column_map === null) {
            $this->paper_column_map();
        }
        return $this->_paper_column_factories;
    }
    /** @return ?object */
    function basic_paper_column($name, ?Contact $user = null) {
        $xtp = new XtParams($this, $user);
        $uf = $xtp->search_name($this->paper_column_map(), $name);
        return self::xt_enabled($uf) ? $uf : null;
    }
    /** @param string $name
     * @param Contact|XtParams $ctx
     * @return list<object> */
    function paper_columns($name, $ctx) {
        if ($name === "" || $name[0] === "?") {
            return [];
        }
        $xtpnew = $ctx instanceof Contact;
        if ($xtpnew) {
            $xtp = (new XtParams($this, $ctx))->set_match_ignores_case(true);
            $xtpctx = null;
        } else {
            $xtp = $ctx;
            $xtpctx = $xtp->swap_search_context();
            assert($xtp->match_ignores_case());
        }
        $uf = $xtp->search_name($this->paper_column_map(), $name);
        $ufs = $xtp->search_factories($this->paper_column_factories(), $name, $uf);
        if (!$xtpnew) {
            $xtp->swap_search_context($xtpctx);
        }
        return array_values(array_filter($ufs, "Conf::xt_resolve_require"));
    }


    // option types

    /** @return array<string,object> */
    function option_type_map() {
        if ($this->_option_type_map === null) {
            require_once("paperoption.php");
            $this->_option_type_map = $this->_xtbuild_resolve(["etc/optiontypes.json"], "optionTypes");
        }
        return $this->_option_type_map;
    }

    /** @param string $name
     * @return ?object */
    function option_type($name) {
        return ($this->option_type_map())[$name] ?? null;
    }


    // review field types

    /** @return array<string,object> */
    function review_field_type_map() {
        if ($this->_rfield_type_map === null) {
            $this->_rfield_type_map = $this->_xtbuild_resolve(["etc/reviewfieldtypes.json"], "reviewFieldTypes");
        }
        return $this->_rfield_type_map;
    }

    /** @param string $name
     * @return ?object */
    function review_field_type($name) {
        return ($this->review_field_type_map())[$name] ?? null;
    }


    // tokens

    function _add_token_json($j) {
        if (is_string($j->match ?? null) || is_int($j->type ?? null)) {
            $this->_token_factories[] = $j;
            return true;
        }
        return false;
    }

    private function load_token_types() {
        if ($this->_token_factories === null) {
            $this->_token_types = $this->_token_factories = [];
            expand_json_includes_callback(["etc/capabilityhandlers.json"], [$this, "_add_token_json"]);
            if (($olist = $this->opt("capabilityHandlers"))) {
                expand_json_includes_callback($olist, [$this, "_add_token_json"]);
            }
            usort($this->_token_factories, "Conf::xt_priority_compare");
        }
    }

    /** @param string $token
     * @return ?object */
    function token_handler($token) {
        if ($this->_token_factories === null) {
            $this->load_token_types();
        }
        $xtp = new XtParams($this, null);
        $ufs = $xtp->search_factories($this->_token_factories, $token, null);
        return $ufs[0];
    }

    /** @param int $type
     * @return ?object */
    function token_type($type) {
        if ($this->_token_factories === null) {
            $this->load_token_types();
        }
        if (!array_key_exists($type, $this->_token_types)) {
            $m = [];
            foreach ($this->_token_factories as $tf) {
                if (($tf->type ?? null) === $type)
                    $m[$type][] = $tf;
            }
            $xtp = new XtParams($this, null);
            /** @phan-suppress-next-line PhanTypeMismatchArgument */
            $this->_token_types[$type] = $xtp->search_name($m, $type);
        }
        return $this->_token_types[$type];
    }

    private function clean_tokens() {
        if ($this->_token_factories === null) {
            $this->load_token_types();
        }
        $ct_cleanups = [];
        foreach ($this->_token_factories as $tf) {
            if (isset($tf->type) && is_int($tf->type) && isset($tf->cleanup_function))
                $ct_cleanups[$tf->type] = true;
        }
        if (!empty($ct_cleanups)) {
            $result = TokenInfo::expired_result($this, array_keys($ct_cleanups));
            while (($tok = TokenInfo::fetch($result, $this, false, "TokenInfo"))) {
                if (($tf = $this->token_type($tok->capabilityType))
                    && isset($tf->cleanup_function))
                    call_user_func($tf->cleanup_function, $tok, $this);
            }
            Dbl::free($result);
        }
        $this->ql("delete from Capability where timeExpires>0 and timeExpires<" . Conf::$now);
        $this->ql("delete from IDReservation where timestamp<" . (Conf::$now - 60));
        // expired banal format-check leases (`__banal.PID.DOCID`)
        $this->ql("delete from Settings where name>='__banal.' and name<'__banal/' and value<" . Conf::$now);
        $this->ql("insert into Settings set name='__capability_gc', value=? on duplicate key update value=?", Conf::$now, Conf::$now);
        $this->settings["__capability_gc"] = Conf::$now;
    }


    // mail: keywords, templates, DKIM

    /** @return array<string,list<object>> */
    private function mail_keyword_map() {
        if ($this->_mail_keyword_map === null) {
            [$this->_mail_keyword_map, $this->_mail_keyword_factories] =
                $this->_xtbuild(["etc/mailkeywords.json"], "mailKeywords");
        }
        return $this->_mail_keyword_map;
    }

    /** @param string $name
     * @return list<object> */
    function mail_keywords($name) {
        $xtp = new XtParams($this, null);
        $uf = $xtp->search_name($this->mail_keyword_map(), $name);
        $ufs = $xtp->search_factories($this->_mail_keyword_factories, $name, $uf);
        return array_values(array_filter($ufs, "Conf::xt_resolve_require"));
    }


    /** @return array<string,list<object>> */
    function mail_template_map() {
        if ($this->_mail_template_map === null) {
            $this->_mail_template_map =
                ($this->_xtbuild(["etc/mailtemplates.json"], "mailTemplates"))[0];
            foreach ($this->_mail_template_map as $olist) {
                foreach ($olist as $j) {
                    if (isset($j->body) && is_array($j->body)) {
                        $j->body = join("", $j->body);
                    }
                    if (!isset($j->allow_template) && ($j->title ?? null)) {
                        $j->allow_template = true;
                    }
                }
            }
        }
        return $this->_mail_template_map;
    }

    /** @param string $name
     * @param bool $default_only
     * @param ?Contact $user
     * @return ?object */
    function mail_template($name, $default_only = false, $user = null) {
        $xtp = new XtParams($this, $user);
        $uf = $xtp->search_name($this->mail_template_map(), $name);
        if (!$uf || !Conf::xt_resolve_require($uf)) {
            return null;
        }
        if ($default_only) {
            return $uf;
        }
        $se = $this->has_setting("mailsubj_{$name}");
        $s = $se ? $this->setting_data("mailsubj_{$name}") : null;
        $be = $this->has_setting("mailbody_{$name}");
        $b = $be ? $this->setting_data("mailbody_{$name}") : null;
        if (($se && $s !== $uf->subject)
            || ($be && $b !== $uf->body)) {
            $uf = clone $uf;
            if ($se) {
                $uf->subject = $s;
            }
            if ($be) {
                $uf->body = $b;
            }
        }
        return $uf;
    }

    /** @return ?DKIMSigner */
    function dkim_signer() {
        if ($this->_dkim_signer === false) {
            if (($dkim = $this->opt("dkimConfig"))) {
                $this->_dkim_signer = DKIMSigner::make($dkim);
            } else {
                $this->_dkim_signer = null;
            }
        }
        return $this->_dkim_signer;
    }


    // hooks

    function call_hooks($name, ...$args) {
        $a = $this->opt["hooks"][$name] ?? [];
        foreach (is_array($a) ? $a : [$a] as $f) {
            if (call_user_func($f, ...$args) === false)
                return false;
        }
    }


    // pages

    /** @return ComponentSet */
    function page_components(Contact $viewer, Qrequest $qreq) {
        $pc = $this->_page_components;
        if (!$pc
            || $pc->viewer() !== $viewer
            || $pc->arg(1) !== $qreq) {
            $pc = new ComponentSet($viewer, ["etc/pages.json"], $this->opt("pages"));
            $pc->set_context_args($viewer, $qreq, $pc);
            $pc->add_xt_checker([$qreq, "xt_allow"]);
            $this->_page_components = $pc;
        }
        return $pc;
    }


    // setting info

    /** @return SettingInfoSet */
    function si_set() {
        $this->_setting_info = $this->_setting_info ?? SettingInfoSet::make_conf($this);
        return $this->_setting_info;
    }

    /** @param string $name
     * @return ?Si */
    function si($name) {
        return $this->si_set()->get($name);
    }
}
