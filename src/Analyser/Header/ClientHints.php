<?php

namespace WhichBrowser\Analyser\Header;

use WhichBrowser\Constants;
use WhichBrowser\Data;
use WhichBrowser\Model\Device;
use WhichBrowser\Model\Using;
use WhichBrowser\Model\Version;
use WhichBrowser\Analyser\Header\ClientHints\StructuredField;

/**
 * Refines the result of the User-Agent analysis with the User-Agent Client Hints
 * headers (Sec-CH-UA and friends) that Chromium based browsers send.
 *
 * The hints only refine a result the User-Agent already identified as Chromium:
 * they never turn another engine into Chromium, and they never override a value
 * the User-Agent states unless that value is one Chromium freezes in its reduced
 * User-Agent (the Chrome version, Android 10, macOS 10.15.7, Windows NT 10.0).
 *
 * Sec-CH-UA-Mobile is not read: it states a preference for a mobile experience,
 * which a desktop browser can also send, not what the device is.
 *
 * @internal
 */

class ClientHints
{
    /**
     * Brands that identify a browser, most specific first. When a list carries several
     * of them, the first one in this table wins, whatever their order in the header,
     * which Chromium shuffles. Browser and app brands come before the brands of the
     * runtimes they embed, so an app that also sends "Microsoft Edge WebView2" or
     * "Android WebView" keeps its own name. "Chromium" and the GREASE brands are not
     * listed, so they never match.
     *
     * - name:     the browser name, the same one the User-Agent analysis uses
     * - using:    the name of the embedded runtime, the browser itself stays unknown
     * - details:  the number of version parts the browser shows
     * - rename:   whether the brand may replace the browser name the User-Agent gave
     */

    const BRANDS = [
        'Opera GX'                  => [ 'name' => 'Opera GX', 'details' => 2, 'rename' => true ],
        'Brave'                     => [ 'name' => 'Brave', 'rename' => true ],
        'Opera'                     => [ 'name' => 'Opera', 'details' => 2, 'rename' => true ],
        'Samsung Browser'           => [ 'name' => 'Samsung Internet', 'rename' => true ],
        'Samsung Internet'          => [ 'name' => 'Samsung Internet', 'rename' => true ],
        'YaBrowser'                 => [ 'name' => 'Yandex Browser', 'details' => 2, 'rename' => true ],
        'Yandex'                    => [ 'name' => 'Yandex Browser', 'details' => 2, 'rename' => true ],
        'Whale'                     => [ 'name' => 'Whale Browser', 'rename' => true ],
        'Vivaldi'                   => [ 'name' => 'Vivaldi', 'details' => 2, 'rename' => true ],
        'DuckDuckGo'                => [ 'name' => 'DuckDuckGo', 'rename' => true ],
        'Microsoft Edge WebView2'   => [ 'using' => 'Edge WebView2' ],
        'Android WebView'           => [ 'using' => 'Chromium WebView' ],
        'Microsoft Edge'            => [ 'name' => 'Edge', 'details' => 1, 'rename' => false ],
        'Google Chrome'             => [ 'name' => 'Chrome', 'details' => 1, 'rename' => false ],
    ];

    /**
     * Browser names the User-Agent gives to any Chromium based browser that does not
     * identify itself, which a more specific brand may replace. Embedders of WebView2,
     * such as DuckDuckGo on Windows, send the Edge User-Agent.
     */

    const GENERIC = [ 'Chrome', 'Chromium', 'Edge' ];

    /**
     * Sec-CH-UA-Form-Factors values and their device type, most specific first: a
     * list can carry several, such as "Desktop", "XR" for Galaxy XR.
     */

    /**
     * Sec-CH-UA-Platform values and the operating system name the User-Agent analysis uses.
     * These are all the values MDN documents except "Unknown", which matches no operating
     * system. Chrome on iOS runs on WebKit, so its hints never reach this analyser.
     */

    const PLATFORMS = [
        'Android'       => 'Android',
        'Chrome OS'     => 'Chrome OS',
        'Chromium OS'   => 'Chrome OS',
        'iOS'           => 'iOS',
        'Linux'         => 'Linux',
        'macOS'         => 'OS X',
        'Windows'       => 'Windows',
    ];

