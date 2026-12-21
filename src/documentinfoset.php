<?php
// documentinfoset.php -- HotCRP document set
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

class DocumentInfoSet_ZipInfo {
    /** @var ?int */
    public $local_offset;
    /** @var string */
    public $localh;
    /** @var int */
    public $date = 0;
    /** @var int */
    public $time = 0;
    /** @var int */
    public $compression;
    /** @var ?string */
    public $compressed;
    /** @var int */
    public $compressed_length;
    /** @var bool */
    public $zip64 = false;
    /** @var ?int */
    public $central_offset;
    /** @var ?string */
    public $centralh;

    function local_end_offset() {
        return $this->local_offset + strlen($this->localh) + $this->compressed_length;
    }
    function central_end_offset() {
        return $this->central_offset + strlen($this->centralh);
    }
}

class DocumentInfoSet implements ArrayAccess, IteratorAggregate, Countable {
    /** @var Conf */
    private $conf;
    /** @var list<string> */
    private $ufn = [];
    /** @var array<string,int> */
    private $_ufnidx = [];
    /** @var array<string,string> */
    private $_ufnnext = [];
    /** @var list<DocumentInfo> */
    private $docs = [];
    /** @var ?MessageSet */
    private $_ms;
    /** @var int */
    private $_message_timestamp = 1634070069; /* ❤️ Anne Dudfield */
    /** @var ?string */
    private $_filename;
    /** @var string */
    private $_mimetype = "application/zip";
    /** @var bool */
    private $_have_tempdir = false;
    /** @var ?string */
    private $_tempdir;
    /** @var array<string,true> */
    private $_dirfn = [];
    /** @var ?string */
    private $_filestore;
    /** @var list<DocumentInfoSet_ZipInfo> */
    private $_zipi;
    /** @var ?string */
    private $_signature;
    /** @var ?string */
    private $_signature_messages;

    /** @param ?string $filename */
    function __construct($filename = null) {
        $this->conf = Conf::$main;
        $this->_filename = $filename;
        assert(strpos($filename ?? "", "/") === false);
    }
    /** @param string $mimetype */
    function set_mimetype($mimetype) {
        $this->_mimetype = $mimetype;
    }

    /** Add `$doc` under its filename; a document without a filename is
     * named for its type, as in `attachment.pdf`.
     * @return ?DocumentInfo */
    function add(DocumentInfo $doc) {
        $fn = $doc->filename ?? "";
        if ($fn === "") {
            $fn = "attachment" . Mimetype::extension($doc->mimetype ?? "");
        }
        return $this->add_as($doc, $fn);
    }
    /** @return null */
    private function _add_fail(DocumentInfo $doc, $fn) {
        error_log("{$this->conf->dbname}: failing to add #{$doc->paperStorageId} at $fn");
        return null;
    }
    /** @param string $fn
     * @return ?DocumentInfo */
    function add_as(DocumentInfo $doc, $fn) {
        if ($this->_filename) { // might generate a .zip later; check filename
            assert(!$doc->has_error() && $fn !== "");
            $slash = strpos($fn, "/");
            if (strlen($fn) > 1000
                || preg_match('/[\000]|\/\/|\/\z|\A\/|(?:\A|\/)\.\.?(?:\/|\z)/', $fn)) {
                return $this->_add_fail($doc, $fn);
            }
            while ($slash !== false) {
                $dir = substr($fn, 0, $slash);
                if (isset($this->_ufnidx[$dir])) {
                    return $this->_add_fail($doc, $fn);
                }
                $this->_dirfn[$dir] = true;
                $slash = strpos($fn, "/", $slash + 1);
            }
            if (isset($this->_dirfn[$fn])) {
                return $this->_add_fail($doc, $fn);
            }
        }
        // uniquify as `f.txt`, `f (1).txt`, `f (2).txt`, ...; `_ufnnext[$t]`
        // is a later name on `$t`'s successor chain with every name between
        // known taken, so jumping to it matches stepping (names are never
        // released)
        $tried = [];
        while ($fn !== "" && isset($this->_ufnidx[$fn])) {
            $tried[] = $fn;
            if (isset($this->_ufnnext[$fn])) {
                $fn = $this->_ufnnext[$fn];
            } else if (preg_match('/\A(.*\()(\d+)(\)(?:\.\w+|))\z/', $fn, $m)) {
                $fn = $m[1] . ((int) $m[2] + 1) . $m[3];
            } else if (preg_match('/\A(.*?)(\.\w+|)\z/', $fn, $m) && $m[1] !== "") {
                $fn = $m[1] . " (1)" . $m[2];
            } else {
                $fn .= " (1)";
            }
        }
        foreach ($tried as $tfn) {
            $this->_ufnnext[$tfn] = $fn;
        }
        if ($fn !== "") {
            $this->_ufnidx[$fn] = count($this->ufn);
        }
        $this->ufn[] = $fn;
        $this->docs[] = $doc->with_member_filename($fn);
        $this->_signature = null;
        return $doc;
    }
    /** @param string $text
     * @param string $fn
     * @param ?string $mimetype
     * @return DocumentInfo */
    function add_string_as($text, $fn, $mimetype = null) {
        $doc = DocumentInfo::make_content($this->conf, $text, $mimetype ?? "text/plain")
            ->set_filename($fn);
        return $this->add_as($doc, $fn);
    }

