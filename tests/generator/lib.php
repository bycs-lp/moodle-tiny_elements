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

/**
 * Data generator of tiny_elements.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tiny_elements_generator extends component_generator_base {
    /**
     * Create a category, if it does not exist yet, and a component in it.
     *
     * @param array $record Fields of the component; flavors and variants are lists of names.
     * @return int Id of the component.
     */
    public function create_component(array $record): int {
        global $DB;
        $manager = new \tiny_elements\manager();
        $record += ['categoryname' => 'cat', 'displayname' => $record['name'], 'css' => '', 'js' => '', 'iconurl' => '',
            'code' => '<div class="{{COMPONENT}}">{{PLACEHOLDER}}</div>', 'flavors' => [], 'variants' => [],
            'hideforstudents' => 0, 'displayorder' => 0];
        if (!$DB->record_exists('tiny_elements_compcat', ['name' => $record['categoryname']])) {
            $manager->add_compcat((object) ['name' => $record['categoryname'], 'displayname' => $record['categoryname'],
                'css' => '', 'displayorder' => 0, 'compcatfiles' => file_get_unused_draft_itemid()]);
        }
        return $manager->add_component((object) $record);
    }

    /**
     * Create a flavor.
     *
     * @param array $record Fields of the flavor.
     * @return int Id of the flavor.
     */
    public function create_flavor(array $record): int {
        return (new \tiny_elements\manager())->add_flavor((object) ($record + ['displayname' => $record['name'],
            'categoryname' => 'cat', 'css' => '', 'content' => '', 'hideforstudents' => 0, 'displayorder' => 0]));
    }

    /**
     * Create a variant.
     *
     * @param array $record Fields of the variant.
     * @return int Id of the variant.
     */
    public function create_variant(array $record): int {
        return (new \tiny_elements\manager())->add_variant((object) ($record + ['displayname' => $record['name'],
            'categoryname' => 'cat', 'css' => '', 'content' => '', 'iconurl' => '', 'c4lcompatibility' => 0]));
    }
}
