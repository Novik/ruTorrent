<?php

require_once(dirname(__FILE__) . '/../../php/cache.php');
require_once(dirname(__FILE__) . '/../../php/utility/externalurl.php');
require_once(dirname(__FILE__) . '/../../php/Snoopy.class.inc');
require_once(dirname(__FILE__) . '/../../php/rtorrent.php');
require_once(dirname(__FILE__) . '/rss_reader.php');
eval(FileUtil::getPluginConf('rss'));

function rssFetchURL($url, $cookies = null, $headers = null)
{
    $client = new Snoopy();
    if (is_array($headers) && count($headers)) {
        $client->rawheaders = $headers;
    }
    if (is_array($cookies) && count($cookies)) {
        $client->cookies = $cookies;
    }
    @$client->fetchComplex($url);
    return $client;
}

class rRSS
{
    public $items = [];
    public $channel = [];
    public $isValid = false;
    public $url = null;
    public $srcURL = null;
    public $hash = null;
    public $modified = false;
    public $cookies = [];
    public $lastModified = null;
    public $etag = null;
    public $encoding = null;
    public $version = 0;
    public $lastErrorMsgs = [];
    private $fetchURL = 'rssFetchURL';

    public function __construct($url = null, $fetchURL = 'rssFetchURL')
    {
        $this->fetchURL = $fetchURL;
        $this->version = 1;
        if ($url) {
            $pos = strpos($url, ':COOKIE:');
            if ($pos !== false) {
                $this->url = substr($url, 0, $pos);
                $tmp = explode(";", substr($url, $pos + 8));
                foreach ($tmp as $item) {
                    list($name, $val) = explode("=", $item);
                    $this->cookies[$name] = $val;
                }
            } else {
                $this->url = $url;
            }
            $this->url = Snoopy::linkencode($this->url);
            $this->srcURL = $this->url;
            if (count($this->cookies)) {
                $this->srcURL = $this->srcURL . ':COOKIE:';
                foreach ($this->cookies as $name => $val) {
                    $this->srcURL = $this->srcURL . $name . '=' . $val . ';';
                }
                $this->srcURL = substr($this->srcURL, 0, strlen($this->srcURL) - 1);
            }
            $this->hash = md5($this->srcURL);
        }
    }

    // $fetchURL names the function that performs the HTTP request. A caller
    // that constructs an rRSS chooses it; a restored one does not, because the
    // bytes it was restored from are a file, and a file must not be able to
    // name the function this object then calls with a URL and its cookies.
    public function __wakeup()
    {
        $this->fetchURL = 'rssFetchURL';
    }

    public function getMaskedURL()
    {
        $ret = $this->srcURL;
        if (preg_match("`^(?P<sheme>[^:]*)://.*@(?P<url>.*)$`i", $ret, $matches)) {
            $ret = $matches["sheme"] . "://" . $matches["url"];
        }
        $pos = strpos($ret, ':COOKIE:');
        if ($pos !== false) {
            $ret = substr($ret, 0, $pos);
        }
        return($ret);
    }

    public function getTorrent($href)
    {
        if (strpos($href, "magnet:") === 0) {
            return("magnet");
        }
        global $profileMask;
        $cli = call_user_func($this->fetchURL, Snoopy::linkencode($href), $this->cookies);
        if ($cli && $cli->status >= 200 && $cli->status < 300) {
            $name = $cli->get_filename();
            if ($name === false) {
                $name = md5($href) . ".torrent";
            }
            $name = FileUtil::getUniqueUploadedFilename($name);
            $f = @fopen($name, "w");
            if ($f === false) {
                $name = FileUtil::getUniqueUploadedFilename(md5($href) . ".torrent");
                $f = @fopen($name, "w");
            }
            if ($f !== false) {
                @fwrite($f, $cli->results, strlen($cli->results));
                fclose($f);
                @chmod($name, $profileMask & 0666);
                return($name);
            }
        }
        return(false);
    }

    public function getItemTimestamp($href)
    {
        return(array_key_exists($href, $this->items) ? $this->items[$href]["timestamp"] : 0);
    }

    public function getContents($label, $auto, $enabled, $history)
    {
        $ret = [
            "label" => self::quoteInvalidURI($label),
            "auto" => intval($auto),
            "enabled" => intval($enabled),
            "hash" => $this->hash,
            "url" => self::quoteInvalidURI($this->srcURL),
            "items" => [] ];
        foreach ($this->items as $href => $item) {
            $ret["items"][] = [
                "time" => intval($item['timestamp']),
                "title" => empty($item['title']) ? '<No Title>' : $item['title'],
                "href" => self::quoteInvalidURI($href),
                "guid" => self::quoteInvalidURI($item['guid']),
                "errcount" => $history->getCounter($href),
                "hash" => $history->getHash($href),
            ];
        }
        return($ret);
    }