    /** @return list<DocumentInfo> */
    function as_list() {
        return $this->docs;
    }
    /** @return list<int> */
    function document_ids() {
        return array_map(function ($doc) { return $doc->paperStorageId; }, $this->docs);
    }
    /** @return bool */
    function is_empty() {
        return empty($this->docs);
    }
    /** @return int */
    function size() {
        return count($this->docs);
    }
    #[\ReturnTypeWillChange]
    /** @return int */
    function count() {
        return count($this->docs);
    }
    /** @param int $i
     * @return ?DocumentInfo */
    function document_by_index($i) {
        return $this->docs[$i] ?? null;
    }
    /** @param int $i
     * @return DocumentInfo */
    function checked_document_by_index($i) {
        $doc = $this->docs[$i] ?? null;
        if (!$doc) {
            throw new Exception("DocumentInfoSet::checked_document_by_index({$i}) failure");
        }
        return $doc;
    }
    /** @param ?string $fn
     * @return ?DocumentInfo */
    function document_by_filename($fn) {
        $i = is_string($fn) ? $this->_ufnidx[$fn] ?? null : null;
        return $i !== null ? $this->docs[$i] : null;
    }
    /** @param int $i
     * @return ?string */
    function filename_by_index($i) {
        return $this->ufn[$i] ?? null;
    }
    #[\ReturnTypeWillChange]
    /** @return Iterator<DocumentInfo> */
    function getIterator() {
        return new ArrayIterator($this->docs);
    }
    #[\ReturnTypeWillChange]
    /** @param int|string $offset
     * @return bool */
    function offsetExists($offset) {
        return is_int($offset)
            ? isset($this->docs[$offset])
            : is_string($offset) && isset($this->_ufnidx[$offset]);
    }
    #[\ReturnTypeWillChange]
    /** @param int|string $offset
     * @return ?DocumentInfo */
    function offsetGet($offset) {
        if (is_string($offset)) {
            $offset = $this->_ufnidx[$offset] ?? null;
        }
        return is_int($offset) ? $this->docs[$offset] ?? null : null;
    }
    #[\ReturnTypeWillChange]
    function offsetSet($offset, $value) {
        throw new Exception("invalid DocumentInfoSet::offsetSet");
    }
    #[\ReturnTypeWillChange]
    function offsetUnset($offset) {
        throw new Exception("invalid DocumentInfoSet::offsetUnset");
    }

