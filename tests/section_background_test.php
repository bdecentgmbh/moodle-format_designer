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
 * Tests for the section background images.
 *
 * @package    format_designer
 * @copyright  2026 bdecent gmbh <https://bdecent.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_designer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/format/designer/lib.php');
require_once($CFG->dirroot . '/course/format/designer/editsection_form.php');

#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer::class, 'section_format_options')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer::class, 'update_section_format_options')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer::class, 'duplicate_section')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\editsection_form::class, 'set_data')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer\helper::class, 'preload_section_backgrounds')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer\helper::class, 'get_section_background_image')]
/**
 * Tests for the section background images.
 *
 * The images are in the file areas of the section. The options of the image fields only carry the draft area
 * of the edit form, they are not stored (DES-1015).
 *
 * @package    format_designer
 * @copyright  2026 bdecent gmbh <https://bdecent.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_designer::section_format_options
 * @covers     \format_designer::update_section_format_options
 * @covers     \format_designer::duplicate_section
 * @covers     \editsection_form::set_data
 * @covers     \format_designer\helper::preload_section_backgrounds
 * @covers     \format_designer\helper::get_section_background_image
 */
final class section_background_test extends \advanced_testcase {
    /** @var array The image fields of a section and their file areas. */
    const FIELDS = [
        'sectiondesignerbackgroundimage' => 'sectiondesignbackground',
        'sectiondesignercompletionbg' => 'sectiondesigncompletionbackground',
    ];

    /**
     * Set up.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        // The ids of the courses repeat in each test.
        helper::reset_section_backgrounds();
    }

    /**
     * Tear down.
     */
    public function tearDown(): void {
        unset($_GET['id']);
        parent::tearDown();
    }

    /**
     * Opening the edit form of a section, as course/editsection.php does, stores nothing.
     */
    public function test_edit_form_stores_nothing(): void {
        [$course, $sectionid] = $this->create_course();

        $this->load_edit_form($course, $sectionid);
        $this->load_edit_form($course, $sectionid);

        $this->assertEmpty(array_filter($this->stored_image_values($sectionid)));
    }

