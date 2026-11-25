<?php
// t_fmt.php -- HotCRP tests
// Copyright (c) 2006-2025 Eddie Kohler; see LICENSE.

#[RequireDb(false)]
class Fmt_Tester {
    function test_percent_templates() {
        $ms = new Fmt;
        $ms->addj(["Hello", "Bonjour"]);
        $ms->addj(["ax", "a"]);
        $ms->addj(["ax", "b"]);
        $ms->addj(["bx", "a", 2]);
        $ms->addj(["bx", "b"]);
        $ms->addj(["fart", "fart example A", ["{0}=bob", "{0}=bob"]]);
        $ms->addj(["fart", "fart example B", ["{0}^=bob"]]);
        $ms->addj(["fart", "fart example C"]);
        $ms->addj(["in" => "fox-saying", "out" => "What the fox said"]);
        $ms->addj(["in" => "fox-saying", "out" => "What the {fox} said", "require" => ["{fox}"]]);
        $ms->addj(["in" => "butt", "out" => "Ass", "template" => true]);
        $ms->define_override("test103", "%BUTT% %% %s %BU%%MAN%%BUTT%");
        xassert_eqq($ms->_("Hello"), "Bonjour");
        xassert_eqq($ms->_("ax"), "b");
        xassert_eqq($ms->_("bx"), "a");
        xassert_eqq($ms->_("fart"), "fart example C");
        xassert_eqq($ms->_("fart", "bobby"), "fart example B");
        xassert_eqq($ms->_("fart", "bob"), "fart example A");
        xassert_eqq($ms->_i("fox-saying"), "What the fox said");
        xassert_eqq($ms->_i("fox-saying", new FmtArg("fox", "Animal")), "What the Animal said");
        xassert_eqq($ms->_i("test103"), "Ass %% %s %BU%%MAN%Ass");

        $ms->addj(["in" => "butt", "out" => "normal butt"]);
        $ms->addj(["in" => "butt", "out" => "fat butt", "require" => ["$1[fat]"]]);
        $ms->addj(["in" => "butt", "out" => "two butts", "require" => ["$1[count]>1"], "priority" => 1]);
        $ms->addj(["in" => "butt", "out" => "three butts", "require" => ["$1[count]>2"], "priority" => 2]);
        xassert_eqq($ms->_("butt"), "normal butt");
        xassert_eqq($ms->_("butt", []), "normal butt");
        xassert_eqq($ms->_("butt", ["thin" => true]), "normal butt");
        xassert_eqq($ms->_("butt", ["fat" => true]), "fat butt");
        xassert_eqq($ms->_("butt", ["fat" => false]), "normal butt");
        xassert_eqq($ms->_("butt", ["fat" => true, "count" => 2]), "two butts");
        xassert_eqq($ms->_("butt", ["fat" => false, "count" => 2]), "two butts");
        xassert_eqq($ms->_("butt", ["fat" => true, "count" => 3]), "three butts");
        xassert_eqq($ms->_("butt", ["fat" => false, "count" => 2.1]), "three butts");
    }

    function test_contexts() {
        $ms = new Fmt;
        $ms->addj(["Hello", "Hello"]);
        $ms->addj(["hello", "Hello", "Hello1"]);
        $ms->addj(["hello/yes", "Hello", "Hello2"]);
        $ms->addj(["hellop", "Hello", "Hellop", 2]);
        xassert_eqq($ms->_c(null, "Hello"), "Hello");
        xassert_eqq($ms->_c("hello", "Hello"), "Hello1");
        xassert_eqq($ms->_c("hello/no", "Hello"), "Hello1");
        xassert_eqq($ms->_c("hello/yes", "Hello"), "Hello2");
        xassert_eqq($ms->_c("hello/yes/whatever", "Hello"), "Hello2");
        xassert_eqq($ms->_c("hello/ye", "Hello"), "Hello1");
        xassert_eqq($ms->_c("hello/yesp", "Hello"), "Hello1");
    }