    /** @return bool
     * @deprecated */
    function has_error() {
        return $this->_ms && $this->_ms->has_error();
    }
    /** @return bool */
    function has_message() {
        return $this->_ms && $this->_ms->has_message();
    }
    /** @return MessageSet */
    function message_set() {
        $this->_ms = $this->_ms ?? new MessageSet;
        return $this->_ms;
    }
    /** @return list<MessageItem> */
    function message_list() {
        return $this->_ms ? $this->_ms->message_list() : [];
    }
    /** @param string $msg
     * @return MessageItem */
    function error($msg) {
        return $this->message_set()->error_at(null, $msg);
    }
    /** @param int $timestamp */
    function add_message_timestamp($timestamp) {
        if ($timestamp > $this->_message_timestamp) {
            $this->_message_timestamp = $timestamp;
            $this->_signature = null;
        }
    }

    /** @return ?string */
    private function _tempdir() {
        if (!$this->_have_tempdir) {
            $this->_have_tempdir = true;
            if (!($this->_tempdir = tempdir())) {
                $this->error("<0>Could not create temporary directory");
            }
        }
        return $this->_tempdir;
    }
    /** Check that no documents are blocked, and fetch the content of any
     * placeholder documents, which must be completed before their sizes and
     * checksums are known.
     * @return bool */
    private function _prepare_documents() {
        DocumentInfo::prefetch_dflags($this->docs);
        $ok = true;
        foreach ($this->docs as $doc) {
            if (($doc->is_blocked() || $doc->is_placeholder())
                && !$doc->ensure_content()) {
                foreach ($doc->message_list() as $mi) {
                    $this->message_set()->append_item($mi->with_landmark($doc->export_filename()));
                }
                $ok = false;
            }
        }
        return $ok;
    }

