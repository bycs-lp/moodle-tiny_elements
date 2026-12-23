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

use tiny_elements\local\component_template;
use tiny_elements\local\constants;
use tiny_elements\local\utils;

/**
 * Read access to categories, components, flavors and variants for other plugins.
 *
 * The audience is given by the caller instead of being derived from the current user, so the catalogue also works in tasks.
 * The caller has to check whether the current user may use it. Get the service with \core\di::get(catalog::class).
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog {
    /** @var string Key of the definitions in the cache. */
    protected const CACHE_KEY = 'definitions';

    /**
     * Whether the plugin is enabled. Otherwise its styles are not loaded, and the catalogue is empty.
     *
     * @return bool True if enabled.
     */
    public function is_enabled(): bool {
        return in_array('elements', \core_plugin_manager::instance()->get_enabled_plugins('tiny') ?: []);
    }

    /**
     * Identifies the state of the catalogue: changes whenever a category, component, flavor or variant is changed, including
     * their CSS and JavaScript, and when the plugin is enabled or disabled.
     *
     * @return string The revision.
     */
    public function get_revision(): string {
        return $this->is_enabled() ? $this->get_definitions()['revision'] : 'disabled';
    }

    /**
     * Categories with at least one component for the audience, in display order.
     *
     * @param audience $audience The audience.
     * @return array<string, string> Display names by name.
     */
    public function get_categories(audience $audience): array {
        $used = array_column($this->get_visible('components', $audience), 'category', 'category');
        return $this->get_displaynames(array_intersect_key($this->get_definitions()['categories'], $used));
    }

    /**
     * Components in display order.
     *
     * @param audience $audience The audience.
     * @param string $category Only components of this category, empty for all.
     * @return array<string, component> Components by name.
     */
    public function get_components(audience $audience, string $category = ''): array {
        $components = [];
        foreach ($this->get_visible('components', $audience) as $name => $definition) {
            if ($category === '' || $definition['category'] === $category) {
                $components[$name] = $this->create_component($name, $definition, $audience);
            }
        }
        return $components;
    }

    /**
     * One component.
     *
     * @param string $name The name.
     * @param audience $audience The audience.
     * @return ?component The component, null if it does not exist or is hidden for the audience.
     */
    public function get_component(string $name, audience $audience): ?component {
        $definition = $this->get_visible('components', $audience)[$name] ?? null;
        return $definition ? $this->create_component($name, $definition, $audience) : null;
    }

    /**
     * Template of a component with the chosen flavor and variants. Only for {@see composer}, other plugins use that class.
     *
     * @param component $component The component.
     * @param string $flavor The flavor, empty for none.
     * @param string[] $variants The variants.
     * @return component_template The template.
     */
    public function get_template(component $component, string $flavor, array $variants): component_template {
        $definitions = $this->get_definitions();
        return new component_template(
            $definitions['components'][$component->name]['code'],
            $component->name,
            $component->category,
            $flavor,
            array_map(fn(string $variant): array => $definitions['variants'][$variant], $variants),
        );
    }

    /**
     * Create the object for a component.
     *
     * @param string $name The name.
     * @param array $definition The definition.
     * @param audience $audience The audience.
     * @return component The component.
     */
    protected function create_component(string $name, array $definition, audience $audience): component {
        $flavors = array_intersect_key($this->get_visible('flavors', $audience), array_flip($definition['flavors']));
        $variants = array_intersect_key($this->get_definitions()['variants'], array_flip($definition['variants']));
        return new component(
            $name,
            utils::filter_string($definition['displayname']),
            $definition['category'],
            $this->get_displaynames($flavors),
            $this->get_displaynames($variants),
            $definition['obstacle'] === null ? null : obstacle::from($definition['obstacle']),
        );
    }

    /**
     * Definitions of a kind the audience may see.
     *
     * @param string $kind components or flavors.
     * @param audience $audience The audience.
     * @return array<string, array> Definitions by name, empty if the plugin is disabled.
     */
    protected function get_visible(string $kind, audience $audience): array {
        if (!$this->is_enabled()) {
            return [];
        }
        return array_filter(
            $this->get_definitions()[$kind],
            fn(array $definition): bool => $audience === audience::teachers || !$definition['hidden']
        );
    }

    /**
     * Display names in the current language.
     *
     * @param array<string, array> $definitions Definitions by name.
     * @return array<string, string> Display names by name.
     */
    protected function get_displaynames(array $definitions): array {
        return array_map(fn(array $definition): string => utils::filter_string($definition['displayname']), $definitions);
    }

    /**
     * All definitions, from the cache.
     *
     * @return array{categories: array, components: array, flavors: array, variants: array, token: string, revision: string}
     *     Definitions by name, the token of the last change and the revision.
     */
    protected function get_definitions(): array {
        $cache = \cache::make('tiny_elements', constants::CATALOG_CACHE_AREA);
        // Read before the data: definitions loaded during a change are stored with the old token and not used afterwards.
        $token = (string) get_config('tiny_elements', constants::CATALOG_TOKEN);
        $definitions = $cache->get(self::CACHE_KEY);
        if ($definitions === false || $definitions['token'] !== $token) {
            $definitions = $this->load_definitions();
            $definitions['token'] = $token;
            $definitions['revision'] = sha1(json_encode($definitions));
            $cache->set(self::CACHE_KEY, $definitions);
        }
        return $definitions;
    }

    /**
     * Read all definitions from the database.
     *
     * @return array The definitions without token and revision, see get_definitions().
     */
    protected function load_definitions(): array {
        global $DB;
        $names = fn(string $table, string $field): array => array_reduce(
            $DB->get_records($table, null, 'id'),
            function (array $result, \stdClass $record) use ($field): array {
                $result[$record->componentname][] = $record->$field;
                return $result;
            },
            []
        );
        $flavorsbycomponent = $names('tiny_elements_comp_flavor', 'flavorname');
        $variantsbycomponent = $names('tiny_elements_comp_variant', 'variant');

        $definitions = ['categories' => [], 'components' => [], 'flavors' => [], 'variants' => []];
        foreach ($DB->get_records('tiny_elements_compcat', null, 'displayorder, id') as $record) {
            $definitions['categories'][$record->name] = ['displayname' => (string) $record->displayname];
        }
        foreach ($DB->get_records('tiny_elements_flavor', null, 'displayorder, id') as $record) {
            $definitions['flavors'][$record->name] = ['displayname' => (string) $record->displayname,
                'hidden' => (bool) $record->hideforstudents];
        }
        foreach ($DB->get_records('tiny_elements_variant', null, 'id') as $record) {
            $definitions['variants'][$record->name] = ['displayname' => (string) $record->displayname,
                'class' => ($record->c4lcompatibility ? 'c4l-' : 'elements-') . $record->name . '-variant',
                'content' => (string) $record->content];
        }
        foreach ($DB->get_records('tiny_elements_component', null, 'displayorder, id') as $record) {
            $code = (string) $record->code;
            $category = (string) $record->categoryname;
            $template = new component_template($code, $record->name, $category);
            $definitions['components'][$record->name] = [
                'displayname' => (string) $record->displayname,
                'category' => $category,
                'hidden' => (bool) $record->hideforstudents,
                'code' => $code,
                'flavors' => $flavorsbycomponent[$record->name] ?? [],
                'variants' => $variantsbycomponent[$record->name] ?? [],
                'obstacle' => trim((string) $record->js) === '' ? $template->get_obstacle()?->value : obstacle::javascript->value,
            ];
        }
        return $definitions;
    }
}
