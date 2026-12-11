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

namespace format_designer\local;

#[\PHPUnit\Framework\Attributes\CoversClass(progresscache::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer\output\renderer::class, 'criteria_progress')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer\output\renderer::class, 'due_overdue_activities_count')]
#[\PHPUnit\Framework\Attributes\CoversMethod(\format_designer\options::class, 'is_section_completed')]
/**
 * Tests for the cache of the progress of a user (GitHub #76).
 *
 * @package    format_designer
 * @copyright  2026 bdecent gmbh <https://bdecent.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_designer\local\progresscache
 * @covers     \format_designer\output\renderer::criteria_progress
 * @covers     \format_designer\output\renderer::due_overdue_activities_count
 * @covers     \format_designer\options::is_section_completed
 */
final class progresscache_test extends \advanced_testcase {
    /**
     * The progress of a user is kept in the session cache, not in the application cache.
     *
     * @return void
     */
    public function test_progress_is_kept_in_the_session(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;

        $course = $this->getDataGenerator()->create_course(['format' => 'designer', 'enablecompletion' => 1]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1], ['completion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $course = course_get_format($course)->get_course();
        $modinfo = get_fast_modinfo($course);
        $section = $modinfo->get_section_info(1);
        \format_designer\output\renderer::criteria_progress($course, $student->id);
        \format_designer\options::is_section_completed($section, $course, $modinfo);
        $page = new \moodle_page();
        $page->set_course($course);
        $renderer = $page->get_renderer('format_designer');
        $renderer->modinfo = $modinfo;
        $renderer->due_overdue_activities_count();

        $keys = [
            "c_p_c{$course->id}_u_{$student->id}",
            "s_c_c_{$course->id}_s_{$section->id}_u_{$student->id}",
            "d_o_a_c_c{$course->id}_u{$student->id}",
        ];
        $application = \format_designer\helper::get_cache_object();
        foreach ($keys as $key) {
            $this->assertFalse($application->get($key), "$key is in the application cache");
        }
        $session = \cache::make('format_designer', 'userprogress');
        foreach ($keys as $key) {
            $this->assertNotFalse($session->get($key), "$key is not in the session cache");
        }
        $this->assertEquals(\cache_store::MODE_SESSION, \cache_config::instance()->get_definition_by_id(
            'format_designer/userprogress'
        )['mode']);
    }

    /**
     * Values cached before the course changed are not used, also when another request changed it.
     *
     * @return void
     */
    public function test_values_of_an_old_revision_are_not_used(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'designer']);
        $other = $this->getDataGenerator()->create_course(['format' => 'designer']);

        progresscache::set($course->id, 'key1', ['completed' => 1]);
        progresscache::set($other->id, 'key2', ['completed' => 2]);
        $this->assertEquals(['completed' => 1], progresscache::get($course->id, 'key1'));

        // A change in the course, e.g. the completion of another user.
        progresscache::invalidate($course->id);
        $this->assertFalse(progresscache::get($course->id, 'key1'));
        $this->assertEquals(['completed' => 2], progresscache::get($other->id, 'key2'));

        // Purged caches give the course a new revision, so older values aren't used either.
        progresscache::set($course->id, 'key1', ['completed' => 1]);
        \format_designer\helper::get_cache_object()->purge();
        $this->assertFalse(progresscache::get($course->id, 'key1'));

        // Null is a value, too.
        progresscache::set($course->id, 'key3', null);
        $this->assertNull(progresscache::get($course->id, 'key3'));
    }

    /**
     * The course progress follows the completion of the user, also when it was cached before.
     *
     * @return void
     */
    public function test_progress_follows_completion(): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;

        $course = $this->getDataGenerator()->create_course(['format' => 'designer', 'enablecompletion' => 1]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1], ['completion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $criterion = new \completion_criteria_activity();
        $criteriadata = (object) ['id' => $course->id, 'criteria_activity' => [$page->cmid => 1]];
        $criterion->update_config($criteriadata);
        $this->setUser($student);

        $course = course_get_format($course)->get_course();
        $this->assertEquals(0, \format_designer\output\renderer::criteria_progress($course, $student->id)['completed']);

        // The completion of the page is changed by a teacher.
        $this->setAdminUser();
        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        (new \completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $student->id, true);

        $this->assertEquals(1, \format_designer\output\renderer::criteria_progress($course, $student->id)['completed']);
    }
}