    /**
     * Android ABIs, which Sec-CH-UA-Arch can list instead of an architecture, most preferred
     * first, such as "[arm64-v8a, armeabi-v7a, armeabi]"
     */

    const ABIS = [
        'arm64-v8a'     => 'arm64',
        'armeabi-v7a'   => 'arm',
        'armeabi'       => 'arm',
        'x86_64'        => 'x86_64',
        'x86'           => 'x86',
    ];

    const FORM_FACTORS = [
        'XR'            => Constants\DeviceType::HEADSET,
        'EInk'          => Constants\DeviceType::EREADER,
        'Watch'         => Constants\DeviceType::WATCH,
        'Automotive'    => Constants\DeviceType::CAR,
        'Tablet'        => Constants\DeviceType::TABLET,
        'Mobile'        => Constants\DeviceType::MOBILE,
        'Desktop'       => Constants\DeviceType::DESKTOP,
    ];

    private $data;

    private $hints;

    private $useragent;

    public function __construct($hints, &$data, $useragent = '')
    {
        $this->data =& $data;
        $this->hints = $hints;
        $this->useragent = (string) $useragent;

        if (!isset($this->data->engine->name) || $this->data->engine->name != 'Blink') {
            return;
        }

        if ($this->data->device->type == Constants\DeviceType::BOT) {
            return;
        }

        $this->detectBrowser();
        $this->detectOperatingSystem();
        $this->detectArchitecture();
        $this->detectDevice();
    }


    private function getHint($name)
    {
        return isset($this->hints[$name]) ? $this->hints[$name] : null;
    }


    /* Browser name and version, from Sec-CH-UA and Sec-CH-UA-Full-Version-List */

    private function detectBrowser()
    {
        $brands = $this->parseBrands($this->getHint('sec-ch-ua'));
        $full = $this->parseBrands($this->getHint('sec-ch-ua-full-version-list'));

        $best = null;

        foreach (array_keys(self::BRANDS) as $brand) {
            if (isset($brands[$brand]) || isset($full[$brand])) {
                $best = $brand;
                break;
            }
        }

        if (is_null($best)) {
            return;
        }

        $definition = self::BRANDS[$best];
        $fullVersion = !empty($full[$best]) ? $full[$best] : $this->getFullVersion(isset($brands[$best]) ? $brands[$best] : '');
        $version = !is_null($fullVersion) ? $fullVersion : (!empty($brands[$best]) ? $brands[$best] : null);

        if (isset($definition['using'])) {
            $this->applyUsing($definition['using'], $version);
            return;
        }

        $this->applyBrowser($definition, $version, !is_null($fullVersion));
    }


    /**
     * Sec-CH-UA-Full-Version is the deprecated hint that Sec-CH-UA-Full-Version-List replaces.
     * It carries the full version of the browser, so it only counts when it belongs to the
     * same release as the brand version.
     */

    private function getFullVersion($significant)
    {
        $version = StructuredField::parseString($this->getHint('sec-ch-ua-full-version'));

        if (is_null($version) || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $version) || $significant === '') {
            return null;
        }

        if (explode('.', $version)[0] != explode('.', $significant)[0]) {
            return null;
        }