    function test_braces() {
        $ms = new Fmt;
        $ms->addj(["Hello", "Bonjour"]);
        $ms->addj(["{} friend", "{} amis", ["$1 ≠ 1"]]);
        $ms->addj(["{} friend", "{} ami"]);
        xassert_eqq($ms->_("Hello"), "Bonjour");
        xassert_eqq($ms->_("{} friend", 1), "1 ami");
        xassert_eqq($ms->_("{} friend", 0), "0 amis");
        xassert_eqq($ms->_("{} friend", 2), "2 amis");
        xassert_eqq($ms->_("{0[foo]} friend", ["foo" => 3]), "3 friend");
        xassert_eqq($ms->_("{0[foo]} friend", ["foo" => "&"]), "& friend");
        xassert_eqq($ms->_("{:html} friend", "&"), "&amp; friend");
        xassert_eqq($ms->_("{:url} friend", "&"), "%26 friend");
        xassert_eqq($ms->_("{:list} friend", ["a", "b"]), "a and b friend");
        xassert_eqq($ms->_("{0[foo]:html} friend", ["foo" => "&"]), "&amp; friend");
        xassert_eqq($ms->_("{0[foo]:url} friend", ["foo" => "&"]), "%26 friend");
        xassert_eqq($ms->_("{0[foo]:list} friend", ["foo" => ["a", "b"]]), "a and b friend");
        xassert_eqq($ms->_("{0[foo]", ["foo" => "a"]), "{0[foo]");
        xassert_eqq($ms->_("{ hello {{", ["foo" => "a"]), "{ hello {");
    }

    function test_2() {
        $ms = new Fmt;
        $ms->addj(["Hello", "Bonjour"]);
        $ms->addj(["{:d} friend", "{:d} amis", ["$1 ≠ 1"]]);
        $ms->addj(["{:d} friend", "{:d} ami"]);
        $ms->addj(["ax", "a"]);
        $ms->addj(["ax", "b"]);
        $ms->addj(["bx", "a", 2]);
        $ms->addj(["bx", "b"]);
        $ms->addj(["fart", "fart example A", ["{0}=bob", "{0}=bob"]]);
        $ms->addj(["fart", "fart example B", ["{0}^=bob"]]);
        $ms->addj(["fart", "fart example C"]);
        $ms->addj(["in" => "fox-saying", "out" => "What the fox said"]);
        $ms->addj(["in" => "fox-saying", "out" => "What the {fox} said", "require" => ["{fox}"]]);
        $ms->addj(["in" => "butt", "out" => "{x}", "template" => true]);
        $ms->define_override("test103", "{butt} %% {} {BU}{MAN}{butt}");
        xassert_eqq($ms->_("Hello"), "Bonjour");
        xassert_eqq($ms->_("{:d} friend", 1), "1 ami");
        xassert_eqq($ms->_("{:d} friend", 0), "0 amis");
        xassert_eqq($ms->_("{:d} friend", 2), "2 amis");
        xassert_eqq($ms->_("{0[foo]} friend", ["foo" => 3]), "3 friend");
        xassert_eqq($ms->_("ax"), "b");
        xassert_eqq($ms->_("bx"), "a");
        xassert_eqq($ms->_("{:x}OOB{:x} friend", 10, 11), "aOOBb friend");
        xassert_eqq($ms->_("{:x}OOB{:x}% friend", 10, 11), "aOOBb% friend");
        xassert_eqq($ms->_("fart"), "fart example C");
        xassert_eqq($ms->_("fart", "bobby"), "fart example B");
        xassert_eqq($ms->_("fart", "bob"), "fart example A");
        xassert_eqq($ms->_i("fox-saying"), "What the fox said");
        xassert_eqq($ms->_i("fox-saying", new FmtArg("fox", "Animal")), "What the Animal said");
        xassert_eqq($ms->_i("test103", new FmtArg("x", "Ass")), "Ass %% {} {BU}{MAN}Ass");

        $ms->addj(["in" => "butt", "out" => "normal butt"]);
        $ms->addj(["in" => "butt", "out" => "fat butt", "require" => ["{0[fat]}"]]);
        $ms->addj(["in" => "butt", "out" => "two butts", "require" => ["{0[count]}>1"], "priority" => 1]);
        $ms->addj(["in" => "butt", "out" => "three butts", "require" => ["{0[count]}>2"], "priority" => 2]);
        xassert_eqq($ms->_("butt"), "normal butt");
        xassert_eqq($ms->_("butt", []), "normal butt");
        xassert_eqq($ms->_("butt", ["thin" => true]), "normal butt");
        xassert_eqq($ms->_("butt", ["fat" => true]), "fat butt");
        xassert_eqq($ms->_("butt", ["fat" => false]), "normal butt");
        xassert_eqq($ms->_("butt", ["fat" => true, "count" => 2]), "two butts");
        xassert_eqq($ms->_("butt", ["fat" => false, "count" => 2]), "two butts");
        xassert_eqq($ms->_("butt", ["fat" => true, "count" => 3]), "three butts");
        xassert_eqq($ms->_("butt", ["fat" => false, "count" => 2.1]), "three butts");
    }

