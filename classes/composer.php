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

use tiny_elements\exception\composition_exception;

/**
 * Fills components with content, for plugins that create texts without an editor.
 *
 * Example:
 *
 *     $composer = \core\di::get(\tiny_elements\composer::class);
 *     $html = $composer->compose('sketchpals-tip', '<p>Draw a picture first.</p>', audience::students);
 *
 * Show the result like any other text with format_text(). The styles of the components are loaded on every page.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class composer {
    /**
     * Constructor.
     *
     * @param catalog $catalog The catalogue.
     */
    public function __construct(
        /** @var catalog The catalogue. */
        private readonly catalog $catalog,
    ) {
    }

    /**
     * Fill a component with content.
     *
     * Template and content are cleaned together with clean_text(), so the content may come from an untrusted source.
     * Template placeholders in the content are not replaced.
     *
     * @param string $name Name of the component; it has to be fillable, see {@see component::is_fillable()}.
     * @param string $content The content as HTML.
     * @param audience $audience The audience.
     * @param string $flavor Name of a flavor of the component, empty for none.
     * @param string[] $variants Names of variants of the component.
     * @return string Cleaned HTML.
     * @throws composition_exception If component, flavor or variant are not available or the content does not fit.
     */
    public function compose(
        string $name,
        string $content,
        audience $audience,
        string $flavor = '',
        array $variants = []
    ): string {
        $component = $this->catalog->get_component($name, $audience)
            ?? throw new composition_exception('error_unknowncomponent', $name);
        $this->require_fillable($name, $component->obstacle);
        if ($flavor !== '' && !isset($component->flavors[$flavor])) {
            throw new composition_exception('error_unknownflavor', ['component' => $name, 'name' => $flavor]);
        }
        $variants = array_values(array_unique($variants));
        foreach ($variants as $variant) {
            if (!isset($component->variants[$variant])) {
                throw new composition_exception('error_unknownvariant', ['component' => $name, 'name' => $variant]);
            }
        }
        $template = $this->catalog->get_template($component, $flavor, $variants);
        if ($variants) {
            // Variants can add HTML of their own.
            $this->require_fillable($name, $template->get_obstacle());
        }
        return $template->fill($content);
    }

    /**
     * Reject a component that cannot be filled.
     *
     * @param string $name Name of the component.
     * @param ?obstacle $obstacle The obstacle, null if there is none.
     * @throws composition_exception If there is an obstacle.
     */
    private function require_fillable(string $name, ?obstacle $obstacle): void {
        if ($obstacle) {
            throw new composition_exception(
                'error_notfillable',
                ['component' => $name, 'reason' => $obstacle->get_description()]
            );
        }
    }
}