    public function fetch($history)
    {
        $headers = [];
        $this->lastErrorMsgs = [];
        if ($this->etag) {
            $headers['If-None-Match'] = $this->etag;
        }
        if ($this->lastModified) {
            $headers['If-Modified-Since'] = $this->lastModified;
        }
        $cli = call_user_func($this->fetchURL, $this->url, $this->cookies, $headers);
        if ($cli->status < 200 || $cli->status >= 300) {
            if ($cli->status != 304) {
                $msg = $cli->status == -100
                        ? '[RSS-Timeout]'
                        : ($cli->status < 100
                                ? '[RSS-Connection-Error] ' . $cli->error
                                : '[RSS-HTTP-Error] Status: ' . $cli->status);

                $this->lastErrorMsgs[] = $msg;
                return false;
            }
            // true if feed not modified
            return true;
        }

        // remember etag and lastModified
        $this->etag = null;
        $this->lastModified = null;
        foreach ($cli->headers as $header) {
            // Only the field name is folded. A validator cannot judge a
            // value whose case has already been destroyed, and an entity tag
            // is an opaque octet sequence: a folded one is a different tag
            // from the one the server issued, so the conditional request
            // built out of it could never match.
            $field = explode(': ', trim($header), 2);
            $value = count($field) > 1 ? $field[1] : '';
            switch (strtolower($field[0])) {
                case 'etag':
                    $this->etag = self::entityTag($value);
                    break;
                case 'last-modified':
                    $this->lastModified = self::httpDate($value);
            }
        }
        // map data from Atom or RSS feeds
        list($xText, $xIter, $errors) = rssXpath($cli->results);

        $xFirst = function ($path) use (&$xIter) {
            foreach ($xIter($path) as $i) {
                return $i;
            }
            return null;
        };

        // assign values to this
        $this->items = [];
        $this->channel = [];
        // An item's link and permalink are what plugins/rss/init.js hands to
        // openExternalURL(). This expression does not decide whether one may be
        // opened -- ExternalURL::isOpenable() does that -- it only picks which of
        // the two is the better permalink, and it describes no more than a bare
        // http(s) host with an optional port and path. It matches no magnet link,
        // no ftp resource, no userinfo, no ipv6 literal and no host holding an
        // underscore, so it must never be the only thing an item is judged by.
        $httpLinkExpr = '|^http(s)?://[a-z0-9-]+(\.[a-z0-9-]+)*(:[0-9]+)?(/.*)?$|i';
        if (($rss = $xFirst('/rss/channel|/channel')) !== null) {
            $this->channel = [
                'title' => $xText('title', $rss),
                'link' => $xText('link', $rss),
                'timestamp' => strtotime($xText('lastBuildDate', $rss)),
            ];
            if ($this->channel['timestamp'] === false) {
                $this->channel['timestamp'] = 0;
            }

            foreach ($xIter('item', $rss) as $i) {
                $item = [
                    'title' => $xText('title', $i),
                    'timestamp' => strtotime($xText(['pubDate', 'dc:date'], $i)),
                    'link' => $xText(['enclosure/@url', 'link', 'guid', 'source/@url'], $i),
                    'guid' => $xText('guid', $i),
                    'description' => $xText('description', $i),
                ];
                if ($item['timestamp'] === false) {
                    // hack for iptorrents.com
                    // Category: Movies/Non-English  Size: 707.38 MB Uploaded: 2009-10-21 07:42:37
                    if ((strlen($item['description']) < 255)
                        && (($pos = strpos($item['description'], 'Uploaded: ')) !== false)
                        && (($timestamp = strtotime(substr($item['description'], $pos + 10))) !== -1)) {
                        $item['timestamp'] = $timestamp;
                    } else {
                        $item['timestamp'] = 0;
                    }
                }
                // expect permalink in guid and normal link in url.
                // $httpLinkExpr picks between two addresses that may be
                // opened, so it only gets to pick among those: it describes
                // the shape of a host and path and says nothing about a port
                // the parser refuses, and an address it liked used to be kept
                // without ExternalURL::isOpenable() ever being asked.
                $validPermalink = preg_match($httpLinkExpr, $item['guid'])
                    && ExternalURL::isOpenable($item['guid']);
                if (preg_match($httpLinkExpr, $item['link'])
                    && ExternalURL::isOpenable($item['link'])) {
                    if (!$validPermalink) {
                        $item['guid'] = $item['link'];
                    }
                } elseif ($validPermalink) {
                    $item['link'] = $item['guid'];
                } elseif (ExternalURL::isOpenable($item['link'])) {
                    // An address the browser may open, but not one the
                    // expression above describes: a magnet link, an ftp
                    // resource, or an http(s) url whose host or userinfo
                    // it does not cover. Do not leave behind a permalink
                    // that could not be opened.
                    if (!ExternalURL::isOpenable($item['guid'])) {
                        $item['guid'] = $item['link'];
                    }
                } else {
                    // Neither is an address that may be opened. Keeping the
                    // item would carry whatever the feed put there instead.
                    continue;
                }
                $link = $item['link'];
                if (!empty($link)) {
                    $this->items[$link] = $item;
                }
            }
        } elseif (($atom = $xFirst('/feed')) !== null) {
            $urlPrefix = $xText('@xml:base', $atom);
            $this->channel = [
                'title' => $xText('title', $atom),
                'link' => $urlPrefix . $xText('link/@href', $atom),
                'timestamp' => strtotime($xText('updated', $atom)),
            ];
            if ($this->channel['timestamp'] === false) {
                $this->channel['timestamp'] = 0;
            }
            foreach ($xIter('entry', $atom) as $i) {
                $description = [];
                if (($summary = $xText('summary', $i)) != '') {
                    $description[] = $summary;
                }
                if (($content = $xText('content', $i)) != '') {
                    $description[] = "[Content]\n" . $content;
                }
                $item = [
                    'title' => $xText('title', $i),
                    'timestamp' => strtotime($xText('updated', $i)) ?? false,
                    'link' => $urlPrefix . $xText('link/@href', $i),
                    'description' => join("\n\n", $description),
                ];
                $item['guid'] = $item['link'];
                // only add items with an url that may be opened
                $link = $item['link'];
                if (!empty($link) && ExternalURL::isOpenable($link)) {
                    $this->items[$link] = $item;
                }
            }
        } else {
            $this->lastErrorMsgs[] = '<feed> or <rss><channel> not found!';
            return(false);
        }

        $errs = $errors();
        foreach ($errs as $error) {
            $this->lastErrorMsgs[] = $error;
        }

        if (!empty($this->items)) {
            rTorrentSettings::get()->pushEvent("RSSFetched", [ "rss" => &$this ]);
            if (!$this->hasIncorrectTimes()) {
                foreach ($this->items as $url => $item) {
                    $history->correct($url, $item['timestamp'], $item['guid']);
                }
            }
        }
        return(true);
    }