    function test_ftext() {
        $ms = new Fmt;
        xassert_eqq($ms->_("{:ftext}", "Ftext"), "<0>Ftext");
        xassert_eqq($ms->_("{:ftext}", "<0>Ftext"), "<0>Ftext");
        xassert_eqq($ms->_("{:ftext}", "<5>Ftext"), "<5>Ftext");
        xassert_eqq($ms->_("<{:ftext}", "Ftext"), "<Ftext");
        xassert_eqq($ms->_("<{:ftext}", "<0>Ftext"), "<Ftext");
        xassert_eqq($ms->_("<{:ftext}", "<5>Ftext"), "<Ftext");
        xassert_eqq($ms->_("<0>{:ftext}", "Ftext&amp;"), "<0>Ftext&amp;");
        xassert_eqq($ms->_("<0>{:ftext}", "<0>Ftext&amp;"), "<0>Ftext&amp;");
        xassert_eqq($ms->_("<0>{:ftext}", "<5>Ftext&amp;"), "<0>Ftext&");
        xassert_eqq($ms->_("<5>{:ftext}", "Ftext&amp;"), "<5>Ftext&amp;amp;");
        xassert_eqq($ms->_("<5>{:ftext}", "<0>Ftext&amp;"), "<5>Ftext&amp;amp;");
        xassert_eqq($ms->_("<5>{:ftext}", "<5>Ftext&amp;"), "<5>Ftext&amp;");

        xassert_eqq($ms->_("<5>{a}", new FmtArg("a", "&")), "<5>&");
        xassert_eqq($ms->_("<5>{a}", new FmtArg("a", "&", 0)), "<5>&amp;");

        xassert_eqq($ms->_("{a}", new FmtArg("a", "&", 0)), "&");
        xassert_eqq($ms->_("{a:html}", new FmtArg("a", "&", 0)), "&amp;");
        xassert_eqq($ms->_("<5>{a}", new FmtArg("a", "&", 0)), "<5>&amp;");
        xassert_eqq($ms->_("<5>{a:html}", new FmtArg("a", "&", 0)), "<5>&amp;");

        $ms->define_template("company1", "<0>Fortnum & Mason");
        $ms->define_template("company2", "<5>Sanford &amp; Sons");
        xassert_eqq($ms->_("<0>{company1} and {company2}"), "<0>Fortnum & Mason and Sanford & Sons");
        xassert_eqq($ms->_("<5>{company1} and {company2}"), "<5>Fortnum &amp; Mason and Sanford &amp; Sons");

        // templates expand values in their own format
        $ms->define("plain", FmtItem::make_template("<0>{a} rocks", FmtItem::EXPAND_ALL));
        $ms->define("html", FmtItem::make_template("<5>{a} <b>rocks</b>", FmtItem::EXPAND_ALL));
        $a = new FmtArg("a", "R&B", 0);
        xassert_eqq($ms->_("<5>{plain}", $a), "<5>R&amp;B rocks");
        xassert_eqq($ms->_("<0>{html}", $a), "<0>R&B **rocks**");
        xassert_eqq($ms->_("<5>%plain%", $a), "<5>R&amp;B rocks");
    }

    function test_humanize_url() {
        $ms = new Fmt;
        xassert_eqq($ms->_("{}", "http://www.hello.com/"), "http://www.hello.com/");
        xassert_eqq($ms->_("{:humanize_url}", "http://www.hello.com/"), "www.hello.com");
        xassert_eqq($ms->_("{:humanize_url}", "https://www.hello.com/"), "www.hello.com");
        xassert_eqq($ms->_("<5><a href=\"{0}\">{0:humanize_url}</a>", new FmtArg(0, "http://www.hello.com/", 0)), "<5><a href=\"http://www.hello.com/\">www.hello.com</a>");
        xassert_eqq($ms->_("<5><a href=\"{0}\">{0:humanize_url}</a>", new FmtArg(0, "https://www.hello.com/\"", 0)), "<5><a href=\"https://www.hello.com/&quot;\">www.hello.com/&quot;</a>");
    }