    private function _hotzip_progress() {
        // assign local headers
        $this->_zipi = $this->_zipi ?? [];
        $i = count($this->_zipi);
        $offset = $i === 0 ? 0 : $this->_zipi[$i - 1]->local_end_offset();
        DocumentInfo::prefetch_crc32(array_slice($this->docs, $i));
        while ($i !== count($this->docs)) {
            $this->_zipi[] = $zi = new DocumentInfoSet_ZipInfo;
            $doc = $this->docs[$i];
            $fn = $this->ufn[$i];
            $zi->local_offset = $offset;
            if ($doc->compressible()) {
                $zi->compression = 8;
                $zi->compressed = gzdeflate($doc->content());
                $zi->compressed_length = strlen($zi->compressed);
            } else {
                $zi->compression = 0;
                $zi->compressed_length = $doc->size();
            }
            if ($doc->timestamp > 1) {
                // NB despite timezone, `format` returns relative to UTC
                $dt = new DateTimeImmutable("@" . (int) $doc->timestamp, $doc->conf->timezone());
                if (($y = (int) $dt->format("Y")) > 1980
                    && $y <= 2099) {
                    $zi->date = (int) $dt->format("j")
                        | ((int) $dt->format("n") << 5)
                        | (($y - 1980) << 9);
                    $zi->time = ((int) $dt->format("s") >> 1)
                        | ((int) $dt->format("i") << 5)
                        | ((int) $dt->format("G") << 10);
                }
            }
            if ($zi->compressed_length >= 0xFFFFFFFF
                || $doc->size() >= 0xFFFFFFFF) {
                $ex = pack("vvPP",
                    1,         // ZIP64 tag
                    8 + 8,     // extra block length
                    $doc->size(), // uncompressed size
                    $zi->compressed_length); // compressed size
                $zi->zip64 = true;
            } else {
                $ex = "";
            }
            $zi->localh = pack("VvvvvvVVVvv",
                0x04034b50,    // local file header signature
                !$zi->zip64 ? 10 : 45, // version needed to extract
                1 << 11,       // general purpose bit flag (UTF-8 filename)
                $zi->compression, // compression method
                $zi->time,     // last mod file time
                $zi->date,     // last mod file date
                $doc->integer_crc32(), // crc-32
                !$zi->zip64 ? $zi->compressed_length : 0xFFFFFFFF, // compressed size
                !$zi->zip64 ? $doc->size() : 0xFFFFFFFF, // uncompressed size
                strlen($fn),   // file name length
                strlen($ex)    // extra field length
            ) . $fn . $ex;
            $offset = $zi->local_end_offset();
            ++$i;
        }
    }
    private function _hotzip_final() {
        // assign central headers
        assert(count($this->_zipi) === count($this->docs));
        $n = count($this->_zipi);
        $offset = $n === 0 ? 0 : $this->_zipi[$n - 1]->local_end_offset();
        $central_offset = $offset;
        $zip64 = false;
        for ($i = 0; $i !== $n; ++$i) {
            $zi = $this->_zipi[$i];
            $doc = $this->docs[$i];
            $fn = $this->ufn[$i];
            $zi->central_offset = $offset;
            if ($zi->zip64) {
                $ex = pack("vvPPP",
                    1,         // ZIP64 tag
                    8 + 8 + 8, // extra block length
                    $doc->size(), // uncompressed size
                    $zi->compressed_length, // compressed size
                    $zi->local_offset); // relative offset of local header
                $zip64 = true;
            } else if ($zi->local_offset >= 0xFFFFFFFF) {
                $ex = pack("vvP",
                    1,         // ZIP64 tag
                    8,         // extra block length
                    $zi->local_offset); // relative offset of local header
                $zip64 = true;
            } else {
                $ex = "";
            }
            $zi->centralh = pack("VvvvvvvVVVvvvvvVV",
                0x02014b50,     // central file header signature
                0x300 + 45,     // version made by
                $ex === "" ? 10 : 45, // version needed to extract
                1 << 11,        // general purpose bit flag (UTF-8 filename)
                $zi->compression, // compression method
                $zi->time,      // last mod file time
                $zi->date,      // last mod file date
                $doc->integer_crc32(),  // crc-32
                !$zi->zip64 ? $zi->compressed_length : 0xFFFFFFFF, // compressed size
                !$zi->zip64 ? $doc->size() : 0xFFFFFFFF, // uncompressed size
                strlen($fn),    // file name length
                strlen($ex),    // extra field length
                0,              // file comment length
                0,              // disk number start
                Mimetype::textual($doc->mimetype) ? 1 : 0, // internal file attributes
                0100644 << 16,  // external file attributes
                $ex === "" ? $zi->local_offset : 0xFFFFFFFF // relative offset of local header
            ) . $fn . $ex;
            $offset += strlen($zi->centralh);
        }
        // assign final central offset
        $this->_zipi[] = $zi = new DocumentInfoSet_ZipInfo;
        $zi->central_offset = $offset;
        if ($zip64
            || $offset >= 0xFFFFFFFF
            || count($this->docs) >= 0xFFFF) {
            $ex = pack("VPvvVVPPPP",
                0x06064b50,   // zip64 end of central dir signature
                4 + 4 + 4 + 8 + 8 + 8 + 8, // size of this record
                0x300 + 45,   // version made by
                45,           // version needed to extract
                0,            // number of this disk
                0,            // number of the disk with the start of the central dir
                count($this->docs), // total number of entries in central dir this disk
                count($this->docs), // total number of entries in central dir
                $offset - $central_offset, // size of central dir
                $central_offset // offset of central dir this disk
            ) . pack("VVPV",
                0x07064b50,   // zip64 end of central dir locator
                0,            // number of disk with start of zip64 end of central dir
                $offset,      // offset of zip64 end of central dir
                1);           // total number of disks
        } else {
            $ex = "";
        }
        $zi->centralh = $ex . pack("VvvvvVVv",
            0x06054b50,       // end of central dir signature
            0,                // number of this disk
            0,                // number of the disk with the start of the central dir
            min(count($this->docs), 0xFFFF), // total entries in central dir this disk
            min(count($this->docs), 0xFFFF), // total entries in central dir
            $offset - $central_offset, // size of central dir
            min($central_offset, 0xFFFFFFFF), // offset of start of central dir
            0                 // .ZIP file comment length
        );
    }

