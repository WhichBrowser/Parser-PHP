<?php

    include_once __DIR__ . '/bootstrap.php';
    include __DIR__ . '/../data/browsers-chrome.php';

    echo "Updating chrome versions...\n";

    /* The Chromium Dash release API caps `num` at 1000 server-side, which covers the
     * full stable release history of both platforms. */
    function fetchStableVersions($platform)
    {
        $url = 'https://chromiumdash.appspot.com/fetch_releases?channel=Stable&num=1000&platform=' . $platform;
        $body = file_get_contents($url);
        $releases = $body === false ? null : json_decode($body, true);

        if (!is_array($releases)) {
            fwrite(STDERR, "Failed to fetch {$platform} releases from {$url}\n");
            exit(1);
        }

        $versions = [];
        foreach ($releases as $release) {
            $versions[] = implode('.', array_slice(explode('.', $release['version']), 0, 3));
        }

        return array_unique($versions);
    }

    function addStableVersions(array $list, array $versions)
    {
        foreach ($versions as $version) {
            if (!isset($list[$version])) {
                $list[$version] = 'stable';
            }
        }

        uksort($list, 'version_compare');
        return $list;
    }

    WhichBrowser\Data\Chrome::$DESKTOP = addStableVersions(WhichBrowser\Data\Chrome::$DESKTOP, fetchStableVersions('Mac'));
    WhichBrowser\Data\Chrome::$MOBILE = addStableVersions(WhichBrowser\Data\Chrome::$MOBILE, fetchStableVersions('Android'));

    $result  = "";
    $result .= "<?php\n\n";
    $result .= "namespace WhichBrowser\Data;\n\n";
    $result .= "Chrome::\$DESKTOP = [\n";
    foreach (WhichBrowser\Data\Chrome::$DESKTOP as $version => $channel) {
        $result .= "    '{$version}' => '{$channel}',\n";
    }
    $result .= "];\n\n";
    $result .= "Chrome::\$MOBILE = [\n";
    foreach (WhichBrowser\Data\Chrome::$MOBILE as $version => $channel) {
        $result .= "    '{$version}' => '{$channel}',\n";
    }
    $result .= "];\n";

    file_put_contents(__DIR__ . '/../data/browsers-chrome.php', $result);
