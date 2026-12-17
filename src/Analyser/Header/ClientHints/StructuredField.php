<?php

namespace WhichBrowser\Analyser\Header\ClientHints;

/**
 * Parser for the subset of RFC 8941 structured field values that the
 * User-Agent Client Hints headers use: lists of strings with parameters,
 * single strings and booleans.
 *
 * Values that do not parse are treated as absent, so a malformed or spoofed
 * header never throws.
 *
 * @internal
 */

class StructuredField
{
    /**
     * Parse a list, such as the value of Sec-CH-UA
     *
     * @param  string   $value  The header value
     *
     * @return array    A list of [ 'value' => string, 'params' => [ key => value ] ], one entry
     *                  for every string item; items of other types are skipped
     */

    public static function parseList($value)
    {
        $result = [];
        $input = (string) $value;
        $length = strlen($input);
        $position = 0;

        self::skipWhitespace($input, $position);

        while ($position < $length) {
            if ($input[$position] == '"') {
                $item = self::parseQuotedString($input, $position);
                if (is_null($item)) {
                    return $result;
                }

                $params = self::parseParameters($input, $position);
                $result[] = [ 'value' => $item, 'params' => $params ];
            } else {
                /* Inner lists, tokens, numbers and byte sequences are not used by these headers: skip to the next comma outside a string */
                $quoted = false;

                while ($position < $length && ($quoted || $input[$position] != ',')) {
                    if ($quoted && $input[$position] == '\\') {
                        $position++;
                    } elseif ($input[$position] == '"') {
                        $quoted = !$quoted;
                    }

                    $position++;
                }
            }

            self::skipWhitespace($input, $position);

            if ($position < $length) {
                if ($input[$position] != ',') {
                    return $result;
                }

                $position++;
                self::skipWhitespace($input, $position);
            }
        }

        return $result;
    }


    /**
     * Parse a single string, such as the value of Sec-CH-UA-Platform
     *
     * @param  string   $value  The header value
     *
     * @return string|null      The unquoted string, or null if the value is not a string
     */

    public static function parseString($value)
    {
        $input = trim((string) $value);

        if ($input === '') {
            return null;
        }

        if ($input[0] != '"') {
            return null;
        }

        $position = 0;
        $result = self::parseQuotedString($input, $position);

        if ($position != strlen($input)) {
            return null;
        }

        return $result;
    }


    /**
     * Parse a boolean, such as the value of Sec-CH-UA-Mobile
     *
     * @param  string   $value  The header value
     *
     * @return bool|null        The boolean, or null if the value is not a boolean
     */

    public static function parseBoolean($value)
    {
        $input = trim((string) $value);

        if ($input === '?1') {
            return true;
        }

        if ($input === '?0') {
            return false;
        }

        return null;
    }


    private static function parseQuotedString($input, &$position)
    {
        $length = strlen($input);
        $result = '';

        $position++;

        while ($position < $length) {
            $char = $input[$position];
            $position++;

            if ($char == '\\') {
                if ($position >= $length) {
                    return null;
                }

                $next = $input[$position];
                $position++;

                if ($next != '"' && $next != '\\') {
                    return null;
                }

                $result .= $next;
            } elseif ($char == '"') {
                return $result;
            } elseif (ord($char) < 0x20 || ord($char) > 0x7e) {
                return null;
            } else {
                $result .= $char;
            }
        }

        return null;
    }


    private static function parseParameters($input, &$position)
    {
        $length = strlen($input);
        $params = [];

        while ($position < $length && $input[$position] == ';') {
            $position++;
            self::skipSpaces($input, $position);

            if (!preg_match('/\G[a-z*][a-z0-9_\-.*]*/', $input, $match, 0, $position)) {
                break;
            }

            $key = $match[0];
            $position += strlen($key);
            $params[$key] = true;

            if ($position < $length && $input[$position] == '=') {
                $position++;

                if ($position < $length && $input[$position] == '"') {
                    $params[$key] = self::parseQuotedString($input, $position);
                } elseif (preg_match('/\G[^;,\s]*/', $input, $match, 0, $position)) {
                    $params[$key] = $match[0];
                    $position += strlen($match[0]);
                }
            }
        }

        return $params;
    }


    private static function skipWhitespace($input, &$position)
    {
        $length = strlen($input);

        while ($position < $length && ($input[$position] == ' ' || $input[$position] == "\t")) {
            $position++;
        }
    }


    private static function skipSpaces($input, &$position)
    {
        $length = strlen($input);

        while ($position < $length && $input[$position] == ' ') {
            $position++;
        }
    }
}