    /** @return int */
    private function _hotzip_filesize() {
        $nz = count($this->_zipi);
        assert($nz === count($this->docs) + 1);
        return $this->_zipi[$nz - 1]->central_end_offset();
    }

    private function _hotzip_make() {
        $this->_hotzip_progress();
        if ($this->_ms
            && ($readme_txt = $this->_ms->full_feedback_text()) !== ""
            && ($doc = $this->add_string_as($readme_txt, "README-warnings.txt"))) {
            $doc->set_timestamp($this->_message_timestamp);
            $this->_hotzip_progress();
        }
        $this->_hotzip_final();
    }

    /** @return string */
    private function content_signature() {
        $readme_txt = $this->_ms ? $this->_ms->full_feedback_text() : "";
        if ($this->_signature !== null
            && $this->_signature_messages === $readme_txt) {
            return $this->_signature;
        }
        $s = count($this->docs) . "\n";
        foreach ($this->docs as $doc) {
            $s .= "{$doc->member_filename()}\n{$doc->text_hash()} {$doc->size()} {$doc->timestamp}\n";
        }
        if ($readme_txt !== "") {
            $hash = hash("sha256", $readme_txt);
            $len = strlen($readme_txt);
            $s .= "README-warnings.txt\nsha2-{$hash} {$len} {$this->_message_timestamp}\n";
        }
        $this->_signature = "content.sha2-" . hash("sha256", $s);
        $this->_signature_messages = $readme_txt;
        return $this->_signature;
    }

    /** @return int */
    private function last_modified() {
        $t = $this->_message_timestamp;
        foreach ($this->docs as $doc) {
            $t = max($t, $doc->timeReferenced ?? $doc->timestamp);
        }
        return $t;
    }

    /** @return ?DocumentInfo */
    function make_zip_document() {
        if (!$this->_prepare_documents()) {
            return null;
        }
        if (($dstore_tmp = $this->conf->docstore_tempdir())) {
            $this->_filestore = $dstore_tmp . $this->content_signature() . ".zip";
            // maybe zipfile with that signature already exists
            if (file_exists($this->_filestore)) {
                if (@filemtime($this->_filestore) < Conf::$now - 21600) {
                    @touch($this->_filestore);
                }
                return $this->_make_success_document();
            }
        }

        // otherwise, need to create new .zip
        if (!$this->_filestore) {
            if (!($tempdir = $this->_tempdir())) {
                $this->error("<0>Cannot create temporary directory");
                return null;
            }
            $this->_filestore = "{$tempdir}_hotcrp.zip";
        }

        if (!($out = fopen("{$this->_filestore}~", "wb"))) {
            $this->error("<0>Cannot create temporary file");
            return null;
        }

        $this->_hotzip_make();
        DocumentInfo::prefetch_content($this->docs);

        // write data to stream
        for ($i = 0; $i !== count($this->docs); ++$i) {
            $zi = $this->_zipi[$i];
            $doc = $this->docs[$i];
            $sz = fwrite($out, $zi->localh);
            if ($zi->compressed !== null) {
                $sz += fwrite($out, $zi->compressed);
            } else if (($f = $doc->available_content_file())) {
                $filesize = $doc->size();
                $sz += Downloader::readfile_subrange($out, 0, $filesize, 0, $f, $filesize);
            } else {
                $sz += fwrite($out, $doc->content());
            }
            if ($sz !== $zi->local_end_offset() - $zi->local_offset) {
                $mi = $this->error("<0>Write failure: wrote {$sz}, expected " . ($zi->local_end_offset() - $zi->local_offset));
                $mi->landmark = $this->ufn[$i];
                fclose($out);
                return null;
            }
        }
        $sz = 0;
        foreach ($this->_zipi as $zi) {
            $sz += fwrite($out, $zi->centralh);
        }
        fclose($out);
        if ($sz !== $this->_hotzip_filesize() - $this->_zipi[0]->central_offset) {
            $this->error("<0>Failure creating temporary file (dir @{$this->_zipi[0]->central_offset})");
            return null;
        }

        // success
        rename("{$this->_filestore}~", $this->_filestore);
        return $this->_make_success_document();
    }

