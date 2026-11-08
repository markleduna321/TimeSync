<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CompanyDocumentContentService
{
    private const CHILDREN = [
        'doc' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'horizontalRule', 'table', 'image'],
        'paragraph' => ['text', 'hardBreak'],
        'heading' => ['text', 'hardBreak'],
        'bulletList' => ['listItem'],
        'orderedList' => ['listItem'],
        'listItem' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'codeBlock'],
        'blockquote' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'codeBlock'],
        'codeBlock' => ['text'],
        'table' => ['tableRow'],
        'tableRow' => ['tableCell', 'tableHeader'],
        'tableCell' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'image'],
        'tableHeader' => ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'image'],
        'text' => [], 'hardBreak' => [], 'horizontalRule' => [], 'image' => [],
    ];

    public const FONTS = ['Arial', 'Calibri', 'Georgia', 'Times New Roman'];

    public const SIZES = ['10pt', '11pt', '12pt', '14pt', '16pt', '18pt', '24pt', '32pt'];

    public function validate(array $content): void
    {
        if (($content['type'] ?? null) !== 'doc' || strlen(json_encode($content, JSON_THROW_ON_ERROR)) > 2_800_000) {
            $this->invalid('Document content must be a valid document smaller than 2.8 MB.');
        }
        $count = 0;
        $this->validateNode($content, 0, $count);
    }

    private function validateNode(array $node, int $depth, int &$count): void
    {
        $type = $node['type'] ?? '';
        if (! is_string($type) || ! array_key_exists($type, self::CHILDREN) || $depth > 20 || ++$count > 10000) {
            $this->invalid('Unsupported or excessively complex document content.');
        }
        if ($type === 'text' && (! isset($node['text']) || ! is_string($node['text']))) {
            $this->invalid('Document text must be a string.');
        }
        $attrs = $node['attrs'] ?? [];
        if (! is_array($attrs)) {
            $this->invalid('Invalid document formatting.');
        }
        if (isset($attrs['textAlign']) && ! in_array($attrs['textAlign'], ['left', 'center', 'right', 'justify'], true)) {
            $this->invalid('Invalid text alignment.');
        }
        if ($type === 'heading' && ! in_array($attrs['level'] ?? 1, [1, 2, 3, 4, 5, 6], true)) {
            $this->invalid('Invalid heading level.');
        }
        if ($type === 'orderedList' && (! is_int($attrs['start'] ?? 1) || ($attrs['start'] ?? 1) < 1 || ($attrs['start'] ?? 1) > 10000)) {
            $this->invalid('Invalid list start.');
        }
        if (in_array($type, ['tableCell', 'tableHeader'], true)) {
            foreach (['colspan', 'rowspan'] as $span) {
                if (! is_int($attrs[$span] ?? 1) || ($attrs[$span] ?? 1) < 1 || ($attrs[$span] ?? 1) > 20) {
                    $this->invalid('Invalid table cell size.');
                }
            }
            if (isset($attrs['colwidth']) && (! is_array($attrs['colwidth']) || count($attrs['colwidth']) > 20)) {
                $this->invalid('Invalid table column width.');
            }
            foreach ($attrs['colwidth'] ?? [] as $width) {
                if (! is_int($width) || $width < 1 || $width > 2000) {
                    $this->invalid('Invalid table column width.');
                }
            }
        }
        if ($type === 'image') {
            $src = $attrs['src'] ?? '';
            if (! is_string($src) || strlen($src) > 700000 || ! preg_match('/^data:image\/(png|jpeg);base64,([A-Za-z0-9+\/=]+)$/D', $src, $matches)) {
                $this->invalid('Images must be embedded PNG/JPEG files smaller than 500 KB.');
            }
            $bytes = base64_decode($matches[2], true);
            $image = $bytes === false ? false : @getimagesizefromstring($bytes);
            if (! $image || $image['mime'] !== 'image/'.$matches[1] || $image[0] > 4000 || $image[1] > 4000) {
                $this->invalid('Invalid image, or image dimensions exceed 4000 pixels.');
            }
            foreach (['alt', 'title'] as $label) {
                if (isset($attrs[$label]) && (! is_string($attrs[$label]) || strlen($attrs[$label]) > 500)) {
                    $this->invalid('Invalid image label.');
                }
            }
        }
        $marks = $node['marks'] ?? [];
        if (! is_array($marks) || count($marks) > 10) {
            $this->invalid('Invalid text formatting.');
        }
        foreach ($marks as $mark) {
            if (! is_array($mark) || ! in_array($mark['type'] ?? '', ['bold', 'italic', 'underline', 'strike', 'code', 'textStyle', 'highlight'], true)) {
                $this->invalid('Unsupported text formatting.');
            }
            $format = $mark['attrs'] ?? [];
            if (! is_array($format)) {
                $this->invalid('Invalid text formatting attributes.');
            }
            foreach (['color', 'backgroundColor'] as $color) {
                if (isset($format[$color]) && (! is_string($format[$color]) || ! preg_match('/^#[a-fA-F0-9]{6}$/D', $format[$color]))) {
                    $this->invalid('Use six-digit hexadecimal colors.');
                }
            }
            if (isset($format['fontFamily']) && ! in_array($format['fontFamily'], self::FONTS, true)) {
                $this->invalid('Unsupported font family.');
            }
            if (isset($format['fontSize']) && ! in_array($format['fontSize'], self::SIZES, true)) {
                $this->invalid('Unsupported font size.');
            }
        }
        $children = $node['content'] ?? [];
        if (! is_array($children)) {
            $this->invalid('Invalid document structure.');
        }
        if (in_array($type, ['doc', 'table', 'tableRow', 'tableCell', 'tableHeader', 'listItem', 'orderedList', 'bulletList'], true) && ! $children) {
            $this->invalid('Document containers cannot be empty.');
        }
        foreach ($children as $child) {
            if (! is_array($child) || ! in_array($child['type'] ?? '', self::CHILDREN[$type], true)) {
                $this->invalid('Invalid document nesting.');
            }
            $this->validateNode($child, $depth + 1, $count);
        }
    }

    public function hasText(array $node): bool
    {
        if (($node['type'] ?? '') === 'text' && trim($node['text'] ?? '') !== '') {
            return true;
        }
        foreach ($node['content'] ?? [] as $child) {
            if ($this->hasText($child)) {
                return true;
            }
        }

        return false;
    }

    public function render(array $node): string
    {
        $type = $node['type'];
        $attrs = $node['attrs'] ?? [];
        if ($type === 'text') {
            $text = e($node['text']);
            foreach ($node['marks'] ?? [] as $mark) {
                $format = $mark['attrs'] ?? [];
                $tag = ['bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strike' => 's', 'code' => 'code'][$mark['type']] ?? 'span';
                $style = '';
                if ($mark['type'] === 'textStyle') {
                    $style = (isset($format['fontFamily']) ? 'font-family:'.$format['fontFamily'].';' : '')
                        .(isset($format['fontSize']) ? 'font-size:'.$format['fontSize'].';' : '')
                        .(isset($format['color']) ? 'color:'.$format['color'].';' : '');
                } elseif ($mark['type'] === 'highlight') {
                    $style = 'background-color:'.($format['color'] ?? '#ffff00').';';
                }
                $text = '<'.$tag.($style ? ' style="'.e($style).'"' : '').'>'.$text.'</'.$tag.'>';
            }

            return $text;
        }
        if ($type === 'image') {
            return '<img src="'.e($attrs['src']).'" alt="'.e($attrs['alt'] ?? '').'" style="max-width:100%;height:auto">';
        }
        $html = implode('', array_map(fn ($child) => $this->render($child), $node['content'] ?? []));
        if ($type === 'doc') {
            return $html;
        }
        $tag = [
            'paragraph' => 'p', 'bulletList' => 'ul', 'orderedList' => 'ol', 'listItem' => 'li',
            'blockquote' => 'blockquote', 'codeBlock' => 'pre', 'table' => 'table',
            'tableRow' => 'tr', 'tableCell' => 'td', 'tableHeader' => 'th',
            'hardBreak' => 'br', 'horizontalRule' => 'hr',
        ][$type] ?? 'h'.($attrs['level'] ?? 1);
        $attributes = isset($attrs['textAlign']) ? ' style="text-align:'.e($attrs['textAlign']).'"' : '';
        if ($type === 'orderedList') {
            $attributes .= ' start="'.($attrs['start'] ?? 1).'"';
        }
        if (in_array($type, ['tableCell', 'tableHeader'], true)) {
            $attributes .= ' colspan="'.($attrs['colspan'] ?? 1).'" rowspan="'.($attrs['rowspan'] ?? 1).'"';
        }
        if (in_array($tag, ['br', 'hr'], true)) {
            return '<'.$tag.'>';
        }

        return '<'.$tag.$attributes.'>'.$html.'</'.$tag.'>';
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['content' => $message]);
    }
}
