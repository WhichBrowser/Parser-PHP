<?php

namespace WhichBrowser\Analyser\Header;

use WhichBrowser\Constants;
use WhichBrowser\Data;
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

    /**
     * Sec-CH-UA-Form-Factors values and their device type, most specific first: a
     * list can carry several, such as "Desktop", "XR" for Galaxy XR.
     */

    const FORM_FACTORS = [
        'XR'            => Constants\DeviceType::HEADSET,
        'EInk'          => Constants\DeviceType::EREADER,
        'Watch'         => Constants\DeviceType::WATCH,
        'Automotive'    => Constants\DeviceType::CAR,
        'Tablet'        => Constants\DeviceType::TABLET,
        'Mobile'        => Constants\DeviceType::MOBILE,
        'Desktop'       => Constants\DeviceType::DESKTOP,
    ];

    /**
     * A version number, such as the ones in Sec-CH-UA and Sec-CH-UA-Platform-Version
     */

    const VERSION = '/^[0-9]+(\.[0-9]+)*$/';

    private $data;

    private $hints;

    private $useragent;

    private $platform;

    public function __construct($hints, &$data, $useragent = '')
    {
        $this->data =& $data;
        $this->hints = $hints;
        $this->useragent = (string) $useragent;
        $this->platform = StructuredField::parseString($this->getHint('sec-ch-ua-platform'));

        if (!isset($this->data->engine->name) || $this->data->engine->name != 'Blink') {
            return;
        }

        $this->detectBrowser();
        $this->detectOperatingSystem();
        $this->detectArchitecture();
        $this->detectModel();
        $this->detectFormFactor();
    }


    private function getHint($name)
    {
        return isset($this->hints[$name]) ? $this->hints[$name] : null;
    }


    /**
     * The major version, the part of a version number before the first dot
     */

    private function major($version)
    {
        return explode('.', (string) $version)[0];
    }


    /* Browser name and version, from Sec-CH-UA and Sec-CH-UA-Full-Version-List */

    private function detectBrowser()
    {
        $brands = $this->parseBrands($this->getHint('sec-ch-ua'));
        $fullVersions = $this->parseBrands($this->getHint('sec-ch-ua-full-version-list'));

        $best = null;

        foreach (array_keys(self::BRANDS) as $brand) {
            if (isset($brands[$brand]) || isset($fullVersions[$brand])) {
                $best = $brand;
                break;
            }
        }

        if (is_null($best)) {
            return;
        }

        $definition = self::BRANDS[$best];
        $fullVersion = !empty($fullVersions[$best]) ? $fullVersions[$best] : $this->getFullVersion(isset($brands[$best]) ? $brands[$best] : '');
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

    private function getFullVersion($brandVersion)
    {
        $version = StructuredField::parseString($this->getHint('sec-ch-ua-full-version'));

        if (is_null($version) || !preg_match(self::VERSION, $version) || $brandVersion === '') {
            return null;
        }

        if ($this->major($version) != $this->major($brandVersion)) {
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

        $major = !is_null($version) ? $this->major($version) : null;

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
            if ($this->major($version) == $this->major($this->data->browser->version->value)) {
                $version = $this->data->browser->version->value;
            }
        }

        /* The browser keeps the Chrome family the User-Agent gives, like the Chromium browsers the User-Agent names */

        $family = isset($this->data->browser->family) ? $this->data->browser->family : null;

        $this->data->browser->reset([
            'name'      => $definition['name'],
            'family'    => $family,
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
     * Chromium reduces its version to MAJOR.0.0.0.
     */

    private function refineVersion($version)
    {
        $current = $this->data->browser->version;

        if (is_null($version) || is_null($current) || $this->major($version) != $this->major($current->value)) {
            return;
        }

        $current->value = $version;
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
                $result[$item['value']] = preg_match(self::VERSION, $version) ? $version : '';
            }
        }

        return $result;
    }


    /**
     * Whether Sec-CH-UA-Platform names the operating system the User-Agent analysis found,
     * and, when a platform is given, whether it is that platform
     */

    private function platformMatches($platform = null)
    {
        if (is_null($this->platform) || !isset(self::PLATFORMS[$this->platform])) {
            return false;
        }

        if (!is_null($platform) && $this->platform !== $platform) {
            return false;
        }

        return isset($this->data->os->name) && $this->data->os->name == self::PLATFORMS[$this->platform];
    }


    /* Operating system version, from Sec-CH-UA-Platform and Sec-CH-UA-Platform-Version */

    private function detectOperatingSystem()
    {
        $version = StructuredField::parseString($this->getHint('sec-ch-ua-platform-version'));

        if (!$this->platformMatches() || is_null($version) || !preg_match(self::VERSION, $version)) {
            return;
        }

        $os = $this->data->os;

        /*
         * Windows reports the Windows.Foundation.UniversalApiContract version: 13 and up is
         * Windows 11, 1 to 10 is Windows 10. 0 is Windows 7, 8 or 8.1, which a browser that
         * sends Windows NT 10.0 does not identify, so it keeps the Windows 10 the User-Agent gives.
         */

        if ($this->platform == 'Windows' && !empty($os->version) && $os->version->value == '10.0') {
            $os->version = new Version([ 'value' => '10.0', 'alias' => intval($this->major($version)) >= 13 ? '11' : '10' ]);
        }

        /* Chromium freezes macOS at 10.15.7 */

        if ($this->platform == 'macOS' && !empty($os->version) && $os->version->value == '10.15.7') {
            $os->version = new Version([ 'value' => $version, 'details' => 2 ]);
        }

        /* Chromium freezes Android at 10 in the reduced User-Agent, together with the model K */

        if ($this->platform == 'Android' && preg_match('/Android 10; K\)/u', $this->useragent)) {
            $os->version = new Version([ 'value' => preg_replace('/(\.0)+$/', '', $version) ]);
        }
    }


    /**
     * Processor architecture of the operating system, from Sec-CH-UA-Arch, Sec-CH-UA-Bitness
     * and Sec-CH-UA-WoW64. Chromium freezes the User-Agent at Win64; x64 on every Windows
     * computer, so the architecture is only set from the hints, and only when the platform
     * hint names the same operating system as the User-Agent. A 32-bit browser on 64-bit
     * Windows reports WoW64, and the operating system is then x86_64, whatever the bitness.
     */

    private function detectArchitecture()
    {
        if (!$this->platformMatches()) {
            return;
        }

        $arch = strtolower(trim((string) StructuredField::parseString($this->getHint('sec-ch-ua-arch'))));
        $bitness = StructuredField::parseString($this->getHint('sec-ch-ua-bitness'));
        $wow64 = StructuredField::parseBoolean($this->getHint('sec-ch-ua-wow64'));

        /* A list of Android ABIs names the architecture with its first, preferred, entry */

        if (preg_match('/^\[([^,\]]*)/', $arch, $abiList)) {
            $abi = trim($abiList[1]);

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


    /**
     * Device model, from Sec-CH-UA-Model. Chromium replaces the Android model with K in its reduced User-Agent, and sends it
     * in Sec-CH-UA-Model. The model goes through the device database, like a model in
     * the User-Agent, and is shown as it is if the database does not know it.
     */

    private function detectModel()
    {
        $model = StructuredField::parseString($this->getHint('sec-ch-ua-model'));

        if (!$this->platformMatches('Android') || is_null($model) || trim($model) === '') {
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
     * Device type, from Sec-CH-UA-Form-Factors. Chromium sends the same desktop-class
     * User-Agent for desktops, large tablets, Samsung DeX and headsets, so the form factor
     * replaces a desktop or missing type, and keeps the manufacturer and model. A type the
     * User-Agent states otherwise stays.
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

        /* Samsung Internet guesses Samsung DeX from its desktop-class User-Agent, which another form factor rules out */

        if ($this->data->device->manufacturer == 'Samsung' && $this->data->device->model == 'DeX') {
            $this->data->device->reset();
        }

        $this->data->device->type = $type;
    }
}
