<?php
namespace WhichBrowserTest;

use PHPUnit\Framework\TestCase;
use WhichBrowser\Parser;
use WhichBrowser\Model\Main;
use WhichBrowser\Analyser\Header\ClientHints;
use WhichBrowser\Analyser\Header\ClientHints\StructuredField;

/**
 * @covers WhichBrowser\Analyser\Header\ClientHints
 * @covers WhichBrowser\Analyser\Header\ClientHints\StructuredField
 */
class ClientHintsTest extends TestCase
{
    public function testParseListOfBrands()
    {
        $list = StructuredField::parseList('"Not)A;Brand";v="8", "Chromium";v="138", "Brave";v="138"');

        $this->assertEquals([
            [ 'value' => 'Not)A;Brand', 'params' => [ 'v' => '8' ] ],
            [ 'value' => 'Chromium', 'params' => [ 'v' => '138' ] ],
            [ 'value' => 'Brave', 'params' => [ 'v' => '138' ] ],
        ], $list);
    }

    public function testParseListWithEscapesAndOtherItemTypes()
    {
        $list = StructuredField::parseList('"A \\"quoted\\" brand";v="1";primary, token;v="2", ("inner" "list"), "Last";v=3');

        $this->assertEquals([
            [ 'value' => 'A "quoted" brand', 'params' => [ 'v' => '1', 'primary' => true ] ],
            [ 'value' => 'Last', 'params' => [ 'v' => '3' ] ],
        ], $list);
    }

    public function testParseListSkipsCommasInsideOtherItems()
    {
        $list = StructuredField::parseList('token;x="a, b", ("in, ner" "list"), "Brave";v="1"');

        $this->assertEquals([ [ 'value' => 'Brave', 'params' => [ 'v' => '1' ] ] ], $list);
    }

    public function testParseListStopsAtMalformedInput()
    {
        $this->assertEquals([ [ 'value' => 'Chromium', 'params' => [ 'v' => '138' ] ] ], StructuredField::parseList('"Chromium";v="138" "Brave";v="138"'));
        $this->assertEquals([], StructuredField::parseList('"Unterminated'));
        $this->assertEquals([], StructuredField::parseList(''));
    }

    public function testParseString()
    {
        $this->assertEquals('Windows', StructuredField::parseString('"Windows"'));
        $this->assertEquals('', StructuredField::parseString('""'));
        $this->assertNull(StructuredField::parseString('Windows'));
        $this->assertNull(StructuredField::parseString('"Windows" trailing'));
        $this->assertNull(StructuredField::parseString(''));
    }

    public function testParseBoolean()
    {
        $this->assertTrue(StructuredField::parseBoolean('?1'));
        $this->assertFalse(StructuredField::parseBoolean('?0'));
        $this->assertNull(StructuredField::parseBoolean('1'));
    }

    public function testAppBrandWinsOverItsRuntimeInAnyOrder()
    {
        $useragent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/132.0.0.0 Safari/537.36 Edg/132.0.0.0';

        foreach ([
            '"Chromium";v="132", "Microsoft Edge WebView2";v="132", "DuckDuckGo";v="132"',
            '"DuckDuckGo";v="132", "Microsoft Edge WebView2";v="132", "Chromium";v="132"',
        ] as $brands) {
            $result = new Parser([ 'User-Agent' => $useragent, 'Sec-CH-UA' => $brands ]);
            $this->assertEquals('DuckDuckGo 132 on Windows 10/11', $result->toString());
        }
    }