    /** @return DocumentInfo */
    private function _make_success_document() {
        return DocumentInfo::make_content_file($this->conf, $this->_filestore, $this->_mimetype)
            ->set_filename($this->_filename)
            ->set_document_type(DTYPE_EXPORT);
    }

    /** @param resource $out
     * @param int $r0
     * @param int $r1 */
    function write_range($out, $r0, $r1) {
        $d0 = 0;
        while ($d0 !== count($this->docs)
               && $this->_zipi[$d0]->local_end_offset() <= $r0) {
            ++$d0;
        }
        $pfd0 = $d1 = $d0;
        while ($d1 !== count($this->docs)
               && $this->_zipi[$d1]->local_offset < $r1) {
            ++$d1;
        }
        while ($d0 !== $d1) {
            set_time_limit(120);
            if ($pfd0 === $d0) {
                $pfd0 = min($d0 + 12, $d1);
                DocumentInfo::prefetch_content(array_slice($this->docs, $d0, $pfd0 - $d0));
            }
            $zi = $this->_zipi[$d0];
            $doc = $this->docs[$d0];
            $p0 = $zi->local_offset;
            $p0 += Downloader::print_subrange($out, $r0, $r1, $p0, $zi->localh);
            if ($zi->compressed !== null) {
                $p0 += Downloader::print_subrange($out, $r0, $r1, $p0, $zi->compressed);
            } else if (($f = $doc->available_content_file())) {
                $p0 += Downloader::readfile_subrange($out, $r0, $r1, $p0, $f, $doc->size());
            } else {
                $p0 += Downloader::print_subrange($out, $r0, $r1, $p0, $doc->content());
            }
            if ($p0 < min($r1, $zi->local_end_offset())) {
                throw new Exception("Failure writing {$this->ufn[$d0]}, wrote " . ($p0 - $zi->local_offset) . ", expected " . (min($r1, $zi->local_end_offset()) - $zi->local_offset));
            }
            ++$d0;
        }
        if ($d0 === count($this->docs)) {
            foreach ($this->_zipi as $zi) {
                Downloader::print_subrange($out, $r0, $r1, $zi->central_offset, $zi->centralh);
            }
        }
    }

    /** @return bool */
    function prepare_download(Downloader $dopt) {
        if (!$this->_filename) {
            throw new Exception("trying to download blank-named DocumentInfoSet");
        }

        if (count($this->docs) === 1
            && !$this->has_message()
            && $dopt->single) {
            $doc = $this->docs[0];
            if ($doc->prepare_download($dopt)) {
                return true;
            }
            foreach ($doc->message_list() as $mi) {
                $this->message_set()->append_item($mi->with_landmark($doc->export_filename()));
            }
            return false;
        }

        if (!$this->_prepare_documents()) {
            return false;
        }
        $dopt->set_mimetype(Mimetype::type_with_charset($this->_mimetype));
        $dopt->set_etag("\"" . $this->content_signature() . "\"");
        $dopt->set_last_modified($this->last_modified());
        if (!$dopt->check_match()) {
            return true;
        }

        $this->_hotzip_make();
        $dopt->set_content_length($this->_hotzip_filesize());
        if (!$dopt->check_ranges()) {
            return true;
        }

        // Print headers
        if (zlib_get_coding_type() !== false) {
            ini_set("zlib.output_compression", "0");
        }
        if ($dopt->range === null) {
            $dopt->set_filename($this->_filename);
        }
        $dopt->set_content_function([$this, "write_range"]);
        if ($dopt->log_user
            && $dopt->will_emit_content_or_redirect()) {
            DocumentInfo::log_download_activity($this->as_list(), $dopt->log_user);
        }
        return true;
    }

    /** @param ?Downloader $dopt
     * @return int */
    function emit($dopt = null) {
        $dopt = $dopt ?? new Downloader;
        if (!$this->prepare_download($dopt)) {
            return 500;
        }
        return $dopt->emit();
    }
}