    // The entity tag a response carries, or null for anything that is not
    // one. What is kept here goes back out as an If-None-Match request
    // header this plugin writes by hand, and the feed chooses the bytes, so
    // the bytes allowed are the ones an entity tag may hold: a quoted
    // string of visible characters other than the quote, optionally marked
    // weak (RFC 9110 8.8.3). A tag bounded at an offending byte rather than
    // declined would be a prefix, and a prefix names a different entity.
    protected static function entityTag($value)
    {
        return(preg_match('/^(?:W\/)?"[\x21\x23-\x7e\x80-\xff]*"$/D', $value) ? $value : null);
    }

    // The last-modified date a response carries, as the single format a
    // sender must generate, or null for anything that is not a date. What is
    // kept here goes back out as an If-Modified-Since request header, which
    // a recipient must ignore unless its value is an HTTP-date, so the three
    // formats a recipient must accept are the ones read and the first of
    // them is the one written (RFC 9110 5.6.7).
    //
    // Each is asked for by re-spelling the parse: a format the whole value
    // does not spell comes back as different bytes. That is also what
    // settles the day name, which PHP otherwise reads as "the next such
    // weekday" and so moves the date to one the feed never named.
    protected static function httpDate($value)
    {
        $utc = new DateTimeZone('UTC');
        foreach (['D, d M Y H:i:s \G\M\T','l, d-M-y H:i:s \G\M\T','asctime'] as $format) {
            $date = @DateTimeImmutable::createFromFormat('!'
                . ($format === 'asctime' ? 'D M j H:i:s Y' : $format), $value, $utc);
            if ($date === false) {
                continue;
            }
            $spelled = ($format === 'asctime')
                ? $date->format('D M ') . str_pad($date->format('j'), 2, ' ', STR_PAD_LEFT) . $date->format(' H:i:s Y')
                : $date->format($format);
            if ($spelled === $value) {
                return($date->format('D, d M Y H:i:s \G\M\T'));
            }
        }
        return(null);
    }

    protected function hasIncorrectTimes()
    {
        global $feedsWithIncorrectTimes;
        $ret = false;
        $uparts = @parse_url($this->url);
        $host = $uparts['host'];
        foreach ($feedsWithIncorrectTimes as $url) {
            if (stripos($host, $url) !== false) {
                $ret = true;
                break;
            }
        }
        return($ret);
    }

    protected static function quoteInvalidURI($str)
    {
        return(preg_replace("/\s/u", " ", $str));
    }
}

class rRSSHistory
{
    public $hash = "history";
    public $modified = false;
    public $lst = [];
    public $filtersTime = [];
    public $changed = false;
    public $version = 0;

    public function __construct()
    {
        $this->version = 2;
    }

    public function add($url, $hash, $timestamp, $guid)
    {
        $cnt = 0;
        if (array_key_exists($url, $this->lst)) {
            $cnt = ($this->lst[$url]["time"] == $timestamp) ? $this->lst[$url]["cnt"] : 0;
        }
        $this->lst[$url] = [ "hash" => $hash, "time" => $timestamp, "cnt" => $cnt,	"guid" => $guid ];
        if ($hash == 'Failed') {
            $this->lst[$url]["cnt"] = $cnt + 1;
        }
        $this->changed = true;
    }
    public function correct($url, $timestamp, $guid)
    {
        if (array_key_exists($url, $this->lst)
            && ($guid && !empty($this->lst[$url]["guid"]) && $this->lst[$url]["guid"] !== $guid)) {
            unset($this->lst[$url]);
            $this->changed = true;
        }
    }
    public function del($href)
    {
        if (array_key_exists($href, $this->lst)) {
            unset($this->lst[$href]);
            $this->changed = true;
        }
    }
    public function isChanged()
    {
        return($this->changed);
    }
    public function getCounter($url)
    {
        if (array_key_exists($url, $this->lst)) {
            return(intval($this->lst[$url]["cnt"]));
        }
        return(0);
    }
    public function wasLoaded($url, $guid)
    {
        $ret = false;
        if (array_key_exists($url, $this->lst)) {
            if ($guid && !empty($this->lst[$url]["guid"])) {
                $ret = ($this->lst[$url]["guid"] === $guid);
            }
            if (!$ret) {
                $ret = ($this->lst[$url]["hash"] !== 'Failed') || ($this->getCounter($url) > HISTORY_MAX_TRY);
            }
        }
        return($ret);
    }
    public function getHash($url)
    {
        if (array_key_exists($url, $this->lst)) {
            return($this->lst[$url]["hash"]);
        }
        return("");
    }
    public function clear()
    {
        $this->changed = (count($this->lst) > 0);
        $this->lst = [];
    }
    public function isOverflow()
    {
        return(count($this->lst) > HISTORY_MAX_COUNT);
    }
    public function applyFilter($filterNo)
    {
        $this->changed = true;
        $this->filtersTime[$filterNo] = time();
    }
    public function mayBeApplied($filterNo, $filterInterval)
    {
        return(($filterInterval < 0)
                    || !array_key_exists($filterNo, $this->filtersTime)
            || (($filterInterval > 0) && (time() > $this->filtersTime[$filterNo] + $filterInterval * 3600)));
    }
    public function clearFilterTime($filterNo)
    {
        if (array_key_exists($filterNo, $this->filtersTime)) {
            unset($this->filtersTime[$filterNo]);
            $this->changed = true;
        }
    }
    public function removeOldFilters($filters)
    {
        $newFiltesTime = [];
        foreach ($filters->lst as $filter) {
            if (array_key_exists($filter->no, $this->filtersTime)) {
                $newFiltesTime[$filter->no] = $this->filtersTime[$filter->no];
            }
        }
        if (count($newFiltesTime) != count($this->filtersTime)) {
            $this->changed = true;
            $this->filtersTime = $newFiltesTime;
        }
    }
}

