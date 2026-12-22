<?php
// t_navigation.php -- HotCRP tests
// Copyright (c) 2006-2024 Eddie Kohler; see LICENSE.

class Navigation_Tester {
    function test_simple() {
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf/?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "butt.com");
        xassert_eqq($ns->php_suffix, "");
        xassert_eqq($ns->resolve("https://foo/bar/baz"), "https://foo/bar/baz");
        xassert_eqq($ns->resolve("http://fooxxx/bar/baz"), "http://fooxxx/bar/baz");
        xassert_eqq($ns->resolve("//foo/bar/baz"), "http://foo/bar/baz");
        xassert_eqq($ns->resolve("/foo/bar/baz"), "http://butt.com/foo/bar/baz");
        xassert_eqq($ns->resolve("after/path"), "http://butt.com/fart/barf/after/path");
        xassert_eqq($ns->resolve("../after/path"), "http://butt.com/fart/after/path");
        xassert_eqq($ns->resolve("?confusion=20"), "http://butt.com/fart/barf/?confusion=20");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf/",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "butt.com");
        xassert_eqq($ns->php_suffix, "");
        xassert_eqq($ns->resolve("after/path"), "http://butt.com/fart/barf/after/path");
        xassert_eqq($ns->resolve("../after/path"), "http://butt.com/fart/after/path");
        xassert_eqq($ns->resolve("?confusion=20"), "http://butt.com/fart/barf/?confusion=20");
        xassert_eqq($ns->resolve("#ass"), "http://butt.com/fart/barf/#ass");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf?whatever",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "butt.com");
        xassert_eqq($ns->php_suffix, "");
        xassert_eqq($ns->resolve("after/path"), "http://butt.com/fart/after/path");
        xassert_eqq($ns->resolve("../after/path"), "http://butt.com/after/path");
        xassert_eqq($ns->resolve("../../after/path"), "http://butt.com/after/path");
        xassert_eqq($ns->resolve("?confusion=20"), "http://butt.com/fart/barf?confusion=20");
        xassert_eqq($ns->resolve("#ass"), "http://butt.com/fart/barf#ass");
    }

    function test_resolve_within() {
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf/?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->resolve_within("https://foo/bar/baz", "/fart/"), null);
        xassert_eqq($ns->resolve_within("//fooxxx/bar/baz", "/fart/"), null);
        xassert_eqq($ns->resolve_within("/fart/foo/bar/baz", "/fart/"), "http://butt.com/fart/foo/bar/baz");
        xassert_eqq($ns->resolve_within("/fart/foo/../baz", "/fart/"), "http://butt.com/fart/baz");
        xassert_eqq($ns->resolve_within("/fart/foo/../baz", "/fart/"), "http://butt.com/fart/baz");
        xassert_eqq($ns->resolve_within("foo/../baz", "/fart/"), "http://butt.com/fart/baz");
        xassert_eqq($ns->resolve_within("foo/..", "/fart/"), "http://butt.com/fart/");
        xassert_eqq($ns->resolve_within("foo/../", "/fart/"), "http://butt.com/fart/");
        xassert_eqq($ns->resolve_within("./foo/././../", "/fart/"), "http://butt.com/fart/");
        xassert_eqq($ns->resolve_within("./fo1/fo2/././../?x#a", "/fart/"), "http://butt.com/fart/fo1/?x#a");
        xassert_eqq($ns->resolve_within("./fo1/.afo2/a.fo3/././../?x#a", "/fart/"), "http://butt.com/fart/fo1/.afo2/?x#a");
        xassert_eqq($ns->resolve_within("./fo1/fo2/././../?x#a", "httpx://fart.com"), "httpx://fart.com/fo1/?x#a");
        xassert_eqq($ns->resolve_within("httpx://fart.com/./fo1/fo2/././../?x#a", "httpx://fart.com"), "httpx://fart.com/fo1/?x#a");

        xassert_eqq($ns->resolve_within("https://foo/bar/baz", "/fart"), null);
        xassert_eqq($ns->resolve_within("//fooxxx/bar/baz", "/fart"), null);
        xassert_eqq($ns->resolve_within("/fart/foo/bar/baz", "/fart"), "http://butt.com/fart/foo/bar/baz");
        xassert_eqq($ns->resolve_within("/fart/foo/../baz", "/fart"), "http://butt.com/fart/baz");
        xassert_eqq($ns->resolve_within("/fart/foo/../baz", "/fart"), "http://butt.com/fart/baz");
        xassert_eqq($ns->resolve_within("foo/../fart", "/fart"), "http://butt.com/fart/");
        xassert_eqq($ns->resolve_within("foo/..", "/fart"), null);
        xassert_eqq($ns->resolve_within("./foo/././../fart", "/fart"), "http://butt.com/fart/");
        xassert_eqq($ns->resolve_within("./foo/././../farting", "/fart"), null);
        xassert_eqq($ns->resolve_within("/fart/barf/"), "http://butt.com/fart/barf/");
        xassert_eqq($ns->resolve_within("/fort/bark/"), null);

        $nav = NavigationState::make_base("https://y.com/z/q/");
        xassert_eqq($nav->resolve_within("/z/q/a/b"), "https://y.com/z/q/a/b");
        xassert_eqq($nav->resolve_within("/z/q"), "https://y.com/z/q/");
        xassert_eqq($nav->resolve_within("../q/", "https://y.com/z/q/"), "https://y.com/z/q/");
        xassert_eqq($nav->resolve_within("../q/", ""), "https://y.com/z/q/");

        // browsers treat `%2e` as `.` and `\` as `/` in paths
        xassert_eqq($ns->resolve_within("foo/%2e%2e/%2E%2e/barf", "/fart/"), null);
        xassert_eqq($ns->resolve_within("foo/.%2e/%2e./barf", "/fart/"), null);
        xassert_eqq($ns->resolve_within("/fart/%2e%2e/barf", "/fart/"), null);
        xassert_eqq($ns->resolve_within("foo/%2e%2e/baz?q=%2e%2e", "/fart/"), "http://butt.com/fart/baz?q=%2e%2e");
        xassert_eqq($ns->resolve_within("foo\\..\\..\\barf", "/fart/"), null);
        xassert_eqq($ns->resolve_within("\\\\evil.example/", "/fart/"), null);
        xassert_eqq($ns->resolve_within("foo\\baz", "/fart/"), "http://butt.com/fart/foo/baz");
    }

    const FL_OSF = 1;
    const FL_OSN = 2;
    const FL_OSFN = 3;
    const FL_NO_PATHINFO = 4;
    const FL_OSFONLY = 5;

    /** @param string $request_uri
     * @param string $script_name
     * @param string $script_file
     * @param ?string $path_info
     * @param int $flags
     * @return NavigationState */
    static private function make_navstate_file($request_uri, $script_name, $script_file, $path_info = null, $flags = 0, $extra = []) {
        $args = [
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "REQUEST_URI" => $request_uri,
            "SCRIPT_FILENAME" => "/test/installation/" . $script_file,
            "SCRIPT_NAME" => urldecode($script_name)
        ];
        assert($path_info !== null || $flags === 0);
        if (isset($path_info)) {
            if (($flags & self::FL_NO_PATHINFO) === 0) {
                $args["PATH_INFO"] = $path_info;
            }
            if (($flags & self::FL_OSF) !== 0) {
                $args["ORIG_SCRIPT_FILENAME"] = $args["SCRIPT_FILENAME"] . $path_info;
            }
            if (($flags & self::FL_OSN) !== 0) {
                $args["ORIG_SCRIPT_NAME"] = $args["SCRIPT_NAME"] . $path_info;
            }
        }
        return NavigationState::make_server(array_merge($args, $extra));
    }

    /** @param string $request_uri
     * @param string $script_name
     * @param ?string $path_info
     * @param int $flags
     * @return NavigationState */
    static private function make_navstate($request_uri, $script_name, $path_info = null, $flags = 0) {
        return self::make_navstate_file($request_uri, $script_name, "index.php", $path_info, $flags);
    }

    /** @param NavigationState $ns */
    static private function assert_navstate($ns, $base_path, $page, $path, $unproxied = false) {
        xassert_eqq($ns->base_path, $base_path);
        xassert_eqq($ns->page, $page);
        xassert_eqq($ns->path, $path);
        xassert_eqq($ns->unproxied, $unproxied);
    }

    // `resolve_relative_path` merges `$path` with `$ref`, then applies RFC 3986
    // remove_dot_segments. Two properties matter to `resolve_within`, which uses
    // the result for a prefix containment check: a `.` or `..` in final position
    // leaves a trailing slash, and the result is never empty.
    function test_resolve_relative_path() {
        $tests = [
            // no dot segments: returned unchanged
            ["/a/b", "/base/ref", "/a/b"],
            ["/", "/base/ref", "/"],
            ["/.well-known/x", "/base/ref", "/.well-known/x"],
            ["/a/.b", "/base/ref", "/a/.b"],
            ["/a/..b", "/base/ref", "/a/..b"],
            // interior dot segments collapse
            ["/a/./b", "/base/ref", "/a/b"],
            ["/a/../b", "/base/ref", "/b"],
            ["/a/b/../c", "/base/ref", "/a/c"],
            ["/x/./././y", "/base/ref", "/x/y"],
            ["/a/b/c/../../d", "/base/ref", "/a/d"],
            // a trailing dot segment leaves a trailing slash
            ["/a/.", "/base/ref", "/a/"],
            ["/a/b/.", "/base/ref", "/a/b/"],
            ["/a/b/./", "/base/ref", "/a/b/"],
            ["/a/b/..", "/base/ref", "/a/"],
            // reduction to the root yields "/", never ""
            ["/.", "/base/ref", "/"],
            ["/..", "/base/ref", "/"],
            ["/a/..", "/base/ref", "/"],
            ["/a/b/../..", "/base/ref", "/"],
            // `..` cannot escape the root
            ["/a/../../b", "/base/ref", "/b"],
            // a relative path merges with the reference first
            ["./x", "/base/ref", "/base/x"],
            ["../y", "/base/ref", "/y"],
            ["a/../b", "/base/ref", "/base/b"],
            ["..", "/base/ref", "/"],
            ["a", "/base/ref", "/base/a"],
            // empty segments are preserved
            ["/a//b/..", "/base/ref", "/a//"]
        ];
        foreach ($tests as $t) {
            xassert_eqq(NavigationState::resolve_relative_path($t[0], $t[1]), $t[2],
                        "resolve_relative_path({$t[0]}, {$t[1]})");
        }
    }

    function test_analyze_apache_fpm_proxy() {
        // ProxyPass /base fcgi://localhost:9000/$hotcrp/index.php
        // ProxyFCGIBackendType FPM

        $ns = self::make_navstate("/base", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base", "/base", "/", self::FL_NO_PATHINFO | self::FL_OSF);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/", "/base", "/", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index", "/base", "/index", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index.php", "/base", "/index.php", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/ind%65x.php", "/base", "/index.php", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/search", "/base", "/search", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/search.php", "/base", "/search.php", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/assign/1", "/base", "/assign/1", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign/%31", "/base", "/assign/1", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign.php/1", "/base", "/assign.php/1", self::FL_OSFN);
        self::assert_navstate($ns, "/base/", "assign", "/1");
    }

    function test_analyze_apache_generic_proxy() {
        // ProxyPass /base fcgi://localhost:9000/$hotcrp/index.php
        // ProxyFCGIBackendType GENERIC

        $ns = self::make_navstate("/base", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/", "/base/", "/", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index", "/base/index", "/index", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index.php", "/base/index.php", "/index.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/ind%65x.php", "/base/index.php", "/index.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/search", "/base/search", "/search", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/search.php", "/base/search.php", "/search.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/assign/1", "/base/assign/1", "/assign/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign/%31", "/base/assign/1", "/assign/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign.php/1", "/base/assign.php/1", "/assign.php/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/base/", "assign", "/1");
    }

    function test_analyze_apache_scriptalias() {
        // ScriptAlias "/base" "/$hotcrp/index.php"

        $ns = self::make_navstate("/base", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/", "/base", "/");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index", "/base", "/index");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index.php", "/base", "/index.php");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/ind%65x.php", "/base", "/index.php");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/search", "/base", "/search");
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/search.php", "/base", "/search.php");
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/assign/1", "/base", "/assign/1");
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign/%31", "/base", "/assign/1");
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign.php/1", "/base", "/assign.php/1");
        self::assert_navstate($ns, "/base/", "assign", "/1");
    }

    function test_analyze_apache_module() {
        // Alias "/base" "/$hotcrp"
        // DirectoryIndex index.php

        $ns = self::make_navstate("/base/", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index.php", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/ind%65x.php", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate_file("/base/search.php", "/base/search.php", "search.php");
        self::assert_navstate($ns, "/base/", "search", "", true);

        $ns = self::make_navstate_file("/base/assign.php/1", "/base/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);

        $ns = self::make_navstate_file("/base/assign.php/%31", "/base/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);
    }

    function test_analyze_apache_module_rewrite() {
        // Alias "/base" "/$hotcrp"
        // DirectoryIndex index.php
        // + RewriteRules to add `.php` suffix

        $ns = self::make_navstate("/base/", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/index", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/index.php", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/ind%65x.php", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate_file("/base/search", "/base/search.php", "search.php");
        self::assert_navstate($ns, "/base/", "search", "", true);

        $ns = self::make_navstate_file("/base/search.php", "/base/search.php", "search.php");
        self::assert_navstate($ns, "/base/", "search", "", true);

        $ns = self::make_navstate_file("/base/assign/1", "/base/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);

        $ns = self::make_navstate_file("/base/assign/%31", "/base/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);

        $ns = self::make_navstate_file("/base/assign.php/1", "/base/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);
    }

    function test_analyze_apache_module_fallback() {
        // Alias "/base" "/$hotcrp"
        // DirectoryIndex index.php

        $ns = self::make_navstate("/base/", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/index", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/index.php", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/ind%65x.php", "/base/index.php");
        self::assert_navstate($ns, "/base/", "index", "", true);

        $ns = self::make_navstate("/base/search", "/base/index.php");
        self::assert_navstate($ns, "/base/", "search", "", true);

        $ns = self::make_navstate_file("/base/search.php", "/base/search.php", "search.php");
        self::assert_navstate($ns, "/base/", "search", "", true);

        $ns = self::make_navstate("/base/assign/1", "/base/index.php");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);

        $ns = self::make_navstate("/base/assign/%31", "/base/index.php");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);

        $ns = self::make_navstate_file("/base/assign.php/1", "/base/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/base/", "assign", "/1", true);
    }

    function test_analyze_nginx() {
        // fastcgi_pass 127.0.0.1:9000
        // fastcgi_split_path_info

        $ns = self::make_navstate("/base/", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/index.php", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/ind%65x.php", "/base");
        self::assert_navstate($ns, "/base/", "index", "");

        $ns = self::make_navstate("/base/search", "/base");
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/search.php", "/base");
        self::assert_navstate($ns, "/base/", "search", "");

        $ns = self::make_navstate("/base/assign/1", "/base");
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign/%31", "/base");
        self::assert_navstate($ns, "/base/", "assign", "/1");

        $ns = self::make_navstate("/base/assign.php/1", "/base");
        self::assert_navstate($ns, "/base/", "assign", "/1");
    }


    function test_analyze_encbase_apache_fpm_proxy() {
        // ProxyPass /base fcgi://localhost:9000/$hotcrp/index.php
        // ProxyFCGIBackendType FPM

        $ns = self::make_navstate("/%62%61se/", "/%62%61se", "/", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index", "/%62%61se", "/index", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index.php", "/%62%61se", "/index.php", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/ind%65x.php", "/%62%61se", "/index.php", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/search", "/%62%61se", "/search", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/search.php", "/%62%61se", "/search.php", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/assign/1", "/%62%61se", "/assign/1", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign/%31", "/%62%61se", "/assign/1", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign.php/1", "/%62%61se", "/assign.php/1", self::FL_OSFN);
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");
    }

    function test_analyze_encbase_apache_generic_proxy() {
        // ProxyPass /base fcgi://localhost:9000/$hotcrp/index.php
        // ProxyFCGIBackendType GENERIC

        $ns = self::make_navstate("/%62%61se/", "/%62%61se/", "/", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index", "/%62%61se/index", "/index", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index.php", "/%62%61se/index.php", "/index.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/ind%65x.php", "/%62%61se/index.php", "/index.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/search", "/%62%61se/search", "/search", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/search.php", "/%62%61se/search.php", "/search.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/assign/1", "/%62%61se/assign/1", "/assign/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign/%31", "/%62%61se/assign/1", "/assign/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign.php/1", "/%62%61se/assign.php/1", "/assign.php/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");
    }

    function test_analyze_encbase_apache_scriptalias() {
        // ScriptAlias "/base" "/$hotcrp/index.php"

        $ns = self::make_navstate("/%62%61se/", "/%62%61se", "/");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index", "/%62%61se", "/index");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index.php", "/%62%61se", "/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/ind%65x.php", "/%62%61se", "/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/search", "/%62%61se", "/search");
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/search.php", "/%62%61se", "/search.php");
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/assign/1", "/%62%61se", "/assign/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign/%31", "/%62%61se", "/assign/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign.php/1", "/%62%61se", "/assign.php/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");
    }

    function test_analyze_encbase_apache_module() {
        // Alias "/base" "/$hotcrp"
        // DirectoryIndex index.php

        $ns = self::make_navstate("/%62%61se/", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index.php", "/%62%61se/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "", true);

        $ns = self::make_navstate("/%62%61se/ind%65x.php", "/%62%61se/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "", true);

        $ns = self::make_navstate_file("/%62%61se/search.php", "/%62%61se/search.php", "search.php");
        self::assert_navstate($ns, "/%62%61se/", "search", "", true);

        $ns = self::make_navstate_file("/%62%61se/assign.php/1", "/%62%61se/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1", true);

        $ns = self::make_navstate_file("/%62%61se/assign.php/%31", "/%62%61se/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1", true);
    }

    function test_analyze_encbase_apache_module_rewrite() {
        // Alias "/base" "/$hotcrp"
        // DirectoryIndex index.php
        // + RewriteRules to add `.php` suffix

        $ns = self::make_navstate("/%62%61se/", "/%62%61se/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "", true);

        $ns = self::make_navstate("/%62%61se/index", "/%62%61se/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "", true);

        $ns = self::make_navstate("/%62%61se/index.php", "/%62%61se/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "", true);

        $ns = self::make_navstate("/%62%61se/ind%65x.php", "/%62%61se/index.php");
        self::assert_navstate($ns, "/%62%61se/", "index", "", true);

        $ns = self::make_navstate_file("/%62%61se/search", "/%62%61se/search.php", "search.php");
        self::assert_navstate($ns, "/%62%61se/", "search", "", true);

        $ns = self::make_navstate_file("/%62%61se/search.php", "/%62%61se/search.php", "search.php");
        self::assert_navstate($ns, "/%62%61se/", "search", "", true);

        $ns = self::make_navstate_file("/%62%61se/assign/1", "/%62%61se/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1", true);

        $ns = self::make_navstate_file("/%62%61se/assign/%31", "/%62%61se/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1", true);

        $ns = self::make_navstate_file("/%62%61se/assign.php/1", "/%62%61se/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1", true);
    }

    function test_analyze_encbase_nginx() {
        // fastcgi_pass 127.0.0.1:9000
        // fastcgi_split_path_info

        $ns = self::make_navstate("/%62%61se/", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/index.php", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/ind%65x.php", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "index", "");

        $ns = self::make_navstate("/%62%61se/search", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/search.php", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "search", "");

        $ns = self::make_navstate("/%62%61se/assign/1", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign/%31", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");

        $ns = self::make_navstate("/%62%61se/assign.php/1", "/%62%61se");
        self::assert_navstate($ns, "/%62%61se/", "assign", "/1");
    }


    function test_analyze_root_apache_fpm_proxy() {
        // ProxyPass / fcgi://localhost:9000/$hotcrp/index.php/
        // ProxyFCGIBackendType FPM

        $ns = self::make_navstate("/", "/", "/", self::FL_OSF);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index", "/index", "/index", self::FL_OSF);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index.php", "/index.php", "/index.php", self::FL_OSF);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/ind%65x.php", "/", "/index.php", self::FL_OSF);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/search", "/search", "/search", self::FL_OSF);
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/search.php", "/search.php", "/search.php", self::FL_OSF);
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/assign/1", "/assign/1", "/assign/1", self::FL_OSF);
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign/%31", "/assign/1", "/assign/1", self::FL_OSF);
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign.php/1", "/assign.php/1", "/assign.php/1", self::FL_OSF);
        self::assert_navstate($ns, "/", "assign", "/1");
    }

    function test_analyze_root_apache_generic_proxy() {
        // ProxyPass / fcgi://localhost:9000/$hotcrp/index.php
        // ProxyFCGIBackendType GENERIC

        $ns = self::make_navstate("/", "/", "/", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index", "/index", "/index", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index.php", "/index.php", "/index.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/ind%65x.php", "/index.php", "/index.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/search", "/search", "/search", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/search.php", "/search.php", "/search.php", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/assign/1", "/assign/1", "/assign/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign/%31", "/assign/1", "/assign/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign.php/1", "/assign.php/1", "/assign.php/1", self::FL_OSFONLY);
        self::assert_navstate($ns, "/", "assign", "/1");
    }

    function test_analyze_root_apache_scriptalias() {
        // ScriptAlias "/" "/$hotcrp/index.php/"

        $ns = self::make_navstate("/", "", "/");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index", "", "/index");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index.php", "", "/index.php");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/ind%65x.php", "", "/index.php");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/search", "", "/search");
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/search.php", "", "/search.php");
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/assign/1", "", "/assign/1");
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign/%31", "", "/assign/1");
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign.php/1", "", "/assign.php/1");
        self::assert_navstate($ns, "/", "assign", "/1");
    }

    function test_analyze_root_apache_module() {
        // Alias "/" "/$hotcrp"
        // DirectoryIndex index.php

        $ns = self::make_navstate("/", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate("/index.php", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate("/ind%65x.php", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate_file("/search.php", "/search.php", "search.php");
        self::assert_navstate($ns, "/", "search", "", true);

        $ns = self::make_navstate_file("/assign.php/1", "/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/", "assign", "/1", true);

        $ns = self::make_navstate_file("/assign.php/%31", "/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/", "assign", "/1", true);
    }

    function test_analyze_root_apache_module_rewrite() {
        // Alias "/" "/$hotcrp"
        // DirectoryIndex index.php
        // + RewriteRules to add `.php` suffix

        $ns = self::make_navstate("/", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate("/index", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate("/index.php", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate("/ind%65x.php", "/index.php");
        self::assert_navstate($ns, "/", "index", "", true);

        $ns = self::make_navstate_file("/search", "/search.php", "search.php");
        self::assert_navstate($ns, "/", "search", "", true);

        $ns = self::make_navstate_file("/search.php", "/search.php", "search.php");
        self::assert_navstate($ns, "/", "search", "", true);

        $ns = self::make_navstate_file("/assign/1", "/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/", "assign", "/1", true);

        $ns = self::make_navstate_file("/assign/%31", "/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/", "assign", "/1", true);

        $ns = self::make_navstate_file("/assign.php/1", "/assign.php", "assign.php", "/1");
        self::assert_navstate($ns, "/", "assign", "/1", true);
    }

    function test_analyze_root_nginx() {
        // fastcgi_pass 127.0.0.1:9000
        // fastcgi_split_path_info

        $ns = self::make_navstate("/", "");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index", "");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/index.php", "");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/ind%65x.php", "");
        self::assert_navstate($ns, "/", "index", "");

        $ns = self::make_navstate("/search", "");
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/search.php", "");
        self::assert_navstate($ns, "/", "search", "");

        $ns = self::make_navstate("/assign/1", "");
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign/%31", "");
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign.php/1", "");
        self::assert_navstate($ns, "/", "assign", "/1");

        $ns = self::make_navstate("/assign.php/%3F", "");
        self::assert_navstate($ns, "/", "assign", "/%3F");
    }

    function test_php_suffix_override() {
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SERVER_SOFTWARE" => "Apache 2.4", "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf/?butt",
            "SCRIPT_NAME" => "/fart",
            "HOTCRP_PHP_SUFFIX" => ".xxx"
        ]);
        xassert_eqq($ns->php_suffix, ".xxx");
    }

    function test_double_slash() {
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "hotcrap.com", "SERVER_PORT" => 443,
            "SERVER_SORTWARE" => "nginx/1.28.1", "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "//wp-content/about.php",
            "DOCUMENT_URI" => "/wp-content/about.php",
            "SCRIPT_NAME" => ""
        ]);
        xassert_eqq($ns->page, "wp-content");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "//fart/barf//?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->page, "barf");
        xassert_eqq($ns->site_path_relative, "/fart/");
        xassert_eqq($ns->path, "/");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "////fart////barf////?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->page, "barf");
        xassert_eqq($ns->site_path_relative, "/fart/");
        xassert_eqq($ns->path, "/");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf/?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->page, "barf");
        xassert_eqq($ns->site_path_relative, "../");
        xassert_eqq($ns->path, "/");
    }

    function test_colon_page_not_relative() {
        // a page containing `:` must not start a relative URL, where it
        // would be parsed as a scheme
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/javascript:alert(1)?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->page, "javascript:alert(1)");
        xassert_eqq($ns->base_path_relative, "/fart/");
        xassert_eqq($ns->site_path_relative, "/fart/");
        xassert_eqq($ns->siteurl($ns->raw_page), "/fart/javascript:alert(1)");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/javascript:alert(1)/barf",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->page, "javascript:alert(1)");
        xassert_eqq($ns->site_path_relative, "../");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/u/0/javascript:alert(1)",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->shift_path_components(2), "javascript:alert(1)");
        xassert_eqq($ns->site_path_relative, "/fart/u/0/");
        xassert_eqq($ns->siteurl($ns->raw_page), "/fart/u/0/javascript:alert(1)");

        // other pages still get an empty relative prefix
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/barf?butt",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->site_path_relative, "");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "butt.com", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__,
            "REQUEST_URI" => "/fart/u/0/barf",
            "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->shift_path_components(2), "barf");
        xassert_eqq($ns->site_path_relative, "");
    }

    function test_server_numbered_host() {
        $ns = NavigationState::make_server([
            "HTTP_HOST" => "example.com", "SERVER_PORT" => 8080,
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "example.com");
        xassert_eqq($ns->server, "http://example.com");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "127.0.0.1", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "127.0.0.1");
        xassert_eqq($ns->server, "http://127.0.0.1");

        $ns = NavigationState::make_server([
            "HTTP_HOST" => "[::1]", "SERVER_PORT" => 8080,
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "[::1]");
        xassert_eqq($ns->server, "http://[::1]");

        $ns = NavigationState::make_server([
            "SERVER_NAME" => "[::1]:8080", "SERVER_PORT" => 8080,
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "[::1]");
        xassert_eqq($ns->server, "http://[::1]:8080");
        // `SERVER_NAME` may hold an unbracketed IPv6 address
        $ns = NavigationState::make_server([
            "SERVER_NAME" => "::1", "SERVER_PORT" => 8080,
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "[::1]");
        xassert_eqq($ns->server, "http://[::1]:8080");

        $ns = NavigationState::make_server([
            "SERVER_NAME" => "2001:db8::5", "SERVER_PORT" => 80,
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
        xassert_eqq($ns->host, "[2001:db8::5]");
        xassert_eqq($ns->server, "http://[2001:db8::5]");
    }

    /** @param array<string,mixed> $server
     * @return NavigationState */
    private function make_server_at($server) {
        return NavigationState::make_server($server + [
            "SCRIPT_FILENAME" => __FILE__, "REQUEST_URI" => "/fart", "SCRIPT_NAME" => "/fart"
        ]);
    }

    function test_server_port() {
        // a `Host` header names the port the client used; without a port, it
        // means the scheme's default, whatever port the server listens on
        $ns = $this->make_server_at([
            "HTTP_HOST" => "hotcrp.example.org", "HTTP_X_FORWARDED_PROTO" => "https",
            "SERVER_PORT" => 80
        ]);
        xassert_eqq($ns->host, "hotcrp.example.org");
        xassert_eqq($ns->server, "https://hotcrp.example.org");
        xassert_eqq($ns->resolve("paper/1"), "https://hotcrp.example.org/paper/1");

        $ns = $this->make_server_at([
            "HTTP_HOST" => "hotcrp.example.org", "HTTPS" => "on", "SERVER_PORT" => 8443
        ]);
        xassert_eqq($ns->server, "https://hotcrp.example.org");

        $ns = $this->make_server_at([
            "HTTP_HOST" => "hotcrp.example.org:8443", "HTTPS" => "on", "SERVER_PORT" => 8443
        ]);
        xassert_eqq($ns->host, "hotcrp.example.org");
        xassert_eqq($ns->server, "https://hotcrp.example.org:8443");

        $ns = $this->make_server_at([
            "HTTP_HOST" => "[2001:db8::5]", "REQUEST_SCHEME" => "https", "SERVER_PORT" => 8443
        ]);
        xassert_eqq($ns->host, "[2001:db8::5]");
        xassert_eqq($ns->server, "https://[2001:db8::5]");

        // without a `Host` header, a nondefault server port is added
        $ns = $this->make_server_at([
            "SERVER_NAME" => "example.com", "SERVER_PORT" => 8080
        ]);
        xassert_eqq($ns->host, "example.com");
        xassert_eqq($ns->server, "http://example.com:8080");

        $ns = $this->make_server_at([
            "HTTP_HOST" => "", "SERVER_NAME" => "example.com", "HTTPS" => "on", "SERVER_PORT" => 443
        ]);
        xassert_eqq($ns->server, "https://example.com");

        $ns = $this->make_server_at([
            "SERVER_NAME" => "[::1]", "SERVER_PORT" => 8080
        ]);
        xassert_eqq($ns->host, "[::1]");
        xassert_eqq($ns->server, "http://[::1]:8080");

        $ns = $this->make_server_at(["SERVER_PORT" => 8080]);
        xassert_eqq($ns->host, "localhost");
        xassert_eqq($ns->server, "http://localhost:8080");
    }

    function test_base_numbered_host() {
        $ns = NavigationState::make_base("http://example.com:8080/fart/");
        xassert_eqq($ns->host, "example.com");
        xassert_eqq($ns->server, "http://example.com:8080");
        xassert_eqq($ns->base_path, "/fart/");

        $ns = NavigationState::make_base("http://127.0.0.1/fart/");
        xassert_eqq($ns->host, "127.0.0.1");
        xassert_eqq($ns->server, "http://127.0.0.1");

        $ns = NavigationState::make_base("http://[::1]:8080/fart/");
        xassert_eqq($ns->host, "[::1]");
        xassert_eqq($ns->server, "http://[::1]:8080");

        $ns = NavigationState::make_base("https://[2001:db8::5]:8080/fart/");
        xassert_eqq($ns->host, "[2001:db8::5]");
        xassert_eqq($ns->server, "https://[2001:db8::5]:8080");

        $ns = NavigationState::make_base("https://[2001:db8::5]/fart/");
        xassert_eqq($ns->host, "[2001:db8::5]");
        xassert_eqq($ns->server, "https://[2001:db8::5]");

        $ns = NavigationState::make_base("https://example.com/fart/");
        xassert_eqq($ns->host, "example.com");
        xassert_eqq($ns->server, "https://example.com");

        $ns = NavigationState::make_base("http://[::1]:8080");
        xassert_eqq($ns->host, "[::1]");
        xassert_eqq($ns->server, "http://[::1]:8080");

        $ns = NavigationState::make_base("http://example.com");
        xassert_eqq($ns->host, "example.com");
        xassert_eqq($ns->server, "http://example.com");
    }

    function test_test_mode() {
        xassert(Navigation::$test_mode > 0);
        Navigation::headers_reset();
        xassert_eqq(Navigation::http_response_code(300), 200);
        xassert_eqq(Navigation::http_response_code(), 300);
        xassert_eqq(Navigation::http_response_code(), 300);
        Navigation::header("Fart: Barf");
        xassert_eqq(Navigation::headers_list(), ["Fart: Barf"]);
        Navigation::header("F:B");
        Navigation::header("fart: Barf7");
        xassert_eqq(Navigation::headers_list(), ["F:B", "fart: Barf7"]);
        Navigation::header("Content-Type: Bad");
        Navigation::header("Content-Type_Options: None");
        Navigation::header("FART: Barf7 Ass", false);
        xassert_eqq(Navigation::headers_list(), ["F:B", "fart: Barf7", "Content-Type: Bad", "Content-Type_Options: None", "FART: Barf7 Ass"]);
        Navigation::header("Content-Type: Good");
        xassert_eqq(Navigation::headers_list(), ["F:B", "fart: Barf7", "Content-Type_Options: None", "FART: Barf7 Ass", "Content-Type: Good"]);
        Navigation::headers_reset();
    }
}
