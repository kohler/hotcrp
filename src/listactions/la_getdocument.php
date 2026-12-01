<?php
// listactions/la_getdocument.php -- HotCRP helper classes for list actions
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

class GetDocument_ListAction extends ListAction {
    private $dt;
    function __construct($conf, $fj) {
        $this->dt = $fj->dt;
    }
    static private function list_action_json(Contact $user, PaperOption $opt) {
        return (object) [
            "name" => "get/" . $opt->dtype_name(),
            "get" => true,
            "dt" => $opt->id,
            "title" => "Documents/" . $opt->title(),
            "order" => $opt->page_order(),
            "display_if" => "listhas:" . $opt->field_key(),
            "data-bulkwarn" => $user->needs_some_bulk_download_warning() ? "" : null,
            "function" => "+GetDocument_ListAction"
        ];
    }
    static function expand2(ComponentSet $gex) {
        $user = $gex->viewer();
        foreach ($user->conf->options()->page_fields() as $o) {
            if ($o->has_document() && $user->can_view_some_option($o))
                $gex->add(self::list_action_json($user, $o));
        }
    }
    function run(Contact $user, Qrequest $qreq, SearchSelection $ssel) {
        $old_overrides = $user->add_overrides(Contact::OVERRIDE_CONFLICT);
        $opt = $user->conf->checked_option_by_id($this->dt);
        $dn = $user->conf->download_prefix . plural_word($opt->id <= 0 ? 2 : 1, $opt->dtype_name()) . ".zip";
        $docset = new DocumentInfoSet($dn);
        $docs = [];
        foreach ($ssel->paper_set($user) as $row) {
            if (($whyNot = $user->perm_view_option($row, $opt))) {
                $whyNot->append_to($docset->message_set(), null, 2);
            } else if (($rdocs = $row->documents($opt->id))) {
                array_push($docs, ...$rdocs);
            } else {
                $docset->message_set()->append_item(MessageItem::warning_note("<0>#{$row->paperId} has no ‘" . $opt->title() . "’ documents"));
            }
        }
        DocumentInfo::prefetch_dflags($docs);
        foreach ($docs as $doc) {
            if ($doc->is_blocked()) {
                $docset->message_set()->append_item(MessageItem::warning_note("<0>#{$doc->paperId}’s ‘" . $opt->title() . "’ document is unavailable"));
            } else {
                $docset->add_as($doc, $doc->export_filename());
            }
        }
        $user->set_overrides($old_overrides);
        if ($docset->is_empty()) {
            return JsonResult::make_message_list($docset->message_set(),
                MessageItem::marked_note("<0>Nothing to download"));
        }
        $qreq->qsession()->commit();
        $dopt = new Downloader;
        $dopt->parse_qreq($qreq);
        $dopt->set_attachment(true);
        $dopt->set_log_user($user);
        $dopt->single = true;
        if ($docset->prepare_download($dopt)) {
            return $dopt;
        }
        return JsonResult::make_message_list(400, $docset->message_list());
    }
}
