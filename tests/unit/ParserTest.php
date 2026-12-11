<?php
namespace WhichBrowserTest;

use PHPUnit\Framework\TestCase;
use WhichBrowser\Parser;

/**
 * @covers WhichBrowser\Parser
 */
class ParserTest extends TestCase
{
    public function testCreatingParserWithString()
    {
        $parser = new Parser("Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0; InfoPath.1)");

        $this->assertTrue($parser instanceof \WhichBrowser\Parser);

        $this->assertTrue($parser->isBrowser('Internet Explorer', '=', '6.0'));
    }

    public function testCreatingParserWithHeaders()
    {
        $parser = new Parser([
            'User-Agent' => 'Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0; InfoPath.1)'
        ]);

        $this->assertTrue($parser instanceof \WhichBrowser\Parser);

        $this->assertTrue($parser->isBrowser('Internet Explorer', '=', '6.0'));
    }

    public function testCreatingParserWithOptions()
    {
        $parser = new Parser([
            'headers' => [
                'User-Agent' => 'Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0; InfoPath.1)'
            ]
        ]);

        $this->assertTrue($parser instanceof \WhichBrowser\Parser);

        $this->assertTrue($parser->isBrowser('Internet Explorer', '=', '6.0'));
    }

    public function testCreatingParserWithoutArgumentsAndCallAnalyse()
    {
        $parser = new Parser();
        $parser->analyse("Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0; InfoPath.1)");
        
        $this->assertTrue($parser instanceof \WhichBrowser\Parser);

        $this->assertTrue($parser->isBrowser('Internet Explorer', '=', '6.0'));
    }

    public function testDeclaredPropertiesStayDefinedWhenUnknown()
    {
        foreach ([
            'Mozilla/5.0 zgrab/0.x',
            'Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0; InfoPath.1)'
        ] as $ua) {
            $parser = new Parser($ua);

            foreach ([ 'browser', 'engine', 'os', 'device' ] as $model) {
                $defined = get_object_vars($parser->$model);

                foreach (array_keys(get_class_vars(get_class($parser->$model))) as $property) {
                    $this->assertArrayHasKey($property, $defined, "{$model}->{$property} is undefined for {$ua}");
                }
            }
        }

        /* A bot has no os details, Internet Explorer has no family */
        $this->assertNull((new Parser('Mozilla/5.0 zgrab/0.x'))->os->version);
        $this->assertNull((new Parser('Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0; InfoPath.1)'))->browser->family);
    }
}
