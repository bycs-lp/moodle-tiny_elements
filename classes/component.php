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
 * A component of the catalogue, see {@see catalog}.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class component {
    /**
     * Constructor.
     *
     * @param string $name Unique name.
     * @param string $displayname Name for users in the current language.
     * @param string $category Name of the category.
     * @param array<string, string> $flavors Display names of the possible flavors by name.
     * @param array<string, string> $variants Display names of the possible variants by name.
     * @param ?obstacle $obstacle Why the component cannot be filled by {@see composer}, null if it can.
     */
    public function __construct(
        /** @var string Unique name. */
        public readonly string $name,
        /** @var string Name for users in the current language. */
        public readonly string $displayname,
        /** @var string Name of the category. */
        public readonly string $category,
        /** @var array<string, string> Display names of the possible flavors by name. */
        public readonly array $flavors,
        /** @var array<string, string> Display names of the possible variants by name. */
        public readonly array $variants,
        /** @var ?obstacle Why the component cannot be filled, null if it can. */
        public readonly ?obstacle $obstacle,
    ) {
    }

    /**
     * Whether {@see composer} can fill the component with content.
     *
     * @return bool True if it can be filled.
     */
    public function is_fillable(): bool {
        return $this->obstacle === null;
    }
}
