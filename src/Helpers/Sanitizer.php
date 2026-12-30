<?php

namespace Laracroft\Helpers;

use \DateTimeInterface;

class Sanitizer
{
    /**
     * @inheritdoc
     */
    public static function name(string $name) : string
    {
        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /**
     * @inheritdoc
     */
    public static function content(string $content, array|string|null $allowed = null, int $limit = 6000) : string
    {
        if ( $allowed === null ) {
            $allowed = [
                '<p>',
                '<br>',
                '<h1>',
                '<h2>',
                '<h3>',
                '<strong>',
                '<b>',
                '<em>',
                '<i>',
                '<u>',
                '<s>',
                '<strike>',
                '<ol>',
                '<ul>',
                '<li>',
                '<a>',
                '<span>',
                '<div>'
            ];
        }

        // Null bytes and control characters
        $content = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $content);

        // JS/CSS Injection patterns
        $content = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi', '', $content);
        $content = preg_replace('/<style\b[^<]*(?:(?!<\/style>)<[^<]*)*<\/style>/mi', '', $content);
        $content = preg_replace('/javascript:/i', '', $content);
        $content = preg_replace('/on\w+\s*=/i', '', $content);
        $content = preg_replace('/vbscript:/i', '', $content);
        $content = preg_replace('/data:/i', '', $content);

        // SQL injection is handled by parameter binding; content is not rewritten here

        // Safe tags
        $allowedTags = is_array($allowed) ? implode('', $allowed) : $allowed;
        $content = strip_tags($content, $allowedTags);
        $content = self::attributes($content);

        // Limit to $limit plain-text characters
        if ( $limit > 0 && mb_strlen(strip_tags($content)) > $limit ) {
            $content = mb_substr($content, 0, $limit);
        }

        return $content;
    }

    /**
     * Keep only safe attributes on allowed tags.
     */
    private static function attributes(string $content) : string
    {
        if ( !str_contains($content, '<') ) {
            return $content;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div>' . $content . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementsByTagName('div')->item(0);
        if ( !$loaded || !$root ) {
            return strip_tags($content);
        }

        foreach ((new \DOMXPath($document))->query('.//*', $root) as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->nodeName);
                $keep = $name === 'class'
                    || ($element->nodeName === 'a' && in_array($name, ['title', 'target', 'rel'], true))
                    || ($element->nodeName === 'a' && $name === 'href' && self::isSafeUrl($attribute->nodeValue));

                if ( !$keep ) {
                    $element->removeAttribute($attribute->nodeName);
                }
            }

            if ( $element->nodeName === 'a' && $element->getAttribute('target') === '_blank' ) {
                $element->setAttribute('rel', 'noopener noreferrer');
            }
        }

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }

    /**
     * Allow relative URLs and http(s), mailto and tel schemes only.
     */
    private static function isSafeUrl(string $url) : bool
    {
        $url = preg_replace('/[\t\n\r]+/', '', trim($url, "\x00..\x20"));
        $colon = strpos($url, ':');

        if ( $colon === false ) {
            return true;
        }

        $delimiter = strcspn($url, '/?#');
        if ( $delimiter < $colon ) {
            return true;
        }

        return in_array(strtolower(substr($url, 0, $colon)), ['http', 'https', 'mailto', 'tel'], true);
    }

    /**
     * @inheritdoc
     */
    public static function email(string $email) : string
    {
        // Trim whitespace
        $email = trim($email);

        // Return empty string if email is empty
        if ( empty($email) ) {
            return '';
        }

        // Sanitize and validate email
        $sanitized = filter_var($email, FILTER_SANITIZE_EMAIL);

        // Validate the sanitized email
        if ( filter_var($sanitized, FILTER_VALIDATE_EMAIL) ) {
            return strtolower($sanitized);
        }

        // Return empty string if email is not valid
        return '';
    }

    /**
     * @inheritdoc
     */
    public static function date(mixed $date, string $format = 'd/m/Y H:i:s') : string
    {
        if ( $date instanceof DateTimeInterface ) {
            $date = $date->format($format);
        }

        return (string)$date;
    }

    /**
     * @inheritdoc
     */
    public static function utf8(string $text) : string
    {
        if ( empty($text) ) {
            return '';
        }

        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = iconv('UTF-8', 'UTF-8//IGNORE', $text);

        return $text;
    }
}