class rRSSFilter
{
    public $name;
    public $pattern;
    public $exclude = '';
    public $enabled;
    public $rssHash;
    public $start;
    public $addPath;
    public $directory = null;
    public $label = null;
    public $throttle = null;
    public $ratio = null;
    public $titleCheck = 1;
    public $descCheck = 0;
    public $linkCheck = 0;
    public $no = -1;
    public $interval = -1;
    public $matches = [];
    private static $search
        = [
            null,
            '${1}', '${2}', '${3}', '${4}', '${5}', '${6}', '${7}', '${8}', '${9}', '${10}',
            '${11}', '${12}', '${13}', '${14}', '${15}', '${16}', '${17}', '${18}', '${19}', '${20}',
            '${21}', '${22}', '${23}', '${24}', '${25}', '${26}', '${27}', '${28}', '${29}', '${30}',
        ];

    public function __construct(
        $name,
        $pattern = '',
        $exclude = '',
        $enabled = 0,
        $rssHash = '',
        $start = 0,
        $addPath = 1,
        $directory = null,
        $label = null,
        $titleCheck = 1,
        $descCheck = 0,
        $linkCheck = 0,
        $throttle = null,
        $ratio = null,
        $no = -1,
        $interval = -1
    ) {
        $this->name = $name;
        $this->pattern = $pattern;
        $this->exclude = $exclude;
        $this->enabled = $enabled;
        $this->rssHash = $rssHash;
        $this->start = $start;
        $this->addPath = $addPath;
        $this->directory = $directory;
        $this->label = $label;
        $this->titleCheck = $titleCheck;
        $this->descCheck = $descCheck;
        $this->linkCheck = $linkCheck;
        $this->throttle = $throttle;
        $this->ratio = $ratio;
        $this->no = $no;
        $this->interval = $interval;
        $this->matches = [];
    }
    public function isApplicable($rss, $history, $groups)
    {
        return(($this->enabled == 1)
                    && (($this->titleCheck == 1) || ($this->descCheck == 1) || ($this->linkCheck == 1))
            && (!$this->rssHash || (strlen($this->rssHash) == 0) || ($this->rssHash == $rss->hash) || $groups->hashPresent($this->rssHash, $rss->hash))
            && $history->mayBeApplied($this->no, $this->interval)
        );
    }
    public function getDirectory()
    {
        return(str_replace(self::$search, $this->matches, $this->directory));
    }
    public function getLabel()
    {
        return(str_replace(self::$search, $this->matches, $this->label));
    }
    public function checkItem($href, $rssItem)
    {
        $content = '';
        if (($this->titleCheck == 1)
            && array_key_exists('title', $rssItem)) {
            $content = $rssItem['title'];
        }
        if (($this->descCheck == 1)
            && array_key_exists('description', $rssItem)) {
            $temp = preg_replace("/\s+/u", " ", $rssItem['description']);
            if (!empty($content)) {
                $content .= ' ';
            }
            $content .= $temp;
        }
        if ($this->linkCheck == 1) {
            if (!empty($content)) {
                $content .= ' ';
            }
            $content .= $href;
        }
        return($this->isOK($content));
    }
    public function isCorrect()
    {
        return(($this->pattern == '') || @preg_match($this->pattern . 'u', '') !== false);
    }
    public function isCorrectExclude()
    {
        return(($this->exclude == '') || @preg_match($this->exclude . 'u', '') !== false);
    }
    public function getContents()
    {
        return([
            "name" => $this->name,
            "enabled" => intval($this->enabled),
            "pattern" => $this->pattern,
            "label" => $this->label,
            "exclude" => $this->exclude,
            "throttle" => $this->throttle,
            "ratio" => $this->ratio,
            "hash" => $this->rssHash,
            "start" => intval($this->start),
            "add_path" => intval($this->addPath),
            "chktitle" => intval($this->titleCheck),
            "chkdesc" => intval($this->descCheck),
            "chklink" => intval($this->linkCheck),
            "no" => intval($this->no),
            "interval" => intval($this->interval),
            "dir" => $this->directory,
        ]);
    }
    protected function isOK($string)
    {
        $this->matches = [];
        return((($this->pattern != '') || ($this->exclude != ''))
            && (($this->pattern == '') || (@preg_match($this->pattern . 'u', $string, $this->matches) == 1))
            && (($this->exclude == '') || (@preg_match($this->exclude . 'u', $string) != 1)));
    }
}

class rRSSFilterList
{
    public $hash = "filters";
    public $modified = false;
    public $lst = [];

    public static function cacheClasses()
    {
        return(['rRSSFilter']);
    }

    public function add($filter)
    {
        $this->lst[] = $filter;
    }
    public function sort()
    {
        usort($this->lst, [__CLASS__,"sortByName"]);
    }
    public function getContents()
    {
        $ret = [];
        foreach ($this->lst as $item) {
            $ret[] = $item->getContents();
        }
        return($ret);
    }
    protected static function sortByName($a, $b)
    {
        return(strcmp($a->name, $b->name));
    }
}

