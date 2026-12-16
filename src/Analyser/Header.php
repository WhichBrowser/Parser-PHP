<?php

namespace WhichBrowser\Analyser;

use WhichBrowser\Constants;
use WhichBrowser\Model\Version;
use WhichBrowser\Parser;

trait Header
{
    private function &analyseHeaders()
    {
        /* Analyse the main useragent header */

        if ($header = $this->getHeader('User-Agent')) {
            $this->analyseUserAgent($header);
        }


        /* Analyse secondary useragent headers */

        if ($header = $this->getHeader('X-Original-User-Agent')) {
            $this->additionalUserAgent($header);
        }
        
        if ($header = $this->getHeader('X-Device-User-Agent')) {
            $this->additionalUserAgent($header);
        }
        
        if ($header = $this->getHeader('Device-Stock-UA')) {
            $this->additionalUserAgent($header);
        }
        
        if ($header = $this->getHeader('X-OperaMini-Phone-UA')) {
            $this->additionalUserAgent($header);
        }

        if ($header = $this->getHeader('X-UCBrowser-Device-UA')) {
            $this->additionalUserAgent($header);
        }
        

        /* Analyse browser specific headers */

        if ($header = $this->getHeader('X-OperaMini-Phone')) {
            $this->analyseOperaMiniPhone($header);
        }
        
        if ($header = $this->getHeader('X-UCBrowser-Phone-UA')) {
            $this->analyseOldUCUserAgent($header);
        }
        
        if ($header = $this->getHeader('X-UCBrowser-UA')) {
            $this->analyseNewUCUserAgent($header);
        }
        
        if ($header = $this->getHeader('X-Puffin-UA')) {
            $this->analysePuffinUserAgent($header);
        }
        
        if ($header = $this->getHeader('Baidu-FlyFlow')) {
            $this->analyseBaiduHeader($header);
        }
        

        /* Analyse Android WebView browser ids */

        if ($header = $this->getHeader('X-Requested-With')) {
            $this->analyseBrowserId($header);
        }
        

        /* Analyse WAP profile header */

        if ($header = $this->getHeader('X-Wap-Profile')) {
            $this->analyseWapProfile($header);
        }


        /* Windows NT 10.0 is Windows 10 or Windows 11, this runs before the Client Hints which can tell them apart */

        $this->analyseWindowsVersion();


        /* Analyse User-Agent Client Hints headers */

        if ($hints = $this->getClientHints()) {
            $this->analyseClientHints($hints);
        }

        return $this;
    }



    private function analyseUserAgent($header)
    {
        new Header\Useragent($header, $this->data, $this->options);
    }

    private function analyseBaiduHeader($header)
    {
        new Header\Baidu($header, $this->data);
    }

    private function analyseOperaMiniPhone($header)
    {
        new Header\OperaMini($header, $this->data);
    }

    private function analyseBrowserId($header)
    {
        new Header\BrowserId($header, $this->data);
    }

    private function analysePuffinUserAgent($header)
    {
        new Header\Puffin($header, $this->data);
    }

    private function analyseNewUCUserAgent($header)
    {
        new Header\UCBrowserNew($header, $this->data);
    }

    private function analyseOldUCUserAgent($header)
    {
        new Header\UCBrowserOld($header, $this->data);
    }

    private function analyseWapProfile($header)
    {
        new Header\Wap($header, $this->data);
    }


    private function analyseClientHints($hints)
    {
        new Header\ClientHints($hints, $this->data, $this->getHeader('User-Agent'));
    }


    /**
     * The User-Agent reports Windows 11 as Windows NT 10.0, so for browsers released
     * after Windows 11 (October 2021) the version is either 10 or 11. Older browsers
     * keep Windows 10, which is the only version they can run on.
     */

    private function analyseWindowsVersion()
    {
        $os = $this->data->os;

        if ($os->name != 'Windows' || empty($os->version) || $os->version->value != '10.0' || $os->version->alias != '10') {
            return;
        }

        if ($this->data->device->type == Constants\DeviceType::BOT) {
            return;
        }

        $recent = false;

        if ($this->data->isEngine('Blink') && preg_match('/Chrome\/([0-9]+)/u', (string) $this->getHeader('User-Agent'), $match)) {
            $recent = intval($match[1]) >= 94;
        }

        if ($this->data->isEngine('Gecko') && !empty($this->data->engine->version)) {
            $recent = $this->data->engine->version->is('>=', '93');
        }

        if ($recent) {
            $os->version = new Version([ 'value' => '10.0', 'alias' => '10/11' ]);
        }
    }


    private function additionalUserAgent($ua)
    {
        $extra = new Parser($ua);

        if ($extra->device->type != Constants\DeviceType::DESKTOP) {
            if (isset($extra->os->name)) {
                $this->data->os = $extra->os;
            }
            
            if ($extra->device->identified) {
                $this->data->device = $extra->device;
            }
        }
    }


    private function getClientHints()
    {
        $hints = [];

        foreach ($this->headers as $k => $v) {
            $name = strtolower($k);

            if (substr($name, 0, 9) == 'sec-ch-ua' && !isset($hints[$name])) {
                $hints[$name] = substr($v, 0, 1024);
            }
        }

        return $hints;
    }


    private function getHeader($h)
    {
        /* Find the header that matches */
        foreach ($this->headers as $k => $v) {
            if (strtolower($h) == strtolower($k)) {
                /* And return the first 1024 bytes */
                return substr($v, 0, 1024);
            }
        }
    }
}
