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

/**
 * Why a component cannot be filled with content by {@see composer}.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
enum obstacle: string {
    // The template has no placeholder for content.
    case noslot = 'noslot';

    // The template has several placeholders, so it is not clear where the content belongs.
    case multipleslots = 'multipleslots';

    // The placeholder is at a position that cannot hold text, e.g. in an attribute or directly in a table.
    case unsupportedslot = 'unsupportedslot';

    // The template contains sample text that authors have to replace.
    case sampletext = 'sampletext';

    // The template contains an image authors have to choose.
    case emptyimage = 'emptyimage';

    // The component needs JavaScript.
    case javascript = 'javascript';

    // The component loses parts of its structure when Moodle cleans the HTML.
    case cleaning = 'cleaning';

    /**
     * Explanation in the current language.
     *
     * @return string The explanation.
     */
    public function get_description(): string {
        return get_string('obstacle_' . $this->value, 'tiny_elements');
    }
}