class rRSSGroup
{
    public $name;
    public $hash;
    public $modified = false;
    public $lst = [];

    public function __construct($name, $hash = null)
    {
        $this->name = $name;
        if (is_null($hash)) {
            $this->hash = 'grp_' . uniqid(time());
        } else {
            $this->hash = $hash;
        }
    }
    public function check($rssList)
    {
        $changed = false;
        foreach ($this->lst as $ndx => $item) {
            if (!array_key_exists($item, $rssList->lst)) {
                unset($this->lst[$ndx]);
                $changed = true;
            }
        }
        if ($changed) {
            $this->lst = array_merge($this->lst);
        }
        return($changed);
    }
    public function hashPresent($rssHash)
    {
        return(in_array($rssHash, $this->lst));
    }
}

class rRSSGroupList
{
    public $hash = "groups";
    public $modified = false;
    public $lst = [];

    public static function cacheClasses()
    {
        return(['rRSSGroup']);
    }

    public function add($grp)
    {
        $this->lst[$grp->hash] = $grp;
    }
    public function sort()
    {
        uasort($this->lst, [__CLASS__,"sortByName"]);
    }
    public function getContents()
    {
        $ret = [];
        foreach ($this->lst as $item) {
            $ret[$item->hash] = [ "name" => $item->name, "lst" => $item->lst ];
        }
        return($ret);
    }
    public function check($rssList)
    {
        $changed = false;
        foreach ($this->lst as $item) {
            if ($item->check($rssList)) {
                $changed = true;
            }
        }
        return($changed);
    }
    public function get($hash)
    {
        return(array_key_exists($hash, $this->lst) ? $this->lst[$hash] : null);
    }
    public function remove($hash)
    {
        if (array_key_exists($hash, $this->lst)) {
            unset($this->lst[$hash]);
        }
    }
    public function hashPresent($grpHash, $rssHash)
    {
        $grp = $this->get($grpHash);
        if ($grp) {
            return($grp->hashPresent($rssHash));
        }
        return(false);
    }
    protected static function sortByName($a, $b)
    {
        return(strcmp($a->name, $b->name));
    }
}

class rRSSMetaList
{
    public $hash = "info";
    public $modified = false;
    public $lst = [];
    public $updatedAt = 0;
    public $err = [];
    public $loadedErrors = 0;

    public function merge($instance, $mergeErrorsOnly)
    {
        if ($this->isErrorsOccured()) {
            $mergedErrors = $instance->err;
            for ($i = $this->loadedErrors; $i < count($this->err); $i++) {
                $mergedErrors[] = $this->err[$i];
            }
            $this->err = $mergedErrors;
        } else {
            $this->err = $instance->err;
        }
        if ($mergeErrorsOnly) {
            $this->lst = $instance->lst;
        }
        return(true);
    }
    public function resetErrors()
    {
        $this->loadedErrors = count($this->err);
    }
    public function isErrorsOccured()
    {
        return($this->loadedErrors < count($this->err));
    }
    public function isExist($rss)
    {
        return(is_object($rss) ? array_key_exists($rss->hash, $this->lst) : array_key_exists($rss, $this->lst));
    }
    public function touch()
    {
        $this->updatedAt = time();
    }
    public function add($rss, $label, $auto, $enabled)
    {
        $this->lst[$rss->hash] = [ 'label' => $label, 'auto' => $auto, 'enabled' => $enabled, 'url' => $rss->srcURL ];
    }
    public function change($rss, $label, $auto)
    {
        $this->lst[$rss->hash]['label'] = $label;
        $this->lst[$rss->hash]['auto'] = $auto;
        $this->lst[$rss->hash]['url'] = $rss->srcURL;
    }
    public function toggleStatus($hash)
    {
        if (array_key_exists($hash, $this->lst)) {
            if ($this->lst[$hash]['enabled'] == 1) {
                $this->lst[$hash]['enabled'] = 0;
            } else {
                $this->lst[$hash]['enabled'] = 1;
            }
        }
    }
    public function getEnabled($rss)
    {
        if ($this->isExist($rss)) {
            return($this->lst[$rss->hash]['enabled']);
        }
        return(0);
    }
    public function remove($rss)
    {
        unset($this->lst[$rss->hash]);
    }
    public function formatErrors()
    {
        return($this->err);
    }
    // $key names an entry in theUILang; the browser looks the text up. $detail
    // is free text appended after it, and is the only part that may carry
    // anything a remote server said. Neither is ever code.
    public function addError($key, $prm = null, $detail = null)
    {
        $e = [ 'time' => time(), 'key' => $key, 'prm' => '' ];
        if ($prm) {
            $e['prm'] = $prm;
        }
        if (!is_null($detail) && ($detail !== '')) {
            $e['detail'] = $detail;
        }
        $this->err[] = $e;
    }
    public function clearErrors()
    {
        $this->err = [];
    }
}

class rRSSData
{
    public $hash = "data";
    public $modified = false;
    public $interval = 30;
    public $delayErrorsUI = true;
}

class rRSSManager
{
    public $cache = null;
    public $history = null;
    public $rssList = null;
    public $groups = null;
    public $data = null;

