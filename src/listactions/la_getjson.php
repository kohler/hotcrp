<?php
// listactions/la_getjson.php -- HotCRP helper classes for list actions
// Copyright (c) 2006-2026 Eddie Kohler; see LICENSE.

class GetJson_ListAction extends ListAction {
    /** @var bool */
    private $iszip;
    /** @var bool */
    private $include_tags;
    /** @var ?DocumentInfoSet */
    private $zipdoc;
    function __construct($conf, $fj) {
        $this->iszip = $fj->name === "get/jsonattach";
        $this->include_tags = $fj->include_tags ?? false;
    }
    function document_callback($dj, DocumentInfo $doc, $dtype, PaperExport $pex) {
        if ($doc->ensure_content()) {
            $dj->content_file = $doc->export_filename();
            $this->zipdoc->add_as($doc, $dj->content_file);
        } else {
            foreach ($doc->message_list() as $mi) {
                $this->zipdoc->message_set()->append_item($mi->with_landmark($doc->export_filename()));
            }
        }
    }
    function allow(Contact $user, Qrequest $qreq) {
        return $user->is_manager();
    }
    function run(Contact $user, Qrequest $qreq, SearchSelection $ssel) {
        $old_overrides = $user->add_overrides(Contact::OVERRIDE_CONFLICT);
        $pj = [];
        $pex = (new PaperExport($user))->set_ignore_soft_word_limits(true)
            ->set_include_tags($this->include_tags);
        if ($this->iszip) {
            $this->zipdoc = new DocumentInfoSet($user->conf->download_prefix . "data.zip");
            $pex->on_document_export([$this, "document_callback"]);
        }
        foreach ($ssel->paper_set($user, ["topics" => true, "options" => true]) as $prow) {
            $pj1 = $pex->paper_json($prow);
            if ($pj1) {
                $pj[] = $pj1;
            } else {
                $pj[] = (object) ["pid" => $prow->paperId, "error" => "You don’t have permission to administer this submission"];
                if ($this->iszip) {
                    $mi = $this->zipdoc->error("<0>You don’t have permission to administer this submission");
                    $mi->landmark = "#{$prow->paperId}";
                }
            }
        }
        $user->set_overrides($old_overrides);
        if (count($pj) === 1) {
            $pj = $pj[0];
            $pj_filename = $user->conf->download_prefix . "paper{$pj->pid}-data.json";
        } else {
            $pj_filename = $user->conf->download_prefix . "data.json";
        }
        $dopt = new Downloader;
        $dopt->parse_qreq($qreq);
        $dopt->set_attachment(true);
        $dopt->set_log_user($user);
        if ($this->iszip) {
            $this->zipdoc->add_string_as(json_encode($pj, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", $pj_filename);
            if ($this->zipdoc->prepare_download($dopt)) {
                return $dopt;
            }
            return JsonResult::make_message_list(400, $this->zipdoc->message_list());
        }
        $dopt->set_mimetype(Mimetype::JSON_UTF8_TYPE)
            ->set_filename($pj_filename)
            ->set_content(json_encode($pj, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        return $dopt;
    }
}
