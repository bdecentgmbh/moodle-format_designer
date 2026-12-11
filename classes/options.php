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
 * Designer additional options for activities.
 *
 * @package   format_designer
 * @copyright 2021 bdecent gmbh <https://bdecent.de>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_designer;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/format/designer/lib.php');

use format_designer\output\cm_completion;

/**
 * Module additional custom fields processing.
 */
class options {
    /**
     * Cache for completion activities.
     *
     * @var array
     */
    private static $completionactivitiescache = [];

    /**
     * Cache for options per cmid.
     *
     * @var array
     */
    public static $optionspercmid = [];

    /**
     * Cache for bulk loaded course ids.
     *
     * @var array
     */
    public static $bulkloaded = [];

    /**
     * Static cache for timetool module records per course (bulk-loaded).
     *
     * @var array
     */
    private static $timetoolcache = [];

    /**
     * Static cache for timetool time management + enrolment data per course.
     *
     * @var array
     */
    private static $timetoolcoursecache = [];

    /**
     * Forget the static caches, so unit tests that reuse record ids start without stale options.
     *
     * @return void
     */
    public static function reset_caches(): void {
        self::$completionactivitiescache = [];
        self::$optionspercmid = [];
        self::$bulkloaded = [];
        self::$timetoolcache = [];
        self::$timetoolcoursecache = [];
    }

    /**
     * Find the given string is JSON format or not.
     *
     * @param string $string
     * @return bool
     */
    public static function is_json($string) {
        return (is_null(json_decode($string))) ? false : true;
    }

    /**
     * Get custom additional field value for the module.
     *
     * @param int $cmid Course module id.
     * @param string $name Module additional field name.
     * @return mixed Returns value of given module field.
     */
    public static function get_option(int $cmid, $name) {
        return static::get_options($cmid)->{$name} ?? null;
    }

    /**
     * Get designer additional fields values for the given module.
     *
     * @param int $cmid course module id.
     */
    public static function get_options($cmid) {
        global $DB, $PAGE;

        // Determine course ID.
        $courseid = null;
        if (isset($PAGE->course->id) && $PAGE->course->id > 1) {
            $courseid = $PAGE->course->id;
        } else {
            // Fallback: get course from the specific cm.
            if (!isset(self::$optionspercmid[$cmid])) {
                $cm = $DB->get_record('course_modules', ['id' => $cmid], 'course', IGNORE_MISSING);
                if ($cm) {
                    $courseid = $cm->course;
                }
            }
        }

        // Bulk load ALL options for this course in ONE query (only once per course).
        if ($courseid && !isset(self::$bulkloaded[$courseid])) {
            // Get all cmids for this course first.
            $sql = "SELECT fdo.id, fdo.cmid, fdo.name, fdo.value
                    FROM {format_designer_options} fdo
                    INNER JOIN {course_modules} cm ON cm.id = fdo.cmid
                    WHERE cm.course = :courseid
                    ORDER BY fdo.cmid, fdo.name";

            $alloptions = $DB->get_records_sql($sql, ['courseid' => $courseid]);

            // Group options by cmid.
            foreach ($alloptions as $option) {
                if (!isset(self::$optionspercmid[$option->cmid])) {
                    self::$optionspercmid[$option->cmid] = new \stdClass();
                }

                $value = $option->value;
                // Optimize JSON detection and decoding.
                if ($value && isset($value[0]) && $value[0] === '{') {
                    $json = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $value = $json;
                    }
                }
                self::$optionspercmid[$option->cmid]->{$option->name} = $value;
            }

            // Mark this course as bulk loaded.
            self::$bulkloaded[$courseid] = true;
        }

        // Return cached data or create empty object.
        if (!isset(self::$optionspercmid[$cmid])) {
            // Check if bulk load happened for this course.
            if ($courseid && isset(self::$bulkloaded[$courseid])) {
                // Module has no options - return empty object.
                self::$optionspercmid[$cmid] = new \stdClass();
            } else {
                // Fallback: fetch individually (only for edge cases).
                $options = new \stdClass();
                $optionrs = $DB->get_recordset('format_designer_options', ['cmid' => $cmid], '', 'name, value');
                foreach ($optionrs as $field) {
                    $value = $field->value;
                    if ($value && isset($value[0]) && $value[0] === '{') {
                        $json = json_decode($value, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $value = $json;
                        }
                    }
                    $options->{$field->name} = $value;
                }
                $optionrs->close();
                self::$optionspercmid[$cmid] = $options;
            }
        }