    public function __construct()
    {
        $this->cache = new rCache('/rss/cache');
        $this->rssList = new rRSSMetaList();
        $this->cache->get($this->rssList);
        $this->rssList->resetErrors();
        $this->history = new rRSSHistory();
        $this->cache->get($this->history);
        $this->groups = new rRSSGroupList();
        $this->cache->get($this->groups);
        $this->data = new rRSSData();
        $this->cache->get($this->data);
    }
    public function setSettings($interval, $delay_err_ui)
    {
        // setInterval
        global $minInterval;
        if (!isset($minInterval)) {
            $minInterval = 2;
        }
        if ($interval < $minInterval) {
            $interval = $minInterval;
        }
        $this->data->interval = $interval;
        // set delay ui errors
        $this->data->delayErrorsUI = (bool) $delay_err_ui;
        $this->cache->set($this->data);
        $this->setHandlers();
    }
    public function setHandlers()
    {
        $startAt = 0;
        $req = new rXMLRPCRequest(rTorrentSettings::get()->getScheduleCommand(
            "rss",
            $this->data->interval,
            getCmd('execute') . '={sh,-c,' . escapeshellarg(Utility::getPHP()) . ' ' . escapeshellarg(dirname(__FILE__) . '/update.php') . ' ' . escapeshellarg(User::getUser()) . ' & exit 0}',
            $startAt,
        ));
        if ($req->success()) {
            $this->setStartTime($startAt);
            return(true);
        }
        return(false);
    }
    public function getModified($obj = null)
    {
        return($this->cache->getModified($obj));
    }
    public function loadFilters()
    {
        $flts = new rRSSFilterList();
        $this->cache->get($flts);
        $changed = false;
        foreach ($flts->lst as $filter) {
            if (!empty($filter->rssHash)
                && !$this->rssList->isExist($filter->rssHash)
                && !$this->groups->get($filter->rssHash)) {
                $filter->rssHash = '';
                $changed = true;
            }
        }
        if ($changed) {
            $this->cache->set($flts);
        }
        return($flts);
    }
    public function getFilters()
    {
        return($this->loadFilters()->getContents());
    }
    public function setFilters($flts)
    {
        $flts->sort();
        $this->cache->set($flts);
        foreach ($this->rssList->lst as $hash => $info) {
            $rss = new rRSS();
            $rss->hash = $hash;
            if ($this->cache->get($rss) && $info['enabled']) {
                $this->checkFilters($rss, $flts);
            }
        }
        $this->history->removeOldFilters($flts);
        $this->saveHistory();
    }
    public function clearHistory()
    {
        $this->history->clear();
        $this->saveHistory();
    }
    public function setHistoryState($urls, $times, $state)
    {
        foreach ($urls as $ndx => $url) {
            if ($state) {
                $this->history->add($url, 'Loaded', $times[$ndx], '');
            } else {
                $this->history->del($url);
            }
        }
        $this->saveHistory();
    }
    public function checkFilters($rss, $filters = null)
    {
        if ($filters === null) {
            $filters = $this->loadFilters();
        }
        foreach ($filters->lst as $filter) {
            foreach ($rss->items as $href => $item) {
                if (!$filter->isApplicable($rss, $this->history, $this->groups)) {
                    break;
                }
                if (!$this->history->wasLoaded($href, $item['guid']) && $filter->checkItem($href, $item)) {
                    self::log("Filter [" . $filter->name . "] of channel [" . $rss->url . "] was applied for [$href]");
                    $this->history->applyFilter($filter->no);
                    rTorrentSettings::get()->pushEvent("RSSAutoLoad", [ "rss" => &$rss, "href" => &$href, "item" => &$item, "filter" => &$filter ]);
                    $this->getTorrents(
                        $rss,
                        $href,
                        $filter->start,
                        $filter->addPath,
                        $filter->getDirectory(),
                        $filter->getLabel(),
                        $filter->throttle,
                        $filter->ratio,
                        false,
                    );
                    if (WAIT_AFTER_LOADING) {
                        sleep(WAIT_AFTER_LOADING);
                    }
                }
            }
        }
    }
    public function testOneFilter($filter, $hash)
    {
        $rss = new rRSS();
        $rss->hash = $hash;
        $hrefs = [];
        if ($this->rssList->isExist($rss) && $this->cache->get($rss)) {
            foreach ($rss->items as $href => $item) {
                if ($filter->checkItem($href, $item)) {
                    $hrefs[$href] = [ 'label' => $filter->getLabel(), 'dir' => $filter->getDirectory() ];
                }
            }
        } else {
            $this->rssList->addError("rssDontExist");
        }
        return($hrefs);
    }
    public function testFilter($filter, $hash = null)
    {
        $hrefs = [];
        if (!$filter->isCorrect()) {
            $this->rssList->addError("rssIncorrectFilter", $filter->pattern);
        } elseif (!$filter->isCorrectExclude()) {
            $this->rssList->addError("rssIncorrectFilter", $filter->exclude);
        } else {
            if ($hash) {
                $grp = $this->groups->get($hash);
                if ($grp) {
                    foreach ($grp->lst as $hsh) {
                        $hrefs = array_merge($hrefs, $this->testOneFilter($filter, $hsh));
                    }
                } else {
                    $hrefs = $this->testOneFilter($filter, $hash);
                }
            } else {
                foreach ($this->rssList->lst as $hsh => $info) {
                    $hrefs = array_merge($hrefs, $this->testOneFilter($filter, $hsh));
                }
                $hash = '';
            }
        }
        return(
            [
                "errors" => $this->rssList->formatErrors(),
                "rss" => $hash,
                "count" => count($hrefs),
                "list" => $hrefs,
            ]);
    }
    public function updateRSSGroup($hash)
    {
        $grp = $this->groups->get($hash);
        if ($grp) {
            $this->updateRSS($grp->lst);
        }
    }