    function test_nblist() {
        $ms = new Fmt;
        xassert_eqq($ms->_("<5>{:nblist}", ["a"]), "<5><span class=\"nb\">a</span>");
        xassert_eqq($ms->_("<5>{:nblist}", ["a", "b c", "d"]), "<5><span class=\"nb\">a,</span> <span class=\"nb\">b c,</span> and <span class=\"nb\">d</span>");
        xassert_eqq($ms->_("<0>{:nblist}", ["a", "b c", "d"]), "<0>a, b c, and d");
        xassert_eqq($ms->_("<0>{:nblist}", ["a", "b c"]), "<0>a and b c");
    }

    function test_template_expand() {
        $ms = new Fmt;
        $ms->define("x", FmtItem::make_template("Xexp"));
        $ms->define("a", FmtItem::make_template("<0>{{}} {0} {x}", FmtItem::EXPAND_ALL));
        $ms->define("b", FmtItem::make_template("<0>{{}} {0} {x}", FmtItem::EXPAND_NONE));
        $ms->define("c", FmtItem::make_template("<0>{{}} {0} {x}", FmtItem::EXPAND_TEMPLATE));
        xassert_eqq($ms->_("{a}", "Arg"), "{} Arg Xexp");
        xassert_eqq($ms->_("{b}", "Arg"), "{{}} {0} {x}");
        xassert_eqq($ms->_("{c}", "Arg"), "{{}} {0} Xexp");
    }

    function test_members() {
        $ms = new Fmt;
        $jl = json_decode('[
    {"in": "Hello", "m": ["Hello", ["Bonjour", ["{lang}=fr"]], ["Hola", ["{lang}=es"]]]},
    {"in": "Hello!", "expand": "none", "m": ["Hello!{x}", ["Bonjour", ["{lang}=fr"]], ["Hola", ["{lang}=es"]]]},
    {"in": "Hello!!", "expand": "template", "m": ["Hello!{x}", ["Bonjour", ["{lang}=fr"]], ["Hola", ["{lang}=es"]]]},
    {"in": "x", "out": "HI", "template": true}
]');
        foreach ($jl as $j) {
            $ms->addj($j);
        }
        xassert_eqq($ms->_("Hello", new FmtArg("lang", "en")), "Hello");
        xassert_eqq($ms->_("Hello!", new FmtArg("lang", "en")), "Hello!{x}");
        xassert_eqq($ms->_("Hello!!", new FmtArg("lang", "en")), "Hello!HI");
        xassert_eqq($ms->_("Hello", new FmtArg("lang", "fr")), "Bonjour");
        xassert_eqq($ms->_("Hello!", new FmtArg("lang", "fr")), "Bonjour");
        xassert_eqq($ms->_("Hello!!", new FmtArg("lang", "fr")), "Bonjour");
    }

    function test_example() {
        $ms = new Fmt;
        $jl = json_decode('[{"in": "Hello", "out": "Hello, {name:list}", "require": ["{name}"]},
    {"in": "Hello", "out": "Hello, all", "require": ["#{name}>2"]}]');
        foreach ($jl as $j) {
            $ms->addj($j);
        }
        xassert_eqq($ms->_("Hello"), "Hello");
        xassert_eqq($ms->_("Hello", new FmtArg("name", ["Bob"])), "Hello, Bob");
        xassert_eqq($ms->_("Hello", new FmtArg("name", ["Bob", "Jane"])), "Hello, Bob and Jane");
        xassert_eqq($ms->_("Hello", new FmtArg("name", ["Bob", "Jane", "Fred"])), "Hello, all");
    }

    function test_context_starts_with() {
        xassert(FmtItem::context_starts_with(null, null));
        xassert(FmtItem::context_starts_with("", null));
        xassert(FmtItem::context_starts_with(null, ""));
        xassert(!FmtItem::context_starts_with(null, "a"));
        xassert(FmtItem::context_starts_with("a", null));
        xassert(FmtItem::context_starts_with("a", "a"));
        xassert(!FmtItem::context_starts_with("a", "ab"));
        xassert(FmtItem::context_starts_with("a/b", "a"));
        xassert(!FmtItem::context_starts_with("a/b", "ab"));
        xassert(!FmtItem::context_starts_with("a", "a/b"));
    }

