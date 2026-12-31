<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;

final class DecorationSvg
{
    /** Keep the designer's artboard and artwork intact, including the calligraphic name. */
    public static function withoutOrderLabels(string $source): ?string
    {
        $document = new DOMDocument();
        if (trim($source) === '' || ! $document->loadXML($source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }

        $root = $document->documentElement;
        if ($root->localName !== 'svg' || ! in_array($root->namespaceURI, [null, 'http://www.w3.org/2000/svg'], true)) {
            return null;
        }

        $xpath = new DOMXPath($document);
        // Outlined labels may be grouped (Site-SVG-1009) or individual paths (site-1009-0).
        foreach ($xpath->query('//*[@id and (local-name()="g" or local-name()="path")]') as $element) {
            $pattern = $element->localName === 'g' ? '/^Site-SVG-\d+$/i' : '/^site-\d+-\d+$/i';
            if (preg_match($pattern, $element->getAttribute('id'))) {
                $element->parentNode->removeChild($element);
            }
        }

        // The editable version of book-final-design-temp2 has five fixed positions.
        // Match the complete strip so other rotated text in the design survives.
        foreach ($xpath->query('//*[local-name()="g" and *[@class="vertical-text"]]') as $group) {
            $labels = $xpath->query('./*[local-name()="text" and @class="vertical-text"]', $group);
            $positions = [200, 450, 650, 850, 1050];
            if ($labels->length !== count($positions)) {
                continue;
            }
            foreach ($labels as $index => $label) {
                $transform = preg_replace('/[\s,]+/', ' ', trim($label->getAttribute('transform')));
                if ($transform !== "translate(0 {$positions[$index]}) rotate(-90)") {
                    continue 2;
                }
            }
            foreach ($labels as $label) {
                $group->removeChild($label);
            }
        }

        $art = $xpath->query('//*[not(ancestor::*[local-name()="defs"]) and
            (local-name()="path" or local-name()="text" or local-name()="image" or local-name()="use"
            or local-name()="rect" or local-name()="circle" or local-name()="ellipse" or local-name()="line"
            or local-name()="polyline" or local-name()="polygon")]');

        if (! $art->length) {
            return null;
        }

        // Illustrator can reference entities declared outside the root element.
        if ($document->doctype?->entities->length) {
            $document->encoding = 'UTF-8';

            return $document->saveXML();
        }

        return $document->saveXML($root);
    }
}
