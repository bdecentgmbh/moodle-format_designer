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

namespace format_designer;

use format_designer\cache\loader_trait;

/**
 * Tests for cache invalidation across different cache stores.
 *
 * @package    format_designer
 * @copyright  2026 Catalyst IT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_designer\cache\loader_trait
 */
final class cache_loader_test extends \basic_testcase {
    public function test_non_searchable_store_is_purged(): void {
        $cache = new cache_loader_test_double(new \stdClass());

        $cache->delete_vaild_section_completed_cache(7, 3);
        $cache->delete_prerequisites_courses();
        $cache->delete_course_progress_uncompletion_criteria(7, 4);

        $this->assertSame(3, $cache->purges);
        $this->assertSame([], $cache->deleted);
    }

    public function test_searchable_store_deletes_matching_keys(): void {
        $store = new class implements \cache_is_searchable {
            public function find_all() {
                return ['v_s_c_c_7_s_3-suffix', 'v_s_c_c_7_s_4-suffix', 'data_prereq_main_c2-suffix'];
            }

            public function find_by_prefix($prefix) {
                return array_values(array_filter($this->find_all(), fn($key) => str_starts_with($key, $prefix)));
            }
        };
        $cache = new cache_loader_test_double($store);

        $cache->delete_vaild_section_completed_cache(7, 3);
        $cache->delete_prerequisites_courses();
        $cache->delete_course_progress_uncompletion_criteria(7, 4);

        $this->assertSame(0, $cache->purges);
        $this->assertSame(['v_s_c_c_7_s_3', 'data_prereq_main_c2'], $cache->deleted);
    }

    public function test_stacked_stores_are_purged(): void {
        $store = new class implements \cache_is_searchable {
            public function find_all() {
                return [];
            }

            public function find_by_prefix($prefix) {
                return [];
            }
        };
        $cache = new cache_loader_test_double($store, true);

        $cache->delete_vaild_section_completed_cache(7);

        $this->assertSame(1, $cache->purges);
        $this->assertSame([], $cache->deleted);
    }
}

/**
 * Minimal cache loader for exercising the invalidation trait.
 *
 * @package format_designer
 */
class cache_loader_test_double {
    use loader_trait;

    public int $purges = 0;
    public array $deleted = [];

    public function __construct(private object $store, private bool $stacked = false) {
    }

    protected function get_store(): object {
        return $this->store;
    }

    protected function get_loader(): bool {
        return $this->stacked;
    }

    public function purge(): bool {
        $this->purges++;
        return true;
    }

    public function delete_many(array $keys): int {
        array_push($this->deleted, ...$keys);
        return count($keys);
    }
}
