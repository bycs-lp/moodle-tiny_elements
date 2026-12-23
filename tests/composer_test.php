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
 * Tests for using components without the editor.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_elements\composer
 */
final class composer_test extends \advanced_testcase {
    /**
     * All placeholders are replaced.
     */
    public function test_compose(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        /** @var \tiny_elements_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tiny_elements');
        $generator->create_variant(['name' => 'wide']);
        $generator->create_variant(['name' => 'old', 'c4lcompatibility' => 1, 'content' => '<i class="icon"></i>']);
        $code = '<div class="{{CATEGORY}} {{COMPONENT}} {{FLAVOR}} {{VARIANTS}}" aria-label="{{#close}}">' .
            '{{VARIANTSHTML}}<p>{{PLACEHOLDER}}</p></div>';
        $generator->create_component(['name' => 'box', 'code' => $code]);

        $html = \core\di::get(composer::class)->compose('box', '<p>Text</p>', 'red', ['wide', 'old']);
        $this->assertSame('<div class="elements-cat elements-box elements-red-flavor elements-wide-variant c4l-old-variant" ' .
            'aria-label="' . get_string('close', 'tiny_elements') . '"><i class="icon"></i><div><p>Text</p></div></div>', $html);
    }

    /**
     * The content is cleaned, and placeholders in it stay text.
     */
    public function test_content(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->getDataGenerator()->get_plugin_generator('tiny_elements')->create_component(['name' => 'box']);

        $html = \core\di::get(composer::class)->compose('box', '<p onclick="x()">{{COMPONENT}} {{#close}}</p><script>x()</script>');
        $this->assertStringContainsString('<p>{{COMPONENT}} {{#close}}</p>', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    /**
     * Strings the plugin does not have are replaced without a debugging message.
     */
    public function test_missing_strings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        set_config('allowedfilters', 'multilang', 'tiny_elements');
        $name = '<span lang="en" class="multilang">Do & remember</span><span lang="de" class="multilang">Merken</span>';
        $this->getDataGenerator()->get_plugin_generator('tiny_elements')->create_component(['name' => 'remindme',
            'displayname' => $name, 'code' => '<div aria-label="{{#remindme}}">{{PLACEHOLDER}} {{#minutes}}</div>']);

        $this->assertSame(
            '<div aria-label="Do &amp; remember"><div>5</div> minutes</div>',
            \core\di::get(composer::class)->compose('remindme', '5')
        );
        $this->assertDebuggingNotCalled();
    }

    /**
     * Content is not lost silently if the component has no place for it.
     */
    public function test_component_without_placeholder(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->getDataGenerator()->get_plugin_generator('tiny_elements')->create_component(['name' => 'line', 'code' => '<hr>']);

        $this->expectException(\coding_exception::class);
        \core\di::get(composer::class)->compose('line', '<p>Text</p>');
    }
}