        return $version;
    }


    private function applyUsing($name, $version)
    {
        if (isset($this->data->browser->using)) {
            return;
        }

        if (!isset($this->data->browser->name) || !in_array($this->data->browser->name, self::GENERIC)) {
            return;
        }

        $major = !is_null($version) ? explode('.', $version)[0] : null;

        $this->data->browser->reset();
        $this->data->browser->using = new Using([ 'name' => $name, 'version' => $major ? new Version([ 'value' => $major ]) : null ]);
        $this->data->browser->type = Constants\BrowserType::UNKNOWN;
    }


    private function applyBrowser($definition, $version, $isFullVersion)
    {
        $current = isset($this->data->browser->name) ? $this->data->browser->name : null;

        if (isset($this->data->browser->using) || is_null($current)) {
            return;
        }

        /* The User-Agent already names this browser, or a variant of it such as Opera Mobile */

        if (substr($current, 0, strlen($definition['name'])) == $definition['name']) {
            if ($isFullVersion) {
                $this->refineVersion($version);
            }

            return;
        }

        /* A more specific variant of the browser the User-Agent names, such as Opera GX for Opera */

        $isVariant = substr($definition['name'], 0, strlen($current)) == $current;

        if (!$definition['rename'] || (!in_array($current, self::GENERIC) && !$isVariant)) {
            return;
        }

        /* A variant shares the version of the browser it is based on, which the User-Agent gives in more detail than Sec-CH-UA */

        if ($isVariant && !$isFullVersion && !is_null($version) && !empty($this->data->browser->version)) {
            if (explode('.', $version)[0] == explode('.', (string) $this->data->browser->version->value)[0]) {
                $version = $this->data->browser->version->value;
            }
        }

        $this->data->browser->reset([
            'name'      => $definition['name'],
            'type'      => Constants\BrowserType::BROWSER,
            'stock'     => false,
            'channel'   => '',
            'version'   => !is_null($version) ? new Version([
                'value'     => $version,
                'details'   => isset($definition['details']) ? $definition['details'] : null
            ]) : null
        ]);
    }


    /**
     * Replace a version from the User-Agent with the full version of the same release.
     * Chromium reduces its version to MAJOR.0.0.0, which also hides the release channel.
     */

    private function refineVersion($version)
    {
        $current = $this->data->browser->version;

        if (is_null($version) || is_null($current) || explode('.', $version)[0] != explode('.', (string) $current->value)[0]) {
            return;
        }

        $current->value = $version;

        if ($this->data->browser->name == 'Chrome') {
            $platform = $this->data->os->name == 'Android' ? 'mobile' : 'desktop';

            if (Data\Chrome::getChannel($platform, $version) == 'beta') {
                $this->data->browser->channel = 'Beta';
            }
        }
    }


    /**
     * Return the brands of a Sec-CH-UA list as brand => version
     */

    private function parseBrands($header)
    {
        $result = [];

        if (is_null($header)) {
            return $result;
        }

        foreach (StructuredField::parseList($header) as $item) {
            if (!isset($result[$item['value']])) {
                $version = isset($item['params']['v']) && is_string($item['params']['v']) ? $item['params']['v'] : '';
                $result[$item['value']] = preg_match('/^[0-9]+(\.[0-9]+)*$/', $version) ? $version : '';
            }
        }

        return $result;
    }


    /* Operating system version, from Sec-CH-UA-Platform and Sec-CH-UA-Platform-Version */

    private function detectOperatingSystem()
    {
        $platform = StructuredField::parseString($this->getHint('sec-ch-ua-platform'));
        $version = StructuredField::parseString($this->getHint('sec-ch-ua-platform-version'));

        if (is_null($platform) || is_null($version) || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $version)) {
            return;
        }

        $os = $this->data->os;

        /* Windows reports the Windows.Foundation.UniversalApiContract version: 1 to 10 is Windows 10, 13 and up is Windows 11 */

        if ($platform == 'Windows' && $os->name == 'Windows' && !empty($os->version) && $os->version->value == '10.0') {
            $major = intval(explode('.', $version)[0]);

            if ($major >= 13) {
                $os->version = new Version([ 'value' => '10.0', 'alias' => '11' ]);
            } elseif ($major >= 1) {
                $os->version = new Version([ 'value' => '10.0', 'alias' => '10' ]);
            }
        }

        /* Chromium freezes macOS at 10.15.7 */

        if ($platform == 'macOS' && $os->name == 'OS X' && (empty($os->version) || $os->version->value == '10.15.7')) {
            $os->version = new Version([ 'value' => $version, 'details' => 2 ]);
        }

        /* Chromium freezes Android at 10 in the reduced User-Agent, together with the model K */

        if ($platform == 'Android' && $os->name == 'Android' && preg_match('/Android 10; K\)/u', $this->useragent)) {
            $os->version = new Version([ 'value' => preg_replace('/(\.0)+$/', '', $version) ]);
        }
    }


    /**
     * Processor architecture of the operating system, from Sec-CH-UA-Arch, Sec-CH-UA-Bitness
     * and Sec-CH-UA-WoW64. Chromium freezes the User-Agent at Win64; x64 on every Windows
     * computer, so the architecture is only set from the hints, and only when the platform
     * hint names the same operating system as the User-Agent. A 32-bit browser on 64-bit
     * Windows reports WoW64, and the operating system is then x86_64.
     */

    private function detectArchitecture()
    {
        $platform = StructuredField::parseString($this->getHint('sec-ch-ua-platform'));

        if (is_null($platform) || !isset(self::PLATFORMS[$platform]) || $this->data->os->name != self::PLATFORMS[$platform]) {
            return;
        }

        $arch = strtolower(trim((string) StructuredField::parseString($this->getHint('sec-ch-ua-arch'))));
        $bitness = StructuredField::parseString($this->getHint('sec-ch-ua-bitness'));
        $wow64 = StructuredField::parseBoolean($this->getHint('sec-ch-ua-wow64'));

        /* A list of Android ABIs names the architecture with its first, preferred, entry */

        if (preg_match('/^\[([^,\]]*)/', $arch, $match)) {
            $abi = trim($match[1]);

            if (isset(self::ABIS[$abi])) {
                $this->data->os->architecture = self::ABIS[$abi];
            }

            return;
        }

        if ($arch != 'x86' && $arch != 'arm') {
            return;
        }

        $architecture = null;

        if ($arch == 'x86' && $wow64 === true) {
            $architecture = 'x86_64';
        } elseif ($bitness == '64') {
            $architecture = $arch == 'x86' ? 'x86_64' : 'arm64';
        } elseif ($bitness == '32') {
            $architecture = $arch;
        }

        if (!is_null($architecture)) {
            $this->data->os->architecture = $architecture;
        }
    }


    /* Device model, from Sec-CH-UA-Model, and device type, from Sec-CH-UA-Form-Factors */

    private function detectDevice()
    {
        $this->detectModel();
        $this->detectFormFactor();
    }


    /**
     * Chromium replaces the Android model with K in its reduced User-Agent, and sends it
     * in Sec-CH-UA-Model. The model goes through the device database, like a model in
     * the User-Agent, and is shown as it is if the database does not know it.
     */

    private function detectModel()
    {
        $platform = StructuredField::parseString($this->getHint('sec-ch-ua-platform'));
        $model = StructuredField::parseString($this->getHint('sec-ch-ua-model'));

        if ($platform != 'Android' || $this->data->os->name != 'Android' || is_null($model) || trim($model) === '') {
            return;
        }

        if (!empty($this->data->device->model)) {
            return;
        }

        $model = trim($model);

        $this->data->device->model = $model;
        $this->data->device->identified |= Constants\Id::PATTERN;

        $device = Data\DeviceModels::identify('android', $model);

        if ($device->identified) {
            $device->identified |= $this->data->device->identified;
            $this->data->device = $device;
        }
    }


    /**
     * Chromium sends the same desktop-class User-Agent for desktops, large tablets, Samsung
     * DeX and headsets, so the form factor replaces a desktop type. A type the User-Agent
     * states otherwise stays.
     */

    private function detectFormFactor()
    {
        $values = [];

        foreach (StructuredField::parseList($this->getHint('sec-ch-ua-form-factors')) as $item) {
            $values[] = $item['value'];
        }

        $type = null;

        foreach (self::FORM_FACTORS as $formFactor => $deviceType) {
            if (in_array($formFactor, $values)) {
                $type = $deviceType;
                break;
            }
        }

        if (is_null($type) || $this->data->device->type == $type) {
            return;
        }

        if (!empty($this->data->device->type) && $this->data->device->type != Constants\DeviceType::DESKTOP) {
            return;
        }

        $this->data->device = new Device([ 'type' => $type ]);
    }
}