    public function testHintsDoNotChangeAnotherEngine()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:135.0) Gecko/20100101 Firefox/135.0',
            'Sec-CH-UA'                     => '"Chromium";v="135", "Brave";v="135", "Not-A.Brand";v="8"',
            'Sec-CH-UA-Platform'            => '"Windows"',
            'Sec-CH-UA-Platform-Version'    => '"15.0.0"',
        ]);

        $this->assertEquals('Firefox 135.0 on Windows 10/11', $result->toString());
    }

    public function testHintsDoNotOverrideAnotherPlatform()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'Sec-CH-UA'                     => '"Chromium";v="140", "Google Chrome";v="140", "Not=A?Brand";v="24"',
            'Sec-CH-UA-Platform'            => '"Linux"',
            'Sec-CH-UA-Platform-Version'    => '"15.0.0"',
        ]);

        $this->assertEquals('Chrome 140 on Windows 10/11', $result->toString());
    }

    public function testPlatformVersionOfWindows7KeepsWindows10()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'Sec-CH-UA'                     => '"Chromium";v="140", "Google Chrome";v="140", "Not=A?Brand";v="24"',
            'Sec-CH-UA-Platform'            => '"Windows"',
            'Sec-CH-UA-Platform-Version'    => '"0.3.0"',
        ]);

        $this->assertEquals('Chrome 140 on Windows 10', $result->toString());
    }

    public function testMacVersionIsOnlySetOverTheFrozenVersion()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Macintosh; Intel Mac OS X) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'Sec-CH-UA'                     => '"Chromium";v="140", "Google Chrome";v="140", "Not=A?Brand";v="24"',
            'Sec-CH-UA-Platform'            => '"macOS"',
            'Sec-CH-UA-Platform-Version'    => '"15.0.0"',
        ]);

        $this->assertEmpty($result->os->version);
    }

    public function testHintsDoNotRenameAnIdentifiedBrowser()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 YaBrowser/26.3.0.0 Safari/537.36',
            'Sec-CH-UA'                     => '"Chromium";v="144", "Brave";v="144", "Not(A:Brand";v="8"',
        ]);

        $this->assertEquals('Yandex Browser 26.3 on Windows 10/11', $result->toString());
    }

    public function testHintsWithMalformedValuesAreIgnored()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'Sec-CH-UA'                     => 'Brave',
            'Sec-CH-UA-Full-Version-List'   => '"Google Chrome";v="not-a-version"',
            'Sec-CH-UA-Platform'            => '"Windows"',
            'Sec-CH-UA-Platform-Version'    => '"eleven"',
        ]);

        $this->assertEquals('Chrome 140 on Windows 10/11', $result->toString());
    }

    public function testModelInTheUseragentWins()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Linux; Android 10; SM-G960F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
            'Sec-CH-UA-Platform'            => '"Android"',
            'Sec-CH-UA-Model'               => '"Pixel 8"',
        ]);

        $this->assertEquals('Samsung', $result->device->manufacturer);
        $this->assertEquals('Galaxy S9', $result->device->model);
    }

    public function testModelNeedsAnAndroidPlatform()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
            'Sec-CH-UA-Platform'            => '"Linux"',
            'Sec-CH-UA-Model'               => '"SM-A125U"',
        ]);

        $this->assertEquals('Chrome 140 on Android 10', $result->toString());
    }

    public function testMostSpecificFormFactorWinsInAnyOrder()
    {
        foreach ([ '"Desktop", "XR"', '"XR", "Desktop"' ] as $formFactors) {
            $result = new Parser([
                'User-Agent'                => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Sec-CH-UA-Form-Factors'    => $formFactors,
            ]);

            $this->assertEquals('headset', $result->device->type);
        }
    }

    public function testFormFactorKeepsTheManufacturerAndModel()
    {
        $data = new Main();
        $data->engine->name = 'Blink';
        $data->device->type = 'desktop';
        $data->device->manufacturer = 'Lenovo';
        $data->device->model = 'ThinkPad X13';

        new ClientHints([ 'sec-ch-ua-form-factors' => '"Tablet"' ], $data);

        $this->assertEquals('tablet', $data->device->type);
        $this->assertEquals('Lenovo', $data->device->manufacturer);
        $this->assertEquals('ThinkPad X13', $data->device->model);
    }

    public function testFormFactorDropsTheSamsungDexGuessForAnotherFormFactorOnly()
    {
        $useragent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/29.0 Chrome/136.0.0.0 Safari/537.36';

        $headset = new Parser([ 'User-Agent' => $useragent, 'Sec-CH-UA-Form-Factors' => '"XR"' ]);
        $this->assertEquals('Samsung Internet 29.0 on Android', $headset->toString());
        $this->assertEquals('headset', $headset->device->type);

        $desktop = new Parser([ 'User-Agent' => $useragent, 'Sec-CH-UA-Form-Factors' => '"Desktop"' ]);
        $this->assertEquals('Samsung Internet 29.0 on a Samsung DeX running Android', $desktop->toString());
    }

    public function testFormFactorDoesNotReplaceAMobileType()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
            'Sec-CH-UA-Form-Factors'        => '"XR"',
        ]);

        $this->assertEquals('mobile', $result->device->type);
    }

    private function architecture($hints)
    {
        $result = new Parser(array_merge([
            'User-Agent'            => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'Sec-CH-UA-Platform'    => '"Windows"',
        ], $hints));

        return $result->os->architecture;
    }

    public function testArchitecture()
    {
        $this->assertEquals('x86_64', $this->architecture([ 'Sec-CH-UA-Arch' => '"x86"', 'Sec-CH-UA-Bitness' => '"64"' ]));
        $this->assertEquals('x86', $this->architecture([ 'Sec-CH-UA-Arch' => '"x86"', 'Sec-CH-UA-Bitness' => '"32"' ]));
        $this->assertEquals('arm64', $this->architecture([ 'Sec-CH-UA-Arch' => '"arm"', 'Sec-CH-UA-Bitness' => '"64"' ]));
        $this->assertEquals('arm', $this->architecture([ 'Sec-CH-UA-Arch' => '"arm"', 'Sec-CH-UA-Bitness' => '"32"' ]));
    }

    public function testArchitectureInAnyCase()
    {
        /* MDN gives "ARM" as an example value */

        $this->assertEquals('arm64', $this->architecture([ 'Sec-CH-UA-Arch' => '"ARM"', 'Sec-CH-UA-Bitness' => '"64"' ]));
        $this->assertEquals('x86_64', $this->architecture([ 'Sec-CH-UA-Arch' => '"X86"', 'Sec-CH-UA-Bitness' => '"64"' ]));
    }

    public function testArchitectureFromAndroidAbis()
    {
        $headers = [
            'User-Agent'            => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
            'Sec-CH-UA-Platform'    => '"Android"',
        ];

        /* The example from MDN */

        $result = new Parser($headers + [ 'Sec-CH-UA-Arch' => '"[arm64-v8a, armeabi-v7a, armeabi]"' ]);
        $this->assertEquals('arm64', $result->os->architecture);

        $result = new Parser($headers + [ 'Sec-CH-UA-Arch' => '"[armeabi-v7a, armeabi]"', 'Sec-CH-UA-Bitness' => '"64"' ]);
        $this->assertEquals('arm', $result->os->architecture);

        $result = new Parser($headers + [ 'Sec-CH-UA-Arch' => '"[x86_64, x86]"' ]);
        $this->assertEquals('x86_64', $result->os->architecture);

        $result = new Parser($headers + [ 'Sec-CH-UA-Arch' => '"[mips]"' ]);
        $this->assertNull($result->os->architecture);
    }

    public function testArchitectureOnEveryDocumentedPlatform()
    {
        $platforms = [
            [ '"Chrome OS"', 'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'x86_64' ],
            [ '"Chromium OS"', 'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'x86_64' ],
            [ '"Linux"', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'x86_64' ],
            [ '"macOS"', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'x86_64' ],
            [ '"Unknown"', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', null ],
        ];

        foreach ($platforms as list($platform, $useragent, $expected)) {
            $result = new Parser([
                'User-Agent'            => $useragent,
                'Sec-CH-UA-Platform'    => $platform,
                'Sec-CH-UA-Arch'        => '"x86"',
                'Sec-CH-UA-Bitness'     => '"64"',
            ]);

            $this->assertEquals($expected, $result->os->architecture, $platform);
        }
    }

    public function testArchitectureOfA32BitBrowserOn64BitWindows()
    {
        $this->assertEquals('x86_64', $this->architecture([ 'Sec-CH-UA-Arch' => '"x86"', 'Sec-CH-UA-Bitness' => '"32"', 'Sec-CH-UA-WoW64' => '?1' ]));
        $this->assertEquals('x86_64', $this->architecture([ 'Sec-CH-UA-Arch' => '"x86"', 'Sec-CH-UA-WoW64' => '?1' ]));
    }

    public function testArchitectureNeedsTheHints()
    {
        $this->assertNull($this->architecture([]));
        $this->assertNull($this->architecture([ 'Sec-CH-UA-Arch' => '"x86"' ]));
        $this->assertNull($this->architecture([ 'Sec-CH-UA-Arch' => '""', 'Sec-CH-UA-Bitness' => '""' ]));
        $this->assertNull($this->architecture([ 'Sec-CH-UA-Arch' => '"mips"', 'Sec-CH-UA-Bitness' => '"64"' ]));
        $this->assertNull($this->architecture([ 'Sec-CH-UA-Platform' => '"Linux"', 'Sec-CH-UA-Arch' => '"x86"', 'Sec-CH-UA-Bitness' => '"64"' ]));
    }

    public function testArchitectureIsNotInTheReadableString()
    {
        $result = new Parser([
            'User-Agent'            => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'Sec-CH-UA-Platform'    => '"Windows"',
            'Sec-CH-UA-Arch'        => '"arm"',
            'Sec-CH-UA-Bitness'     => '"64"',
        ]);

        $this->assertEquals('Chrome 140 on Windows 10/11', $result->toString());
        $this->assertEquals('arm64', $result->toArray()['os']['architecture']);
    }

    public function testDeprecatedFullVersionRefinesTheVersion()
    {
        /* The Sec-CH-UA-Full-Version example from MDN */

        $headers = [
            'User-Agent'                => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/96.0.0.0 Safari/537.36',
            'Sec-CH-UA'                 => '" Not A;Brand";v="99", "Chromium";v="96", "Google Chrome";v="96"',
            'Sec-CH-UA-Mobile'          => '?0',
            'Sec-CH-UA-Full-Version'    => '"96.0.4664.110"',
            'Sec-CH-UA-Platform'        => '"Windows"',
        ];

        $result = new Parser($headers);
        $this->assertEquals('96.0.4664.110', $result->browser->version->value);

        $headers['Sec-CH-UA-Full-Version'] = '"95.0.4638.69"';
        $result = new Parser($headers);
        $this->assertEquals('96.0.0.0', $result->browser->version->value);
    }

    public function testFullVersionListWinsOverTheDeprecatedFullVersion()
    {
        $result = new Parser([
            'User-Agent'                    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/98.0.0.0 Safari/537.36',
            'Sec-CH-UA'                     => '" Not A;Brand";v="99", "Chromium";v="98", "Google Chrome";v="98"',
            'Sec-CH-UA-Full-Version'        => '"98.0.4750.1"',
            'Sec-CH-UA-Full-Version-List'   => '" Not A;Brand";v="99.0.0.0", "Chromium";v="98.0.4750.0", "Google Chrome";v="98.0.4750.0"',
        ]);

        $this->assertEquals('98.0.4750.0', $result->browser->version->value);
    }
}