        return self::$optionspercmid[$cmid];
    }


    /**
     * Insert the additional module fields data to the table.
     *
     * @param int $cmid Course module id.
     * @param int $courseid Course id.
     * @param string $name Field name.
     * @param mixed $value value of the field.
     * @return void
     */
    public static function insert_option(int $cmid, int $courseid, $name, $value) {
        global $DB;

        $record = new \stdClass();
        $record->cmid = $cmid;
        $record->courseid = $courseid;
        $record->name = $name;
        $record->value = $value ?: '';
        $record->timemodified = time();
        if (
            $exitrecord = $DB->get_record('format_designer_options', [
            'cmid' => $cmid, 'courseid' => $courseid, 'name' => $name, ])
        ) {
            $record->id = $exitrecord->id;
            $record->timecreated = $exitrecord->timecreated;
            $DB->update_record('format_designer_options', $record);
        } else {
            $record->timecreated = time();
            $DB->insert_record('format_designer_options', $record);
        }
    }

    /**
     * Find the current logged in user completed the module completion conditions.
     *
     * @param \cm_info $mod Course modulel info.
     * @return bool Result of module completion.
     */
    public static function is_mod_completed($mod) {
        $cmcompletion = new \format_designer\output\cm_completion($mod);
        $cmcompletionstate = $cmcompletion->get_completion_state();
        if ($cmcompletionstate == COMPLETION_COMPLETE || $cmcompletionstate == COMPLETION_COMPLETE_PASS) {
            return true;
        }
        return false;
    }

    /**
     * Check the section able to complete.
     *
     * @param [object] $section
     * @param [object] $course
     * @param [object] $modinfo
     * @param boolean $onlyrelative
     * @return boolean
     */
    public static function is_vaild_section_completed($section, $course, $modinfo, $onlyrelative = false) {
        $cache = \format_designer\helper::get_cache_object();
        // Vaild section completed c _courseid _sectionid_.
        $key = "v_s_c_c_{$course->id}_s_{$section->id}";
        if (!$cache->get($key)) {
            $completioninfo = new \completion_info($course);
            $completionactivities = array_column(
                $completioninfo->get_criteria(COMPLETION_CRITERIA_TYPE_ACTIVITY),
                'moduleinstance'
            );
            if (!empty($modinfo->sections[$section->section]) && $section->uservisible) {
                foreach ($modinfo->sections[$section->section] as $modnumber) {
                    $mod = $modinfo->cms[$modnumber];
                    if (!empty($mod)) {
                        if ($onlyrelative && !in_array($mod->id, $completionactivities)) {
                            continue;
                        }
                        $cmcompletion = new cm_completion($mod);
                        if ($mod->is_visible_on_course_page() && $cmcompletion->get_completion_mode() != COMPLETION_TRACKING_NONE) {
                            $cache->set($key, "true");
                            break;
                        }
                    }
                }
            }

            if (!$cache->get($key)) {
                $cache->set($key, "false");
            }
        }
        return $cache->get($key);
    }


    /**
     * Get completion activities for a course (cached).
     *
     * @param int $courseid Course ID
     * @return array Array of module instances that are completion activities
     */
    private static function get_completion_activities($courseid) {
        if (!isset(self::$completionactivitiescache[$courseid])) {
            $course = get_course($courseid);
            $completioninfo = new \completion_info($course);
            $criteria = $completioninfo->get_criteria(COMPLETION_CRITERIA_TYPE_ACTIVITY);
            self::$completionactivitiescache[$courseid] = array_column($criteria, 'moduleinstance');
        }
        return self::$completionactivitiescache[$courseid];
    }

    /**
     * Find all the modules inside the given sections are completed by the logged in user.
     * If result is not true it will return the progress and current completion details of section.
     *
     * @param \section_info $section Section info data.
     * @param stdclass $course Course instance record.
     * @param \Course_modinfo $modinfo Course mod info.
     * @param bool $result True to only for REsult, False for current progress.
     * @param bool $onlyrelative
     * @return bool|array Result of section completion or Current progress data.
     */
    public static function is_section_completed($section, $course, $modinfo, $result = false, $onlyrelative = false) {
        global $USER;
        $completioninfo = new \completion_info($course);
        $completionactivities = self::get_completion_activities($course->id);
        $cmcompleted = 0;
        $totalmods = 0;
        $issectioncompletion = 0;
        // Section completion of the user, kept in the session (GitHub #76).
        $cachekey = "s_c_c_{$course->id}_s_{$section->id}_u_{$USER->id}";
        $cachedata = \format_designer\local\progresscache::get($course->id, $cachekey);
        if (!$cachedata) {
            if (!empty($modinfo->sections[$section->section]) && $section->uservisible) {
                foreach ($modinfo->sections[$section->section] as $modnumber) {
                    $mod = $modinfo->cms[$modnumber];
                    if (!empty($mod)) {
                        if ($onlyrelative && !in_array($mod->id, $completionactivities)) {
                            continue;
                        }
                        $cmcompletion = new cm_completion($mod);
                        if ($mod->is_visible_on_course_page() && $cmcompletion->get_completion_mode() != COMPLETION_TRACKING_NONE) {
                            $totalmods++;
                            $cmcompletionstate = $cmcompletion->get_completion_state();
                            if ($cmcompletionstate == COMPLETION_COMPLETE || $cmcompletionstate == COMPLETION_COMPLETE_PASS) {
                                $cmcompleted++;
                            }
                        }
                    }
                }
            }
            $cachedata = ['totalmods' => $totalmods, 'cmcompleted' => $cmcompleted];
            \format_designer\local\progresscache::set($course->id, $cachekey, $cachedata);
        }

        $totalmods = $cachedata['totalmods'];
        $cmcompleted = $cachedata['cmcompleted'];

        if ($totalmods) {
            $sectionprogress = $cmcompleted / $totalmods * 100;
            $issectioncompletion = true;
        } else {
            $sectionprogress = false;
        }

        if (isguestuser()) {
            $issectioncompletion = false;
        }

        $sectionprogresscomp = ($sectionprogress == 100) ? true : false;

        return ($result) ? $sectionprogresscomp : [
            $issectioncompletion,
            $sectionprogress,
            $sectionprogresscomp,
        ];
    }

    /**
     * Get area files available for backup.
     * @param string $structure Type of format module or section
     * @return null|array List of available fileareas
     */
    public static function get_file_areas($structure = 'module') {
        if (\format_designer\helper::has_pro()) {
            return \local_designer\options::get_file_areas($structure);
        } else {
            return [];
        }
    }

    /**
     * Get tool timetable due date for the module.
     *
     * @param cm_info $cm
     * @return int|bool Mod due date if available otherwiser returns false.
     */
    public static function timetool_duedate($cm) {
        global $USER, $DB;
        if (\format_designer\helper::timetable_installed()) {
            $courseid = $cm->course;
            $cmid = $cm->id ?? 0;

            // Bulk-load ALL timetable module records for this course in ONE query (on first access).
            if (!array_key_exists($courseid, self::$timetoolcache)) {
                self::$timetoolcache[$courseid] = [];
                $modinfo = get_fast_modinfo($courseid);
                $cmids = array_keys($modinfo->get_cms());
                if (!empty($cmids)) {
                    [$insql, $params] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cmid');
                    $records = $DB->get_records_select('tool_timetable_modules', "cmid $insql", $params);
                    foreach ($records as $record) {
                        self::$timetoolcache[$courseid][$record->cmid] = $record;
                    }
                }
            }

            if (isset(self::$timetoolcache[$courseid][$cmid])) {
                $record = self::$timetoolcache[$courseid][$cmid];

                // Cache time_management instance and enrolment data per course (avoids repeated queries).
                if (!isset(self::$timetoolcoursecache[$courseid])) {
                    $timemanagement = new \tool_timetable\time_management($courseid);
                    $userenrolments = $timemanagement->get_course_user_enrollment($USER->id, $courseid);
                    self::$timetoolcoursecache[$courseid] = [
                        'timemanagement' => $timemanagement,
                        'timestarted' => $userenrolments[0]['timestart'] ?? 0,
                        'timeended' => $userenrolments[0]['timeend'] ?? 0,
                    ];
                }

                $cached = self::$timetoolcoursecache[$courseid];
                $moduledates = $cached['timemanagement']->calculate_coursemodule_managedates(
                    $record,
                    $cached['timestarted'],
                    $cached['timeended']
                );
                return $moduledates['duedate'] ?? false;
            }
        }
        return false;
    }

    /**
     * Get default value for the course, section and module config.
     *
     * @param bool $issection
     * @return void
     */
    public static function get_default_options($issection = false) {
        global $DB, $PAGE;
        static $design;
        if ($design == null) {
            $formatdesign = (array) get_config('format_designer');
            $localdesign = (array) get_config('local_designer');
            $design = (object) array_merge($formatdesign, $localdesign);

            $design->bgimagestyle = [
                'size' => isset($design->bgimagestyle_size) ? $design->bgimagestyle_size : '',
                'size_adv' => isset($design->bgimagestyle_size_adv) ? $design->bgimagestyle_size_adv : '',
                'position' => isset($design->bgimagestyle_position) ? $design->bgimagestyle_position : '',
                'position_adv' => isset($design->bgimagestyle_position_adv) ? $design->bgimagestyle_position_adv : '',
                'repeat' => isset($design->bgimagestyle_repeat) ? $design->bgimagestyle_repeat : '',
                'repeat_adv' => isset($design->bgimagestyle_repeat_adv) ? $design->bgimagestyle_repeat_adv : '',
            ];

            $design->maskstyle = [
                'size' => isset($design->maskstyle_size) ? $design->maskstyle_size : '',
                'size_adv' => isset($design->maskstyle_size_adv) ? $design->maskstyle_size_adv : 0,
                'position' => isset($design->maskstyle_position) ? $design->maskstyle_position : '',
                'position_adv' => isset($design->maskstyle_position_adv) ? $design->maskstyle_position_adv : 0,
                'image' => isset($design->maskstyle_image) ? $design->maskstyle_image : '',
            ];

            $elements = ['icon', 'visits', 'calltoaction', 'title', 'description', 'modname', 'completionbadge'];
            foreach ($elements as $element) {
                $design->activityelements[$element] = isset($design->{'activityelements_' . $element})
                    ? $design->{'activityelements_' . $element} : '';
            }

            unset($design->sectiondesignerbackgroundimage);
        }
        return $design;
    }
}