    function test_plural() {
        $ms = new Fmt;
        xassert_eqq($ms->_("{:plural Hello}", 0), "Hellos");
        xassert_eqq($ms->_("{:plural Hello}", 1), "Hello");
        xassert_eqq($ms->_("{:plural can't}", 2), "can'ts");
        // the plural word has the message's format
        $ms->define_template("company", "<0>Fortnum & Mason");
        xassert_eqq($ms->_("<5>{0:plural {company}}", new FmtArg(0, 2, 0)), "<5>Fortnum &amp; Masons");
        xassert_eqq($ms->_("<0>{0:plural {company}}", new FmtArg(0, [1, 2], 5)), "<0>Fortnum & Masons");
        // plural words are text
        xassert_eqq($ms->_("{:plural <b>dog</b>}", 2), "ERROR");
        xassert_eqq($ms->_("{:plural say \"hi\"}", 2), "ERROR");
        xassert_eqq($ms->_("{:plural a&amp;b}", [1, 2]), "ERROR");
    }

    function test_error_handler() {
        $ms1 = new Fmt;
        $ms2 = new Fmt;
        $errors = [];
        $h = function ($ftext) use (&$errors) {
            $errors[] = $ftext;
        };
        xassert_eqq($ms1->swap_error_handler($h), null);
        xassert_eqq($ms1->_("{:plural dog}", 2), "dogs");
        xassert_eqq($errors, []);
        xassert_eqq($ms1->_("{:bogus}", 2), "ERROR");
        xassert_eqq($ms1->_("{:plural <b>dog</b>}", 2), "ERROR");
        xassert_eqq($errors, ["<0>unknown format specification :bogus", "<0>:plural <b>dog</b> expected text"]);
        xassert_eqq($ms2->_("{:bogus}", 2), "ERROR");
        xassert_eqq(count($errors), 2);
        xassert_eqq($ms1->swap_error_handler(null), $h);
        xassert_eqq($ms1->_("{:bogus}", 2), "ERROR");
        xassert_eqq(count($errors), 2);
    }

    function test_plural_template() {
        $ms = new Fmt;
        $ms->define_template("submission", "paper");
        xassert_eqq($ms->_("{:plural {submission}}", 0), "papers");
        xassert_eqq($ms->_("{:plural {submission}}", 1), "paper");
        xassert_eqq($ms->_("{pids:plural {submission}}", new FmtArg("pids", 1)), "paper");
        xassert_eqq($ms->_("{pids:plural {submission}}", new FmtArg("pids", [1])), "paper");
    }

    function test_j() {
        $ms = new Fmt;
        xassert_eqq($ms->_("{:j}", null), "null");
        xassert_eqq($ms->_("<5>{:j}", "&"), "<5>&quot;&amp;&quot;");
        xassert_eqq($ms->_("<5>{:jx}", 1), "<5>0x1");
    }

    function test_format6_overrides() {
        $ms = new Fmt;
        $ms->define("site", FmtItem::make_template("<0>https://x.org/?a=1&b=2", FmtItem::EXPAND_NONE));
        $ms->addj(["in" => "inner", "out" => "default", "template" => true]);
        // expansions stay format 6, with plain-text values escaped
        $ms->define_override("link", "<6><a href=\"{site}/p\">{x:j}</a>");
        xassert_eqq($ms->_i("link", new FmtArg("x", "x")), "<6><a href=\"https://x.org/?a=1&amp;b=2/p\">&quot;x&quot;</a>");
        // they become HTML only when cleaned as a whole
        $ms->define_override("inner", "<6>onerror=alert(1)");
        $ms->define_override("outer", "<6><img src=\"x\" {inner}>");
        xassert_eqq($ms->_i("outer"), "<6><img src=\"x\" onerror=alert(1)>");
        xassert_eqq(Ftext::as(5, $ms->_i("outer")), "&lt;img src=&quot;x&quot; onerror=alert(1)&gt;");
        $ms->define_override("outer", "<6><img src=\"x\" %inner%>");
        xassert_eqq(Ftext::as(5, $ms->_i("outer")), "&lt;img src=&quot;x&quot; onerror=alert(1)&gt;");
        $ms->define_override("inner", "<6><i>in</i>");
        $ms->define_override("outer", "<6>{inner} %inner%");
        xassert_eqq(Ftext::as(5, $ms->_i("outer")), "<i>in</i> <i>in</i>");
        // format-6 values in other formats are cleaned on insertion
        xassert_eqq($ms->_("<5>[{inner}]"), "<5>[<i>in</i>]");
        xassert_eqq($ms->_("<0>[{inner}]"), "<0>[*in*]");
        // overrides without a format expand as before
        $ms->define_override("plain", "{site}");
        xassert_eqq($ms->_i("plain"), "https://x.org/?a=1&b=2");
    }

