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

/**
 * Cache of the progress of the current user in a course: course progress, section completion, due activities.
 *
 * The values belong to one user, so they are kept in the session cache `userprogress` and end with the session. They
 * aren't kept in the application cache, where they would stay after the user is deleted (GitHub #76).
 *
 * Changes of other users can't clear the session cache of a user, e.g. a teacher who overrides the completion of a
 * student. Each value therefore carries the revision of its course, which every change that affects progress replaces.
 * The revision is kept in the application cache under the course id; it contains no user data. Values of an old
 * revision are calculated again.
 *
 * @package    format_designer
 * @copyright  2026 bdecent gmbh <https://bdecent.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progresscache {
    /** @var string Key prefix of the course revisions in the application cache, followed by the course id. */
    const REVISION_PREFIX = 'u_p_r';

    /**
     * A cached value, if it was cached for the current revision of the course.
     *
     * @param int $courseid Course id.
     * @param string $key Key of the value.
     * @return mixed The value, or false if there is none for the current revision.
     */
    public static function get(int $courseid, string $key) {
        $entry = self::cache()->get($key);
        if (!is_array($entry) || !array_key_exists('revision', $entry) || $entry['revision'] !== self::revision($courseid)) {
            return false;
        }
        return $entry['data'];
    }

    /**
     * Cache a value for the current revision of the course.
     *
     * @param int $courseid Course id.
     * @param string $key Key of the value.
     * @param mixed $data The value.
     * @return void
     */
    public static function set(int $courseid, string $key, $data): void {
        self::cache()->set($key, ['revision' => self::revision($courseid), 'data' => $data]);
    }

    /**
     * Make the cached progress of all users in the course outdated.
     *
     * @param int $courseid Course id.
     * @return void
     */
    public static function invalidate(int $courseid): void {
        \format_designer\helper::get_cache_object()->set(self::REVISION_PREFIX . $courseid, self::new_revision());
    }

    /**
     * The current revision of the course, created if the course has none yet.
     *
     * @param int $courseid Course id.
     * @return string
     */
    protected static function revision(int $courseid): string {
        $cache = \format_designer\helper::get_cache_object();
        $revision = $cache->get(self::REVISION_PREFIX . $courseid);
        if (!is_string($revision) || $revision === '') {
            // A new revision, e.g. after the caches were purged: values cached before don't match it.
            $revision = self::new_revision();
            $cache->set(self::REVISION_PREFIX . $courseid, $revision);
        }
        return $revision;
    }

    /**
     * A new revision, different from the revisions before.
     *
     * @return string
     */
    protected static function new_revision(): string {
        return random_string(16);
    }

    /**
     * The session cache of the progress values.
     *
     * @return \cache
     */
    protected static function cache(): \cache {
        return \cache::make('format_designer', 'userprogress');
    }
}
