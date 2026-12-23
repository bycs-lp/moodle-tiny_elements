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
 * Tests for the catalogue.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_elements\catalog
 * @covers     \tiny_elements\component
 */
final class catalog_test extends \advanced_testcase {
    /**
     * Get an empty catalogue.
     *
     * @return \tiny_elements_generator The generator.
     */
    protected function start_empty(): \tiny_elements_generator {
        $this->resetAfterTest();
        $this->setAdminUser();
        (new manager())->wipe();
        return $this->getDataGenerator()->get_plugin_generator('tiny_elements');
    }

    /**
     * Hidden components and flavors are only listed for teachers, whoever the current user is.
     */
    public function test_audience(): void {
        $generator = $this->start_empty();
        $generator->create_flavor(['name' => 'open']);
        $generator->create_flavor(['name' => 'secret', 'hideforstudents' => 1]);
        $generator->create_component(['name' => 'second', 'displayorder' => 2, 'flavors' => ['open', 'secret']]);
        $generator->create_component(['name' => 'first', 'displayorder' => 1]);
        $generator->create_component(['name' => 'hidden', 'hideforstudents' => 1, 'categoryname' => 'teachercat']);
        $catalog = \core\di::get(catalog::class);

        foreach ([get_admin(), $this->getDataGenerator()->create_user()] as $user) {
            $this->setUser($user);
            $this->assertSame(['first', 'second'], array_keys($catalog->get_components(audience::students)));
            $this->assertSame(['cat'], array_keys($catalog->get_categories(audience::students)));
            $this->assertNull($catalog->get_component('hidden', audience::students));
            $this->assertSame(['open'], array_keys($catalog->get_component('second', audience::students)->flavors));

            $this->assertCount(3, $catalog->get_components(audience::teachers));
            $this->assertSame(['hidden'], array_keys($catalog->get_components(audience::teachers, 'teachercat')));
            $this->assertCount(2, $catalog->get_component('second', audience::teachers)->flavors);
        }
    }

    /**
     * A disabled plugin offers nothing.
     */
    public function test_disabled_plugin(): void {
        $generator = $this->start_empty();
        $generator->create_component(['name' => 'box']);
        $catalog = \core\di::get(catalog::class);
        $this->assertCount(1, $catalog->get_components(audience::teachers));

        $revision = $catalog->get_revision();
        \editor_tiny\plugininfo\tiny::enable_plugin('elements', 0);
        $this->assertFalse($catalog->is_enabled());
        $this->assertSame([], $catalog->get_components(audience::teachers));
        $this->assertSame([], $catalog->get_categories(audience::teachers));
        $this->assertNotSame($revision, $catalog->get_revision());

        \editor_tiny\plugininfo\tiny::enable_plugin('elements', 1);
        $this->assertSame($revision, $catalog->get_revision());
    }

    /**
     * Data that was read before a change and cached after it is not used.
     */
    public function test_outdated_cache(): void {
        $generator = $this->start_empty();
        $id = $generator->create_component(['name' => 'box']);
        $catalog = \core\di::get(catalog::class);
        $this->assertNotNull($catalog->get_component('box', audience::students));

        $cache = \cache::make('tiny_elements', local\constants::CATALOG_CACHE_AREA);
        $outdated = $cache->get('definitions');
        (new manager())->delete_component($id);
        $cache->set('definitions', $outdated);
        $this->assertNull($catalog->get_component('box', audience::students));
    }

    /**
     * An import that fails halfway makes the cached data invalid as well.
     */
    public function test_failed_import(): void {
        $this->start_empty();
        $catalog = \core\di::get(catalog::class);
        $revision = $catalog->get_revision();
        $importer = $this->getMockBuilder(importer::class)->onlyMethods(['import_records'])->getMock();
        $importer->method('import_records')->willThrowException(new \moodle_exception('error'));
        try {
            $importer->import(__DIR__ . '/../db/base.zip');
            $this->fail();
        } catch (\moodle_exception $e) {
            $this->assertNotSame($revision, $catalog->get_revision());
        }
    }

