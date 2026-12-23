<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tiny_elements\local;

use DOMElement;
use DOMNode;
use DOMText;
use tiny_elements\exception\composition_exception;
use tiny_elements\obstacle;

/**
 * HTML template of a component that is filled with content.
 *
 * The same placeholders are replaced as in the dialogue of the editor. The content is inserted into the parsed template, so
 * that the result is valid HTML also for lists or several paragraphs.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class component_template {
    /** @var string Placeholder of the content. */
    protected const SLOT = '{{PLACEHOLDER}}';

    /** @var string[] Elements that may only contain text and inline elements. */
    protected const PHRASING_PARENTS = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'a', 'em', 'strong', 'b', 'i', 'u', 's',
        'small', 'sub', 'sup', 'mark', 'cite', 'code', 'q', 'label', 'pre',
        'abbr', 'del', 'dfn', 'ins', 'kbd', 'samp', 'time', 'var'];

    /** @var string[] Elements that may contain text and blocks. */
    protected const FLOW_PARENTS = ['body', 'div', 'li', 'td', 'th', 'dd', 'blockquote', 'figcaption', 'section', 'article',
        'aside'];

    /** @var string[] Inline elements. */
    protected const PHRASING = ['a', 'abbr', 'b', 'br', 'cite', 'code', 'del', 'dfn', 'em', 'i', 'img', 'ins', 'kbd', 'mark', 'q',
        's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var'];

    /**
     * Constructor.
     *
     * @param string $code The HTML code with placeholders.
     * @param string $component Name of the component.
     * @param string $category Name of the category.
     * @param string $flavor Name of the flavor, empty for none.
     * @param array[] $variants Definitions of the variants with class and content.
     */
    public function __construct(
        /** @var string The HTML code with placeholders. */
        protected readonly string $code,
        /** @var string Name of the component. */
        protected readonly string $component,
        /** @var string Name of the category. */
        protected readonly string $category,
        /** @var string Name of the flavor, empty for none. */
        protected readonly string $flavor = '',
        /** @var array[] Definitions of the variants with class and content. */
        protected readonly array $variants = [],
    ) {
    }

    /**
     * Why the template cannot be filled.
     *
     * @return ?obstacle The obstacle, null if it can be filled.
     */
    public function get_obstacle(): ?obstacle {
        $code = $this->get_code();
        $slots = substr_count($code, self::SLOT);
        $root = self::parse($code);
        $has = fn(string $query): bool => (new \DOMXPath($root->ownerDocument))->query($query, $root)->length > 0;
        $obstacle = match (true) {
            $has('.//script | .//@*[starts-with(name(), "on")]') => obstacle::javascript,
            $slots === 0 => obstacle::noslot,
            $slots > 1 => obstacle::multipleslots,
            (bool) preg_match('~lorem ipsum|dolor sit amet|curabitur|phasellus~i', $root->textContent) => obstacle::sampletext,
            $has('.//img[not(normalize-space(@src))]') => obstacle::emptyimage,
            default => null,
        };
        if ($obstacle) {
            return $obstacle;
        }
        try {
            $composed = $this->insert('Text');
        } catch (composition_exception $e) {
            return obstacle::unsupportedslot;
        }
        $before = $this->get_structure(self::parse($composed));
        $after = $this->get_structure(self::parse($this->clean($composed)));
        // Cleaning may add something, e.g. an empty alternative text, but must not remove anything.
        return array_diff($before, $after) ? obstacle::cleaning : null;
    }

    /**
     * Fill the template.
     *
     * @param string $content The content as HTML.
     * @return string Cleaned HTML.
     * @throws composition_exception If the content does not fit into the position of the placeholder.
     */
    public function fill(string $content): string {
        // Ids are only allowed in the template: those of the content could collide with others on the page.
        return $this->clean($this->insert(clean_text($content, FORMAT_HTML)));
    }

    /**
     * Insert the content into the template.
     *
     * @param string $content The content as HTML.
     * @return string The HTML, not cleaned yet.
     */
    protected function insert(string $content): string {
        $marker = 'ELEMENTSSLOT' . random_string(20);
        $root = self::parse($this->resolve($marker));
        $slot = $this->find_slot($root, $marker);
        $parent = $slot->parentNode;
        // Text next to the placeholder stays where it is.
        [$before, $after] = explode($marker, $slot->nodeValue, 2);
        $document = $root->ownerDocument;
        $slot->nodeValue = $before;
        $rest = $parent->insertBefore($document->createTextNode($after), $slot->nextSibling);

        $source = $this->unwrap_paragraph(self::parse($content));
        $nodes = array_map(
            fn(DOMNode $node): DOMNode => $document->importNode($node, true),
            iterator_to_array($source->childNodes, false)
        );
        $path = new \DOMXPath($document);
        if ($source->getElementsByTagName('a')->length && $path->query('ancestor-or-self::a', $parent)->length) {
            throw new composition_exception('error_contentdoesnotfit', $this->component);
        }
        if ($this->is_phrasing($source)) {
            if ($parent->nodeName === 'div' && count($nodes) > 1) {
                // Text with e.g. bold words stays together in a flexible box, where every child is an own column.
                $wrapper = $document->createElement('span');
                array_walk($nodes, fn(DOMNode $node) => $wrapper->appendChild($node));
                $nodes = [$wrapper];
            }
        } else if (in_array($parent->nodeName, self::PHRASING_PARENTS, true)) {
            $replaceable = $parent->nodeName === 'p' && !$parent->hasAttributes() && trim($parent->textContent) === ''
                && !$parent->getElementsByTagName('*')->length;
            if (!$replaceable) {
                throw new composition_exception('error_contentdoesnotfit', $this->component);
            }
            // Lists or several paragraphs take the place of the paragraph of the template.
            array_walk($nodes, fn(DOMNode $node) => $parent->parentNode->insertBefore($node, $parent));
            $parent->remove();
            return self::to_html($root);
        }
        array_walk($nodes, fn(DOMNode $node) => $parent->insertBefore($node, $rest));
        return self::to_html($root);
    }

    /**
     * The HTML code including the content of the variants.
     *
     * @return string The HTML code with the other placeholders.
     */
    protected function get_code(): string {
        return str_replace('{{VARIANTSHTML}}', implode('', array_column($this->variants, 'content')), $this->code);
    }

    /**
     * Replace all placeholders of the template.
     *
     * @param string $marker Marker for the position of the content.
     * @return string The HTML with the marker.
     */
    protected function resolve(string $marker): string {
        $code = utils::replace_pluginfile_urls($this->get_code(), true);
        $tokens = [
            self::SLOT => $marker,
            '{{COMPONENT}}' => 'elements-' . $this->component,
            '{{CATEGORY}}' => 'elements-' . $this->category,
            '{{FLAVOR}}' => $this->flavor === '' ? '' : 'elements-' . $this->flavor . '-flavor',
            '{{VARIANTS}}' => implode(' ', array_column($this->variants, 'class')),
            '{{@ID}}' => 'R' . random_string(8),
        ];
        // Unknown language strings are left out, as they would be visible for learners.
        return preg_replace_callback(
            '~{{#([^}]*)}}~',
            fn(array $match): string => get_string_manager()->string_exists($match[1], 'tiny_elements')
                ? s(get_string($match[1], 'tiny_elements')) : '',
            strtr($code, $tokens)
        );
    }

    /**
     * Find the text node with the marker.
     *
     * @param DOMElement $root The parsed template.
     * @param string $marker The marker.
     * @return DOMText The text node.
     * @throws composition_exception If the marker is not at a position that can hold text.
     */
    protected function find_slot(DOMElement $root, string $marker): DOMText {
        $nodes = (new \DOMXPath($root->ownerDocument))->query('.//text()[contains(., "' . $marker . '")]', $root);
        $slot = $nodes->length === 1 ? $nodes->item(0) : null;
        $parents = array_merge(self::PHRASING_PARENTS, self::FLOW_PARENTS);
        if (!$slot || substr_count($slot->nodeValue, $marker) !== 1 || !in_array($slot->parentNode->nodeName, $parents, true)) {
            throw new composition_exception('error_contentdoesnotfit', $this->component);
        }
        return $slot;
    }

    /**
     * The content of a single paragraph without attributes, otherwise the content itself.
     *
     * @param DOMElement $root The parsed content.
     * @return DOMElement The element with the nodes to insert.
     */
    protected function unwrap_paragraph(DOMElement $root): DOMElement {
        $nodes = array_values(array_filter(
            iterator_to_array($root->childNodes, false),
            fn(DOMNode $node): bool => !$node instanceof DOMText || trim($node->nodeValue) !== ''
        ));
        $single = count($nodes) === 1 && $nodes[0]->nodeName === 'p' && !$nodes[0]->hasAttributes();
        return $single ? $nodes[0] : $root;
    }

    /**
     * Whether an element only contains text and inline elements.
     *
     * @param DOMElement $root The element.
     * @return bool True without block elements.
     */
    protected function is_phrasing(DOMElement $root): bool {
        foreach ($root->getElementsByTagName('*') as $element) {
            if (!in_array($element->nodeName, self::PHRASING, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * What look and function rely on: the elements with their position, attributes and inline styles.
     *
     * Values are only compared where cleaning does not write them in another way.
     *
     * @param DOMElement $root The parsed HTML.
     * @return string[] One entry per element, attribute and property of an inline style.
     */
    protected function get_structure(DOMElement $root): array {
        $structure = [];
        foreach ($root->getElementsByTagName('*') as $element) {
            $path = $element->getNodePath();
            $structure[] = $path;
            foreach ($element->attributes as $attribute) {
                $entry = $path . '@' . $attribute->name;
                if (in_array($attribute->name, ['class', 'id'], true) || str_starts_with($attribute->name, 'data-')) {
                    $structure[] = $entry . '=' . trim(preg_replace('~\s+~', ' ', $attribute->value));
                } else if ($attribute->name === 'style') {
                    preg_match_all('~(?:^|;)\s*([\w-]+)\s*:~', $attribute->value, $properties);
                    foreach ($properties[1] as $property) {
                        $structure[] = $entry . '=' . strtolower($property);
                    }
                } else if (trim($attribute->value) !== '') {
                    $structure[] = $entry;
                }
            }
        }
        sort($structure);
        return $structure;
    }

    /**
     * Clean HTML the same way as texts of users.
     *
     * @param string $html The HTML.
     * @return string Cleaned HTML.
     */
    protected function clean(string $html): string {
        return clean_text($html, FORMAT_HTML, ['allowid' => true]);
    }

    /**
     * Parse HTML without loading anything.
     *
     * @param string $html The HTML.
     * @return DOMElement The body.
     */
    protected static function parse(string $html): DOMElement {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>',
            LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $document->getElementsByTagName('body')->item(0);
    }

    /**
     * HTML of the children of an element.
     *
     * @param DOMElement $root The element.
     * @return string The HTML.
     */
    protected static function to_html(DOMElement $root): string {
        return implode('', array_map(
            fn(DOMNode $node): string => $root->ownerDocument->saveHTML($node),
            iterator_to_array($root->childNodes, false)
        ));
    }
}