    public function updateRSS($hash)
    {
        $filters = $this->loadFilters();
        if (!is_array($hash)) {
            $hash = [ $hash ];
        }
        foreach ($hash as $item) {
            if ($this->rssList->isExist($item)) {
                $info = $this->rssList->lst[$item];
                $rss = $this->stored($item, $info);
                if ($rss && $info['enabled']) {
                    if ($this->tryFetch($rss)) {
                        $this->checkFilters($rss, $filters);
                        $this->saveHistory();
                    }
                }
            } else {
                $this->rssList->addError("rssDontExist");
            }
        }
    }
    public function setStartTime($startAt)
    {
        $this->rssList->updatedAt = time() + ($startAt - $this->data->interval * 60);
        $this->saveState(false);
    }
    public function update($manual = false)
    {
        $filters = $this->loadFilters();
        foreach ($this->rssList->lst as $hash => $info) {
            $rss = $this->stored($hash, $info);
            if ($rss && $info['enabled']) {
                if ($this->tryFetch($rss)) {
                    $this->checkFilters($rss, $filters);
                }
            }
        }
        if (!$manual) {
            $this->rssList->touch();
            $this->saveState(true);
        }
        $this->saveHistory();
    }
    public function getSettings()
    {
        return([
            "updatedAt" => $this->rssList->updatedAt,
            "interval" => $this->data->interval,
            "delayerrui" => $this->data->delayErrorsUI,
        ]);
    }
    public function get()
    {
        $corrected = false;
        $ret = [ "errors" => $this->rssList->formatErrors(), "list" => [], "groups" => [] ];
        foreach ($this->rssList->lst as $hash => $info) {
            // Only what is stored is listed: the scheduled update, Refresh, add
            // and edit fetch. A feed with nothing stored yet has no items.
            $rss = new rRSS(array_key_exists('url', $info) ? $info['url'] : null);
            $rss->hash = $hash;
            $this->cache->get($rss);
            if (!empty($rss->srcURL)) {
                $ret["list"][] = $rss->getContents($info['label'], $info['auto'], $info['enabled'], $this->history);
                if (!array_key_exists('url', $info)) {
                    $this->rssList->lst[$hash]['url'] = $rss->srcURL;
                    $corrected = true;
                }
            } else {
                $corrected = true;
                $this->remove($hash, false);
            }
        }
        if ($corrected) {
            $this->cache->set($this->rssList);
        }
        if ($this->groups->check($this->rssList)) {
            $this->saveGroups();
        }
        $ret["groups"] = $this->groups->getContents();
        return($ret);
    }
    public function getDescription($hash, $href)
    {
        $rss = new rRSS();
        $rss->hash = $hash;
        if ($this->rssList->isExist($rss)
            && $this->cache->get($rss)
            && array_key_exists($href, $rss->items)) {
            return($rss->items[$href]['description']);
        }
        return('');
    }
    public function removeGroup($hash)
    {
        $this->groups->remove($hash);
        $this->saveGroups();
    }
    public function removeGroupContents($hash)
    {
        $grp = $this->groups->get($hash);
        if ($grp) {
            $this->remove($grp->lst);
        }
        $this->removeGroup($hash);
        if ($this->groups->check($this->rssList)) {
            $this->saveGroups();
        }
    }
    public function remove($hash, $needFlush = true)
    {
        if (is_array($hash)) {
            foreach ($hash as $item) {
                $this->remove($item, false);
            }
            $this->saveState(false);
        } else {
            $rss = new rRSS();
            $rss->hash = $hash;
            if ($this->rssList->isExist($rss)) {
                $this->rssList->remove($rss);
                if ($needFlush) {
                    $this->saveState(false);
                }
                $this->cache->remove($rss);
            }
        }
        return(true);
    }
    public function setStatusGroup($hash, $enable)
    {
        $grp = $this->groups->get($hash);
        if ($grp) {
            foreach ($grp->lst as $item) {
                $this->rssList->lst[$item]['enabled'] = $enable;
            }
            $this->saveState(false);
        }
    }
    public function toggleStatus($hash)
    {
        $this->rssList->toggleStatus($hash);
        $this->saveState(false);
    }
    public function changeGroup($hash, $label, $rssList)
    {
        $grp = $this->groups->get($hash);
        if ($grp) {
            $grp->name = $label;
            $grp->lst = $rssList;
            $grp->check($this->rssList);
            $this->saveGroups();
        }
    }
    public function change($hash, $rssURL, $rssLabel, $rssAuto = 1)
    {
        $rssOld = new rRSS();
        $rssOld->hash = $hash;
        $rssLabel = trim($rssLabel);
        if (!$this->rssList->isExist($rssOld)) {
            return($this->add($rssURL, $rssLabel, $rssAuto, 1));
        } else {
            $rssNew = new rRSS($rssURL);
            if ($rssNew->hash == $hash) {
                $this->rssList->change($rssNew, $rssLabel, $rssAuto);
                $this->saveState(false);
                return(true);
            } else {
                $enabled = $this->rssList->getEnabled($rssOld);
                $this->addFeed($rssNew, $rssLabel, $rssAuto, $enabled, $hash);
            }
        }
    }
    public function addGroup($label, $rssList)
    {
        $grp = new rRSSGroup($label);
        $grp->lst = $rssList;
        $grp->check($this->rssList);
        $this->groups->add($grp);
        $this->saveGroups();
    }
    public function add($rssURL, $rssLabel = null, $rssAuto = 0, $enabled = 1)
    {
        $this->addFeed(new rRSS($rssURL), $rssLabel, $rssAuto, $enabled);
    }
    public function getTorrents($rss, $url, $isStart, $isAddPath, $directory, $label, $throttle, $ratio, $needFlush = true)
    {
        if (!self::isDryRun()) {
            self::log("Load torrent [$url]");
            $thash = 'Failed';
            $ret = $rss->getTorrent($url);
            if ($ret !== false) {
                $addition = [];
                // Both arrive in the filter as the user typed them -- unlike
                // the name and the pattern beside them they are not URL-decoded
                // out of the POST body -- so they are quoted rather than pasted
                // in, and a group named with a space or a comma works.
                if (!empty($throttle)) {
                    $addition[] = rTorrent::additionCommand("d.set_throttle_name", $throttle);
                }
                if (!empty($ratio)) {
                    $addition[] = rTorrent::additionCommand("view.set_visible", $ratio);
                }
                global $saveUploadedTorrents;
                $thash = ($ret === 'magnet')
                    ? rTorrent::sendMagnet($url, $isStart, $isAddPath, $directory, $label, $addition)
                    : rTorrent::sendTorrent($ret, $isStart, $isAddPath, $directory, $label, $saveUploadedTorrents, false, true, $addition);
                if ($thash === false) {
                    $thash = 'Failed';
                    @unlink($ret);
                    $ret = false;
                }
            }
            if ($ret === false) {
                $this->rssList->addError("rssCantLoadTorrent", $url);
            }
            $this->history->add($url, $thash, $rss->getItemTimestamp($url), $rss->items[$url]['guid']);
            if ($needFlush) {
                $this->saveHistory();
            }
        } else {
            self::log("Load torrent [$url] (dry-run mode, no real action applied)");
        }
    }
    public function saveHistory()
    {
        if ($this->history->isOverflow()) {
            $urls = [];
            foreach ($this->rssList->lst as $hash => $info) {
                $rss = new rRSS();
                $rss->hash = $hash;
                if ($this->cache->get($rss)) {
                    foreach ($rss->items as $href => $item) {
                        $urls[$href] = true;
                    }
                }
            }
            if (count($urls)) {
                foreach ($this->history->lst as $href => $hash) {
                    if (!array_key_exists($href, $urls) && $this->history->lst[$href]["hash"] === 'Failed') {
                        $this->history->del($href);
                    }
                }
            }
        }
        if ($this->history->isChanged()) {
            $this->history->changed = false;
            $this->cache->set($this->history);
        }
    }
    public function isErrorsOccured()
    {
        return($this->rssList->isErrorsOccured());
    }
    public function hasErrors()
    {
        return(count($this->rssList->err) > 0);
    }
    public function clearErrors()
    {
        $this->rssList->clearErrors();
    }
    public function saveGroups()
    {
        $this->groups->sort();
        $this->cache->set($this->groups);
    }
    public function saveState($mergeErrorsOnly)
    {
        $this->cache->set($this->rssList, $mergeErrorsOnly);
        $this->rssList->resetErrors();
    }
    public function clearFilterTime($filterNo)
    {
        $this->history->clearFilterTime($filterNo);
        $this->saveHistory();
    }
    protected function changeFiltersHash($oldHash, $newHash)
    {
        $flts = new rRSSFilterList();
        $this->cache->get($flts);
        $changed = false;
        foreach ($flts->lst as $filter) {
            if ($filter->rssHash == $oldHash) {
                $filter->rssHash = $newHash;
                $changed = true;
            }
        }
        if ($changed) {
            $this->cache->set($flts);
        }
    }