    /**
     * The reason why a component cannot be filled.
     */
    public function test_obstacles(): void {
        $generator = $this->start_empty();
        $cases = [
            'fine' => ['<div class="{{COMPONENT}}" id="{{@ID}}"><p>{{PLACEHOLDER}}</p></div>', null],
            'keyboard' => ['<p>Press <kbd class="key">{{PLACEHOLDER}}</kbd></p>', null],
            'none' => ['<hr class="{{COMPONENT}}">', obstacle::noslot],
            'several' => ['<div>{{PLACEHOLDER}}</div><div>{{PLACEHOLDER}}</div>', obstacle::multipleslots],
            'attribute' => ['<div title="{{PLACEHOLDER}}">x</div>', obstacle::unsupportedslot],
            'sample' => ['<div>{{PLACEHOLDER}}</div><p>Lorem ipsum</p>', obstacle::sampletext],
            'image' => ['<div>{{PLACEHOLDER}}<img src="" alt=""></div>', obstacle::emptyimage],
            'handler' => ['<div onclick="x()">{{PLACEHOLDER}}</div>', obstacle::javascript],
            'button' => ['<div>{{PLACEHOLDER}}<button>x</button></div>', obstacle::cleaning],
            'scriptlink' => ['<div>{{PLACEHOLDER}}<a href="javascript:x()">x</a></div>', obstacle::cleaning],
            'position' => ['<div style="position: fixed; color: red">{{PLACEHOLDER}}</div>', obstacle::cleaning],
            'style' => ['<div style="color:red; ">{{PLACEHOLDER}}<a href="https://example.com/?a=1&b=2">x</a></div>', null],
            'fileurl' => ['<div>{{PLACEHOLDER}}<img src="https://example.com/phasellus.svg" alt=""></div>', null],
            'unquoted' => ['<div>{{PLACEHOLDER}}<img src=https://example.com/picture.png alt="Picture"></div>', null],
        ];
        foreach ($cases as $name => [$code]) {
            $generator->create_component(['name' => $name, 'code' => $code]);
        }
        $generator->create_component(['name' => 'script', 'js' => 'window.x = 1;']);

        $components = \core\di::get(catalog::class)->get_components(audience::students);
        foreach ($cases as $name => [, $expected]) {
            $this->assertSame($expected, $components[$name]->obstacle, $name);
            $this->assertSame($expected === null, $components[$name]->is_fillable(), $name);
        }
        $this->assertSame(obstacle::javascript, $components['script']->obstacle);
        foreach (obstacle::cases() as $obstacle) {
            $this->assertNotEmpty($obstacle->get_description());
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * Every way to change the data is visible immediately and changes the revision.
     */
    public function test_changes_are_visible(): void {
        global $DB;
        $generator = $this->start_empty();
        $id = $generator->create_component(['name' => 'box']);
        $flavorid = $generator->create_flavor(['name' => 'red']);
        $variantid = $generator->create_variant(['name' => 'wide']);
        $manager = new manager();
        $catalog = \core\di::get(catalog::class);
        $revision = $catalog->get_revision();
        $this->assertSame($revision, $catalog->get_revision());

        $component = $DB->get_record('tiny_elements_component', ['id' => $id]);
        $component->displayname = 'New name';
        $component->flavors = ['red'];
        $component->variants = ['wide'];
        $changes = [
            'update_component' => fn() => $manager->update_component($component),
            'update_css' => fn() => $manager->update_component((object) (['css' => '.x {color: red}'] + (array) $component)),
            'update_js' => fn() => $manager->update_component((object) (['js' => 'window.x = 1;'] + (array) $component)),
            'update_js_again' => fn() => $manager->update_component((object) (['js' => 'window.x = 2;'] + (array) $component)),
            'duplicate_component' => fn() => $manager->duplicate_component($id),
            'duplicate_flavor' => fn() => $manager->duplicate_flavor($flavorid),
            'duplicate_variant' => fn() => $manager->duplicate_variant($variantid),
            'delete_flavor' => fn() => $manager->delete_flavor($flavorid),
            'delete_variant' => fn() => $manager->delete_variant($variantid),
            'delete_component' => fn() => $manager->delete_component($id),
            'import' => fn() => (new importer())->import(__DIR__ . '/../db/base.zip'),
            'wipe' => fn() => $manager->wipe(),
        ];
        foreach ($changes as $name => $change) {
            $change();
            $this->assertNotSame($revision, $catalog->get_revision(), $name);
            $revision = $catalog->get_revision();
            if ($name === 'update_component') {
                $box = $catalog->get_component('box', audience::students);
                $this->assertSame('New name', $box->displayname);
                $this->assertSame(['red' => 'red'], $box->flavors);
                $this->assertSame(['wide' => 'wide'], $box->variants);
            }
        }
        $this->assertSame([], $catalog->get_components(audience::teachers));
    }
}
