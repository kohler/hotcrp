<?php
// settings/s_messages.php -- HotCRP settings > messages page
// Copyright (c) 2006-2022 Eddie Kohler; see LICENSE.

class Messages_SettingParser extends SettingParser {
    function default_value(Si $si, SettingValues $sv) {
        if ($si->name === "preference_instructions") {
            $targ = new FmtArg("topics", !!$sv->oldv("has_topics"));
            $t = $sv->conf->fmt()->default_translation("revprefdescription", $targ);
            return Ftext::as(5, $t);
        }
        return null;
    }

    function apply_req(Si $si, SettingValues $sv) {
        if ($si->name === "submission_terms" || $si->name === "review_terms") {
            if (($v = $sv->base_parse_req($si)) !== null) {
                $sv->save("{$si->name}_exist", $v !== "" ? 1 : 0);
            }
        }
        return false;
    }

    /** Report problems at `$field` with a message expanded by `$expandf`:
     * invalid replacements, and format-6 text that does not clean.
     * @param string $field
     * @param callable():(?string) $expandf */
    static function crosscheck_expansion(SettingValues $sv, $field, $expandf) {
        $fmt = $sv->conf->fmt();
        $errors = [];
        $old_handler = $fmt->swap_error_handler(function ($ftext) use (&$errors) {
            $errors[] = $ftext;
        });
        try {
            $ftext = $expandf();
        } finally {
            $fmt->swap_error_handler($old_handler);
        }
        if (!empty($errors)) {
            $sv->error_at($field, "<0>Invalid message expansion");
            foreach (array_unique($errors) as $e) {
                $sv->inform_at($field, $e);
            }
        }
        list($format, $s) = Ftext::parse($ftext ?? "");
        if ($format !== 6) {
            return;
        }
        $ch = new CleanHTML(CleanHTML::CLEAN_FIX);
        if ($ch->clean($s) !== null) {
            return;
        }
        $sv->warning_at($field, "<0>Invalid HTML in message expansion");
        foreach ($ch->message_list() as $mi) {
            $sv->append_item_at($field, $mi->with(["status" => MessageSet::INFORM]));
        }
    }

    static function crosscheck(SettingValues $sv) {
        foreach ($sv->conf->si_set()->top_list() as $si) {
            $sn = $si->storage_name();
            if (str_starts_with($sn, "msg.")
                && $sv->has_interest($si)
                && ($sv->conf->setting_data($sn) ?? "") !== "") {
                self::crosscheck_expansion($sv, $si->name, function () use ($sv, $sn) {
                    return $sv->conf->_i(substr($sn, 4));
                });
            }
        }
    }

    static function print_submissions(SettingValues $sv) {
        $sv->print_message("home_message", "Home page message");
        $sv->print_message("submission_terms", "Clickthrough submission terms",
                   "<p class=\"f-d fx\">Users must “accept” these terms to edit a submission. Use HTML and include a headline, such as “&lt;h2&gt;Submission terms&lt;/h2&gt;”.</p>");
        $sv->print_message("submission_edit_message", "Submission message",
                   "<p class=\"f-d fx\">This message will appear on submission editing pages.</p>");
    }
    static function print_reviews(SettingValues $sv) {
        $sv->print_message("review_terms", "Clickthrough reviewing terms",
                   "<p class=\"f-d fx\">Users must “accept” these terms to edit a review. Use HTML and include a headline, such as “&lt;h2&gt;Submission terms&lt;/h2&gt;”.</p>");
        $sv->print_message("conflict_description", "Definition of conflict of interest");
        $sv->print_message("preference_instructions", "Review preference instructions");
    }
}
