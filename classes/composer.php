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

namespace tiny_elements;

use tiny_elements\local\utils;

/**
 * Lets other plugins use components in texts that are created without the editor.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class composer {
    /**
     * All categories, components, flavors and variants, as in the dialogue of the editor.
     *
     * @param bool $isstudent Leave out components and flavors that are hidden for students.
     * @return array The elements data, see {@see external\get_elements_data::execute_returns()}.
     */
    public function get_elements_data(bool $isstudent): array {
        return utils::get_elements_data($isstudent);
    }

    /**
     * Insert content into a component.
     *
     * The same placeholders are replaced as in the editor. Whether a component suits the content, is up to the caller.
     *
     * @param string $componentname Name of the component.
     * @param string $content Block HTML, e.g. paragraphs or lists. It is cleaned, the code of the component is not.
     * @param string $flavorname Name of a flavor of the component, empty for none.
     * @param string[] $variantnames Names of variants of the component.
     * @return string The HTML.
     */
    public function compose(
        string $componentname,
        string $content,
        string $flavorname = '',
        array $variantnames = []
    ): string {
        global $DB;
        $component = $DB->get_record('tiny_elements_component', ['name' => $componentname], '*', MUST_EXIST);
        if (!str_contains($component->code, '{{PLACEHOLDER}}')) {
            throw new \coding_exception("The component $componentname has no placeholder for content.");
        }
        $variantclasses = [];
        $variantshtml = '';
        foreach ($variantnames as $variantname) {
            $variant = $DB->get_record('tiny_elements_variant', ['name' => $variantname], '*', MUST_EXIST);
            $variantclasses[] = ($variant->c4lcompatibility ? 'c4l-' : 'elements-') . $variant->name . '-variant';
            $variantshtml .= $variant->content;
        }

        // Paragraphs must not be nested.
        $code = str_replace('<p>{{PLACEHOLDER}}</p>', '{{PLACEHOLDER}}', $component->code);
        $code = str_replace('{{VARIANTSHTML}}', $variantshtml, $code);
        $strings = get_string_manager();
        $code = preg_replace_callback(
            '/{{#([^}]*)}}/',
            // Components are data: imported ones may use strings this plugin does not have, mostly to name themselves.
            fn(array $match): string => s(match (true) {
                $strings->string_exists($match[1], 'tiny_elements') => get_string($match[1], 'tiny_elements'),
                $match[1] === $component->name => utils::filter_string($component->displayname),
                default => $match[1],
            }),
            utils::replace_pluginfile_urls($code, true)
        );
        return strtr($code, [
            '{{CATEGORY}}' => 'elements-' . $component->categoryname,
            '{{COMPONENT}}' => 'elements-' . $component->name,
            '{{FLAVOR}}' => $flavorname === '' ? '' : 'elements-' . clean_param($flavorname, PARAM_ALPHANUMEXT) . '-flavor',
            '{{VARIANTS}}' => implode(' ', $variantclasses),
            '{{@ID}}' => 'R' . random_string(8),
            // Some components are flex boxes: without the div every paragraph would become a column.
            '{{PLACEHOLDER}}' => \html_writer::div(clean_text($content, FORMAT_HTML)),
        ]);
    }
}