    function test_format6_conversions() {
        xassert_eqq(Ftext::convert_to(5, 6, "<i>x</i>"), "<i>x</i>");
        xassert_eqq(Ftext::convert_to(5, 6, "<b onclick=\"x\">y</b>"), "&lt;b onclick=&quot;x&quot;&gt;y&lt;/b&gt;");
        xassert_eqq(Ftext::convert_to(null, 6, "<b onclick=\"x\">y</b>"), "&lt;b onclick=&quot;x&quot;&gt;y&lt;/b&gt;");
        xassert_eqq(Ftext::convert_to(0, 6, "<i>x</i>"), "*x*");
        xassert_eqq(Ftext::convert_to(6, 0, "<x>"), "&lt;x&gt;");
        xassert_eqq(Ftext::convert_to(6, 5, "<i>x</i>"), "<i>x</i>");
        xassert_eqq(Ftext::as(5, "<6><script>x</script>"), "&lt;script&gt;x&lt;/script&gt;");
        xassert_eqq(Ftext::concat("<5><b>a</b>", "<6><i onclick=\"x\">b</i>"),
            "<5><b>a</b>&lt;i onclick=&quot;x&quot;&gt;b&lt;/i&gt;");
        // without format-5 parts, the result stays format 6
        xassert_eqq(Ftext::concat("<6><b>a</b>", "<0>x < y", "z & w"),
            "<6><b>a</b>x &lt; yz &amp; w");
        xassert_eqq(Ftext::as(5, Ftext::concat("<6><b>a</b>", "<0>x < y")),
            "<b>a</b>x &lt; y");
        xassert_eqq(Ftext::concat("<0>x < y", "<6><b>a</b>"), "<6>x &lt; y<b>a</b>");
    }

    function test_components_require_arrays() {
        $ms = new Fmt;
        $ms->define_template("tpl", "<b>x</b>");
        xassert_eqq($ms->_("{tpl[0]}"), "{tpl[0]}");
        xassert_eqq($ms->_("{0[1]}", "abc"), "{0[1]}");
        xassert_eqq($ms->_("{0[1]}", ["a", "b"]), "b");
    }

    function test_home_review_summary() {
        $conf = Conf::$main;
        $url = "search?q=&t=r";
        $scores = ["average Merit &amp; <b>x</b> score 3.5"];
        $msg = "<5>You have submitted {n} of <a href=\"{url}\">{na} reviews</a> with {scores:list}.";
        xassert_eqq($conf->_5($msg, new FmtArg("n", 1), new FmtArg("na", 2),
                new FmtArg("url", $url, 0), new FmtArg("scores", $scores)),
            "You have submitted 1 of <a href=\"search?q=&amp;t=r\">2 reviews</a> with average Merit &amp; <b>x</b> score 3.5.");
        xassert_eqq($conf->_5($msg, new FmtArg("n", 1), new FmtArg("na", 2),
                new FmtArg("url", $url, 0), new FmtArg("scores", [])),
            "You have submitted 1 of <a href=\"search?q=&amp;t=r\">2 reviews</a>.");
        xassert_eqq($conf->_5($msg, new FmtArg("n", 1), new FmtArg("na", 1),
                new FmtArg("url", $url, 0), new FmtArg("scores", [])),
            "You have submitted <a href=\"search?q=&amp;t=r\">1 review</a>.");
        xassert_eqq($conf->_5($msg, new FmtArg("n", 3), new FmtArg("na", 3),
                new FmtArg("url", $url, 0), new FmtArg("scores", $scores)),
            "You have submitted <a href=\"search?q=&amp;t=r\">3 reviews</a> with average Merit &amp; <b>x</b> score 3.5.");

        $msg = "<5>The average PC member has submitted {n:.1f} reviews with {scores:list}.";
        xassert_eqq($conf->_5($msg, new FmtArg("n", 2.5), new FmtArg("scores", $scores)),
            "The average PC member has submitted 2.5 reviews with average Merit &amp; <b>x</b> score 3.5.");
        xassert_eqq($conf->_5($msg, new FmtArg("n", 2.5), new FmtArg("scores", [])),
            "The average PC member has submitted 2.5 reviews.");
    }
}
