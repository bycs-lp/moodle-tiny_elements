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
 * Tests for filling components with content.
 *
 * @package    tiny_elements
 * @copyright  2026, ISB Bayern
 * @author     Dr. Peter Mayer
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_elements\composer
 * @covers     \tiny_elements\local\component_template
 */
final class composer_test extends \advanced_testcase {
    /**
     * Get an empty catalogue with some components.
     *
     * @return composer The service.
     */
    protected function start(): composer {
        $this->resetAfterTest();
        $this->setAdminUser();
        (new manager())->wipe();
        /** @var \tiny_elements_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tiny_elements');
        $generator->create_flavor(['name' => 'red']);
        $generator->create_flavor(['name' => 'teacher', 'hideforstudents' => 1]);
        $generator->create_variant(['name' => 'wide']);
        $generator->create_variant(['name' => 'old', 'c4lcompatibility' => 1, 'content' => '<span class="icon"></span>']);
        $generator->create_component(['name' => 'box', 'flavors' => ['red', 'teacher'], 'variants' => ['wide', 'old'],
            'code' => '<div class="{{CATEGORY}} {{COMPONENT}} {{FLAVOR}} {{VARIANTS}}">{{VARIANTSHTML}}{{PLACEHOLDER}}</div>']);
        $generator->create_component(['name' => 'para', 'code' => '<div class="x"><p>{{PLACEHOLDER}}</p></div>']);
        $generator->create_component(['name' => 'inline', 'code' => '<p class="y"><span class="z">{{PLACEHOLDER}}</span></p>']);
        $generator->create_component(['name' => 'rule', 'code' => '<hr>']);
        $generator->create_component(['name' => 'link', 'code' => '<div><a href="https://example.com/">{{PLACEHOLDER}}</a></div>']);
        $generator->create_variant(['name' => 'sample', 'content' => '<span>Lorem ipsum</span>']);
        $generator->create_variant(['name' => 'press', 'content' => '<button>x</button>']);
        $generator->create_component(['name' => 'extended', 'variants' => ['sample', 'press'],
            'code' => '<div>{{VARIANTSHTML}}{{PLACEHOLDER}}</div>']);
        $generator->create_component(['name' => 'hidden', 'hideforstudents' => 1]);
        return \core\di::get(composer::class);
    }

    /**
     * Flavor and variants are applied like in the editor.
     */
    public function test_flavor_and_variants(): void {
        $html = $this->start()->compose('box', '<p>Text</p>', audience::students, 'red', ['wide', 'old', 'wide']);
        $this->assertSame('<div class="elements-cat elements-box elements-red-flavor elements-wide-variant c4l-old-variant">'
            . '<span class="icon"></span>Text</div>', $html);
    }

    /**
     * Different kinds of content stay valid HTML.
     */
    public function test_content(): void {
        $composer = $this->start();
        $compose = fn(string $name, string $content): string => $composer->compose($name, $content, audience::students);
        $list = '<ul><li>One</li><li>Two</li></ul>';
        $table = '<table><tbody><tr><td>1</td></tr></tbody></table>';

        $text = '<p>Größe &amp; <strong>x</strong></p>';
        $this->assertSame('<div class="x">' . $text . '</div>', $compose('para', $text));
        $this->assertSame('<div class="x">' . $list . '</div>', $compose('para', $list));
        $this->assertSame('<div class="x"><p>One</p><p>Two</p></div>', $compose('para', '<p>One</p><p>Two</p>'));
        $this->assertStringContainsString($table, $compose('box', $table));
        $this->assertStringContainsString('\(a &lt; b\)', $compose('box', '\(a &lt; b\)'));
        $this->assertStringContainsString('<span>a <b>b</b></span>', $compose('box', 'a <b>b</b>'));
        $link = '<a href="https://example.com/">x</a>';
        $this->assertStringContainsString($link, $compose('inline', $link));
    }

    /**
     * Content of untrusted sources is cleaned, and placeholders in it stay text.
     */
    public function test_untrusted_content(): void {
        $html = $this->start()->compose(
            'box',
            '<p onclick="x()" id="page">{{COMPONENT}} {{#close}}</p><script>alert(1)</script><a href="javascript:x()">y</a>',
            audience::students
        );
        $this->assertStringContainsString('{{COMPONENT}} {{#close}}', $html);
        foreach (['onclick', '<script', 'javascript:', 'id='] as $needle) {
            $this->assertStringNotContainsString($needle, $html);
        }
    }

    /**
     * Wrong selections are rejected with a message of their own.
     */
    public function test_rejected(): void {
        $composer = $this->start();
        $calls = [
            'error_unknowncomponent' => [
                fn() => $composer->compose('missing', 'x', audience::teachers),
                fn() => $composer->compose('hidden', 'x', audience::students),
            ],
            'error_notfillable' => [
                fn() => $composer->compose('rule', 'x', audience::students),
                fn() => $composer->compose('extended', 'x', audience::students, '', ['sample']),
                fn() => $composer->compose('extended', 'x', audience::students, '', ['press']),
            ],
            'error_unknownflavor' => [
                fn() => $composer->compose('para', 'x', audience::students, 'red'),
                fn() => $composer->compose('box', 'x', audience::students, 'teacher'),
            ],
            'error_unknownvariant' => [fn() => $composer->compose('para', 'x', audience::students, '', ['wide'])],
            'error_contentdoesnotfit' => [
                fn() => $composer->compose('inline', '<ul><li>x</li></ul>', audience::students),
                fn() => $composer->compose('link', '<a href="https://example.com/x">x</a>', audience::students),
            ],
        ];
        foreach ($calls as $errorcode => $variations) {
            foreach ($variations as $call) {
                try {
                    $call();
                    $this->fail($errorcode);
                } catch (composition_exception $e) {
                    $this->assertSame($errorcode, $e->errorcode);
                }
            }
        }
        $this->assertNotEmpty($composer->compose('box', 'x', audience::teachers, 'teacher'));
        $this->assertNotEmpty($composer->compose('extended', 'x', audience::students));
        $this->assertNotEmpty($composer->compose('link', 'x', audience::students));
    }

    /**
     * All fillable components delivered with the plugin keep content and classes, also when shown.
     */
    public function test_delivered_components(): void {
        $this->resetAfterTest();
        (new manager())->wipe();
        (new importer())->import(__DIR__ . '/../db/base.zip');
        $composer = \core\di::get(composer::class);
        $components = \core\di::get(catalog::class)->get_components(audience::teachers);
        $fillable = array_filter($components, fn(component $component): bool => $component->is_fillable());
        $this->assertGreaterThan(count($components) / 2, count($fillable));
        foreach ($fillable as $name => $component) {
            $flavor = (string) array_key_first($component->flavors);
            $html = $composer->compose($name, '<p>My text</p>', audience::teachers, $flavor, array_keys($component->variants));
            $this->assertStringContainsString('My text', $html, $name);
            $this->assertStringNotContainsString('{{', $html, $name);
            $shown = format_text($html, FORMAT_HTML, ['filter' => false, 'allowid' => true]);
            $this->assertSame(substr_count($html, 'class='), substr_count($shown, 'class='), $name);
        }
        $this->assertDebuggingNotCalled();
    }
}