    protected static function log($msg)
    {
        global $rss_debug_enabled;
        if ($rss_debug_enabled) {
            FileUtil::toLog("RSS: $msg");
        }
    }

    protected static function isDryRun()
    {
        global $rss_debug_enabled;
        return($rss_debug_enabled === 'dry-run');
    }
    private function addFeed($rss, $rssLabel, $rssAuto, $enabled, $oldHash = null)
    {
        if ($this->rssList->isExist($rss)) {
            $this->rssList->addError("rssAlreadyExist", $rss->getMaskedURL());
            return;
        }
        if (!$this->tryFetch($rss)) {
            return;
        }
        if ($rssLabel) {
            $rssLabel = trim($rssLabel);
        }
        if (!$rssLabel || !strlen($rssLabel)) {
            if (array_key_exists('title', $rss->channel)) {
                $rssLabel = $rss->channel['title'];
            } else {
                $rssLabel = 'New RSS';
            }
        }
        $this->rssList->add($rss, $rssLabel, $rssAuto, $enabled);
        // Keep both hashes listed while moving references: get() and loadFilters() prune unknown hashes.
        $this->saveState(false);
        if ($oldHash !== null) {
            $this->changeFiltersHash($oldHash, $rss->hash);
            $this->changeGroupsHash($oldHash, $rss->hash);
            $this->remove($oldHash);
        }
        if ($enabled) {
            $this->checkFilters($rss);
        }
        $this->saveHistory();
    }
    private function changeGroupsHash($oldHash, $newHash)
    {
        $changed = false;
        foreach ($this->groups->lst as $group) {
            foreach ($group->lst as $ndx => $member) {
                if ($member === $oldHash) {
                    $group->lst[$ndx] = $newHash;
                    $changed = true;
                }
            }
        }
        if ($changed) {
            $this->saveGroups();
        }
    }
    // The feed as stored. When nothing is stored for it yet, a new one at the
    // address the list holds, so that fetching it stores it. False when there
    // is neither.
    private function stored($hash, $info)
    {
        $rss = new rRSS(array_key_exists('url', $info) ? $info['url'] : null);
        $rss->hash = $hash;
        return(($this->cache->get($rss) || !empty($rss->srcURL)) ? $rss : false);
    }
    private function tryFetch($rss)
    {
        $success = $rss->fetch($this->history) && $this->cache->set($rss);
        if (!$success) {
            $this->rssList->addError("cantFetchRSS", $rss->getMaskedURL(), join("; ", $rss->lastErrorMsgs));
        }
        return($success);
    }
}