    /**
     * The image fields of the edit form show the images of the section.
     */
    public function test_edit_form_shows_the_images(): void {
        $this->require_pro();
        [$course, $sectionid] = $this->create_course();
        $this->create_image($course, $sectionid, 'sectiondesignbackground', 'background.png');

        $form = $this->load_edit_form($course, $sectionid);

        $draftids = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $draftids[$field] = $form->getElement($field)->getValue();
            $this->assertNotEmpty($draftids[$field]);
        }
        $files = file_get_drafarea_files($draftids['sectiondesignerbackgroundimage'])->list;
        $this->assertEquals(['background.png'], array_column($files, 'filename'));
        $this->assertEmpty(file_get_drafarea_files($draftids['sectiondesignercompletionbg'])->list);
    }

    /**
     * Saving the section form saves the images into the file areas, not the draft ids into the options.
     */
    public function test_save_keeps_the_images_in_the_file_areas(): void {
        global $CFG, $USER, $PAGE;
        $this->require_pro();
        [$course, $sectionid] = $this->create_course();
        // Designer Pro saves into the context of the page's course, as on course/editsection.php.
        $PAGE->set_course($course);
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'new.png',
        ], file_get_contents($CFG->dirroot . '/lib/tests/fixtures/gd-logo.png'));

        course_get_format($course)->update_section_format_options([
            'id' => $sectionid,
            'sectiondesignerbackgroundimage' => $draftid,
            'sectiondesignercompletionbg' => file_get_unused_draft_itemid(),
        ]);

        $this->assertEquals(['new.png'], $this->filenames($course, 'sectiondesignbackground', $sectionid));
        $this->assertEmpty(array_filter($this->stored_image_values($sectionid)));
    }

    /**
     * The course page shows the background of the sections that have an image, also for a second course.
     */
    public function test_background_comes_from_the_files(): void {
        [$course, $sectionid] = $this->create_course(2);
        $this->create_image($course, $sectionid, 'sectiondesignbackground', 'background.png');
        [$othercourse, $othersectionid] = $this->create_course();
        $this->create_image($othercourse, $othersectionid, 'sectiondesignbackground', 'other.png');

        $modinfo = get_fast_modinfo($course);
        $url = helper::get_section_background_image($modinfo->get_section_info_by_id($sectionid), $course, $modinfo);
        $this->assertStringEndsWith("/sectiondesignbackground/$sectionid/background.png", $url);
        $this->assertSame('', helper::get_section_background_image($modinfo->get_section_info(2), $course, $modinfo));

        // Another course in the same request, e.g. in a block.
        $modinfo = get_fast_modinfo($othercourse);
        $section = $modinfo->get_section_info_by_id($othersectionid);
        $url = helper::get_section_background_image($section, $othercourse, $modinfo);
        $this->assertStringEndsWith("/sectiondesignbackground/$othersectionid/other.png", $url);
    }

    /**
     * A duplicated section gets the images of the section.
     */
    public function test_duplicate_section_copies_the_images(): void {
        [$course, $sectionid] = $this->create_course();
        foreach (self::FIELDS as $filearea) {
            $this->create_image($course, $sectionid, $filearea, $filearea . '.png');
        }

        $format = course_get_format($course);
        $newsection = $format->duplicate_section(get_fast_modinfo($course)->get_section_info_by_id($sectionid));

        foreach (self::FIELDS as $filearea) {
            $this->assertEquals([$filearea . '.png'], $this->filenames($course, $filearea, $newsection->id));
        }
    }

    /**
     * Create a Designer course.
     *
     * @param int $numsections Number of sections.
     * @return array The course and the id of section 1.
     */
    protected function create_course(int $numsections = 1): array {
        $course = $this->getDataGenerator()->create_course(['format' => 'designer', 'numsections' => $numsections]);
        return [$course, get_fast_modinfo($course)->get_section_info(1)->id];
    }

    /**
     * Add an image to a file area of a section.
     *
     * @param \stdClass $course Course.
     * @param int $sectionid Section id.
     * @param string $filearea File area.
     * @param string $filename File name.
     */
    protected function create_image(\stdClass $course, int $sectionid, string $filearea, string $filename): void {
        global $CFG;
        get_file_storage()->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id,
            'component' => 'format_designer',
            'filearea' => $filearea,
            'itemid' => $sectionid,
            'filepath' => '/',
            'filename' => $filename,
        ], file_get_contents($CFG->dirroot . '/lib/tests/fixtures/gd-logo.png'));
    }

    /**
     * The stored values of the image options of a section.
     *
     * @param int $sectionid Section id.
     * @return array Values.
     */
    protected function stored_image_values(int $sectionid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(array_keys(self::FIELDS), SQL_PARAMS_NAMED);
        $params['sectionid'] = $sectionid;
        return $DB->get_fieldset_select('course_format_options', 'value', "sectionid = :sectionid AND name $insql", $params);
    }

    /**
     * The names of the files in a file area of a section.
     *
     * @param \stdClass $course Course.
     * @param string $filearea File area.
     * @param int $sectionid Section id.
     * @return array File names.
     */
    protected function filenames(\stdClass $course, string $filearea, int $sectionid): array {
        $contextid = \context_course::instance($course->id)->id;
        $files = get_file_storage()->get_area_files($contextid, 'format_designer', $filearea, $sectionid, 'filename', false);
        return array_values(array_map(fn($file) => $file->get_filename(), $files));
    }

    /**
     * Load the edit form of a section with its data, as course/editsection.php does.
     *
     * @param \stdClass $course Course.
     * @param int $sectionid Section id.
     * @return \MoodleQuickForm The form.
     */
    protected function load_edit_form(\stdClass $course, int $sectionid): \MoodleQuickForm {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/course/editsection.php', ['id' => $sectionid]);
        $PAGE->set_course($course);
        $PAGE->set_pagetype('course-editsection');
        $_GET['id'] = $sectionid;

        $sectioninfo = get_fast_modinfo($course)->get_section_info_by_id($sectionid);
        $context = \context_course::instance($course->id);
        $format = course_get_format($course);
        $form = $format->editsection_form($PAGE->url, [
            'cs' => $sectioninfo,
            'editoroptions' => ['context' => $context, 'maxfiles' => EDITOR_UNLIMITED_FILES, 'maxbytes' => 0],
            'defaultsectionname' => $format->get_default_section_name($sectioninfo),
        ]);
        $form->set_data(convert_to_array($sectioninfo));
        return (new \ReflectionProperty($form, '_form'))->getValue($form);
    }

    /**
     * Skip the test without Designer Pro, which adds the image fields.
     */
    protected function require_pro(): void {
        if (!helper::has_pro()) {
            $this->markTestSkipped('Designer Pro is not installed.');
        }
    }
}
