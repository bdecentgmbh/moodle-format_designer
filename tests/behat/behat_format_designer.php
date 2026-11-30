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
 * Behat Designer course format steps definitions.
 *
 * @package    format_designer
 * @category   test
 * @copyright  2020 bdecent gmbh <https://bdecent.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode,
Behat\Mink\Exception\DriverException,
Behat\Mink\Exception\ExpectationException;

/**
 * Designer course format steps definitions.
 *
 * @package    format_designer
 * @category   test
 * @copyright  2021 bdecent gmbh <https://bdecent.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_format_designer extends behat_base {
    /**
     * Go to editing section layout for specified section number and layout type.
     * You need to be in the course page and on editing mode.
     *
     * @Given /^I edit the section "(?P<section_number>\d+)" to layout "(?P<layout_name_string>(?:[^"]|\\")*)"$/
     * @param int $sectionnumber
     * @param string $layouttype
     */
    public function i_edit_the_section_layout($sectionnumber, $layouttype) {
        // If javascript is on, link is inside a menu.
        global $CFG;
        // Lower 4.3.
        if ($CFG->version < 2023092300) {
            if ($this->running_javascript()) {
                $this->i_open_section_layout_edit_menu($sectionnumber);
            }

            // We need to know the course format as the text strings depends on them.
            if (get_string_manager()->string_exists($layouttype, 'format_designer')) {
                $strlayout = get_string($layouttype, 'format_designer');
            } else {
                $strlayout = get_string('link', 'format_designer');
            }
            $xpath = $this->execute("behat_course::section_exists", $sectionnumber);
            $xpath .= "/descendant::div[contains(@id, 'section-designer-action')]/descendant::
                div[contains(@class, 'dropdown-menu')]";
            // Click on layout link.
            $this->execute(
                'behat_general::i_click_on_in_the',
                [$strlayout, "link", $this->escape($xpath), "xpath_element"]
            );
        } else {
            $this->execute('behat_course::i_open_section_edit_menu', [$sectionnumber]);
            $actionmenu = "Section Layout > " . get_string($layouttype, 'format_designer');
            $this->execute('behat_action_menu::i_choose_in_the_open_action_menu', [$actionmenu]);
            $this->execute('behat_general::reload', []);
        }
    }

    /**
     * Check that heroactivity position.
     *
     * @Given /^I check heroactivity position "(?P<name>(?:[^"]|\\")*)" "(?P<pos>(?:[^"]|\\")*)"$/
     * @param string $name
     * @param string $pos
     * @throws ExpectationException
     */
    public function i_check_heroactivity_position($name, $pos): void {
        $script = "
            return (function() {
                var val = document.querySelector('.secondary-navigation ul.more-nav > li:nth-child($pos) a').textContent;
                return val.trim();
            })();
        ";
        $config = $this->evaluate_script($script);
        if (strpos($config, $name) === false) {
            throw new ExpectationException("Doesn't working correct $config", $this->getSession());
        }
    }

    /**
     * Check that heroactivity position.
     *
     * @Given /^I check heroactivity not in the position "(?P<name>(?:[^"]|\\")*)" "(?P<pos>(?:[^"]|\\")*)"$/
     * @param string $name
     * @param string $pos
     * @throws ExpectationException
     */
    public function i_check_heroactivity_not_in_the_position($name, $pos): void {
        $script = "
            return (function() {
                var val = document.querySelector('.secondary-navigation ul.more-nav > li:nth-child($pos) a').textContent;
                return val.trim();
            })();
        ";
        $config = $this->evaluate_script($script);
        if (strpos($config, $name) !== false) {
            throw new ExpectationException("Doesn't working correct $config", $this->getSession());
        }
    }

    /**
     * Skips the scenario when the Designer Pro code is present, for behaviour of Designer Basic.
     *
     * @Given /^Designer Pro is not installed$/
     */
    public function designer_pro_is_not_installed(): void {
        if (array_key_exists('designer', \core_component::get_plugin_list('local'))) {
            throw new \Moodle\BehatExtension\Exception\SkippedException('Designer Pro is installed.');
        }
    }

    /**
     * Skips the scenario without the Designer Pro code, for features of Designer Pro.
     *
     * @Given /^Designer Pro is installed$/
     */
    public function designer_pro_is_installed(): void {
        if (!array_key_exists('designer', \core_component::get_plugin_list('local'))) {
            throw new \Moodle\BehatExtension\Exception\SkippedException('Designer Pro is not installed.');
        }
    }

    /**
     * Checks that the visible elements sit in one row, e.g. the items of the secondary navigation.
     *
     * @Then /^the visible "(?P<selector>(?:[^"]|\\")*)" css elements should be in one row$/
     * @param string $selector CSS selector of the elements.
     */
    public function visible_css_elements_should_be_in_one_row(string $selector): void {
        $this->find('css', $selector);
        $tops = $this->evaluate_script('return Array.from(document.querySelectorAll(' . json_encode($selector) . '))' .
            '.filter(e => e.getClientRects().length).map(e => Math.round(e.getBoundingClientRect().top));');
        if (count(array_unique($tops)) > 1) {
            $message = sprintf(
                'The %d visible elements are in %d rows (tops %s)',
                count($tops),
                count(array_unique($tops)),
                implode(', ', $tops)
            );
            throw new ExpectationException($message, $this->getSession());
        }
    }

    /**
     * Checks that nothing else is painted over the visible elements, e.g. the items of an open dropdown menu.
     *
     * @Then /^the visible "(?P<selector>(?:[^"]|\\")*)" css elements should not be covered by other elements$/
     * @param string $selector CSS selector of the elements.
     */
    public function visible_css_elements_should_not_be_covered(string $selector): void {
        $this->find('css', $selector);
        // For each visible element, what the browser shows in its middle when it isn't the element itself.
        $covered = $this->evaluate_script('return (() => {
            const elements = Array.from(document.querySelectorAll(' . json_encode($selector) . '))
                .filter(e => e.getClientRects().length);
            elements[elements.length - 1].scrollIntoView({block: "center"});
            return elements.map(element => {
                const rect = element.getBoundingClientRect();
                const hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
                if (!hit || element.contains(hit)) {
                    return "";
                }
                const owner = hit.closest("li.activity, li.section");
                return element.textContent.trim() + ": " + hit.tagName.toLowerCase() +
                    (owner ? " in #" + owner.id : "");
            }).filter(text => text);
        })();');
        if ($covered) {
            throw new ExpectationException('Covered: ' . implode('; ', $covered), $this->getSession());
        }
    }

    /**
     * Checks that the open drawers and the drawer toggle buttons are beside an element, e.g. the course content.
     *
     * They are fixed on the screen, so only their horizontal position counts: what scrolls below them is covered.
     *
     * @Then /^the "(?P<selector>(?:[^"]|\\")*)" css element should be clear of the drawers$/
     * @param string $selector CSS selector of the element.
     */
    public function css_element_should_be_clear_of_the_drawers(string $selector): void {
        $this->find('css', $selector);
        $overlaps = $this->evaluate_script('return (() => {
            const visible = e => e.getClientRects().length && getComputedStyle(e).visibility !== "hidden";
            const element = Array.from(document.querySelectorAll(' . json_encode($selector) . ')).find(visible);
            const box = element.getBoundingClientRect();
            return Array.from(document.querySelectorAll(".drawer.show, .drawer-toggles .drawer-toggler .btn"))
                .filter(visible)
                .filter(other => {
                    const rect = other.getBoundingClientRect();
                    return rect.width > 0 && rect.height > 0 &&
                        Math.min(box.right, rect.right) - Math.max(box.left, rect.left) > 0.5;
                })
                .map(other => {
                    const rect = other.getBoundingClientRect();
                    const toggle = other.closest(".drawer-toggler");
                    const name = other.id || (toggle ? toggle.className : other.className);
                    return name + " (" + Math.round(rect.left) + "-" + Math.round(rect.right) + ")";
                });
        })();');
        if ($overlaps) {
            $message = '"' . $selector . '" is below: ' . implode('; ', $overlaps);
            throw new ExpectationException($message, $this->getSession());
        }
    }

    /**
     * I set the completion.
     *
     * @Given /^I set the designer manual completion$/
     */
    public function i_set_the_manual_completion() {
        global $CFG;
        if ($CFG->version < 2023092300) {
            $this->execute("behat_forms::i_set_the_field_to", ['completion', 1]);
        } else {
            $this->execute("behat_forms::i_set_the_field_to", ['Students must manually mark the activity as done', 1]);
        }
    }

    /**
     * I set the completion expected.
     *
     * @Given /^I set the designer completion expected "(?P<value>(?:[^"]|\\")*)"$/
     * @param string $value
     */
    public function i_set_completion_expected($value) {
        global $CFG;
        if ($CFG->version < 2023092300) {
            $this->execute("behat_forms::i_set_the_field_to", ['Expect completed on', $value]);
        } else {
            $this->execute("behat_forms::i_set_the_field_to", ['Set reminder in Timeline', $value]);
        }
    }

    /**
     * Opens a section edit menu if it is not already opened.
     *
     * @Given /^I open section layout "(?P<section_number>\d+)" edit menu$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param string $sectionnumber
     */
    public function i_open_section_layout_edit_menu($sectionnumber) {
        if (!$this->running_javascript()) {
            throw new DriverException('Section layout edit menu not available when Javascript is disabled');
        }

        // Wait for section to be available, before clicking on the menu.
        $this->execute("behat_course::i_wait_until_section_is_available", $sectionnumber);

        // If it is already opened we do nothing.
        $xpath = "//li[@id='section-" . $sectionnumber . "']";
        $xpath .= "/descendant::div[contains(@id, 'section-designer-action')]/descendant::
        button[contains(@data-toggle, 'dropdown')]";
        $exception = new ExpectationException('Section "' . $sectionnumber . '" was not found', $this->getSession());
        $menu = $this->find('xpath', $xpath, $exception);
        $menu->click();
        $this->execute("behat_course::i_wait_until_section_is_available", $sectionnumber);
    }

    /**
     * Check the section layout.
     *
     * @Given /^I check the section "(?P<section_number>\d+)" to layout "(?P<layout_name_string>(?:[^"]|\\")*)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param int $sectionnumber
     * @param string $layouttype
     */
    public function i_check_the_section_layout($sectionnumber, $layouttype) {
        $layoutclass = "$layouttype-layout";
        $xpath = "//li[@id='section-" . $sectionnumber . "']";
        $xpath .= "/descendant::ul[contains(@class, 'designer-section-content') and contains(@class, '" . $layoutclass . "')]";
        $exception = new ExpectationException('Section "' . $sectionnumber . '" was not change the layout "'
        . $layouttype . '"', $this->getSession());
        $this->find('xpath', $xpath, $exception);
    }

    /**
     * Check the activity completion element for designer format.
     *
     * @Given /^I check the activity "(?P<activiyt_idendifier>(?:[^"]|\\")*)" to element "(?P<element_string>(?:[^"]|\\")*)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param string $activityidendifier
     * @param string $element
     */
    public function i_check_the_activity_element($activityidendifier, $element) {
        $xpath = $this->get_activity_idendifier_slug($activityidendifier);
        $xpath .= $element;
        $exception = new ExpectationException(
            'Module "' . $activityidendifier . '" was does not correct completion ',
            $this->getSession()
        );
        $this->find('xpath', $xpath, $exception);
    }

    /**
     * Check the activity completion element for designer format.
     *
     * @Given /^I click on activity "(?P<activiyt_idendifier>(?:[^"]|\\")*)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param string $activityidendifier
     */
    public function i_click_on_activity($activityidendifier) {
        $xpath = $this->get_activity_idendifier_slug($activityidendifier);
        $xpath .= "/descendant::div[contains(@class, 'activityinstance')]/descendant::span[contains(@class, 'instancename')]";
        $exception = new ExpectationException('Click for "' . $activityidendifier . '" was not found', $this->getSession());
        $menu = $this->find('xpath', $xpath, $exception);
        $menu->click();
    }

    /**
     * Click the section header.
     *
     * @Given /^I click on section header "(?P<section_number>\d+)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param int $sectionnum
     */
    public function i_click_on_section_header($sectionnum) {
        $xpath = "//li[@id='section-" . $sectionnum . "']";
        $xpath .= "/descendant::div[contains(@class, 'section-header-content')]";
        $exception = new ExpectationException('Click for section"' . $sectionnum . '" header was not found', $this->getSession());
        $menu = $this->find('xpath', $xpath, $exception);
        $menu->click();
    }

    /**
     * Check the section is expanded.
     * @Given /^I click on section expanded "(?P<section_number>\d+)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param int $sectionnumber
     */
    public function i_check_section_expanded($sectionnumber) {
        $xpath = "//li[@id='section-" . $sectionnumber . "']";
        $xpath .= "/descendant::div[contains(@class, 'section-header-content') and contains(@data-toggle, 'collapse')]";
        $exception = "";
        $this->find('xpath', $xpath, $exception);
    }

    /**
     * Check the section is collapsed.
     * @Given /^I click on section collapsed "(?P<section_number>\d+)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param int $sectionnumber
     */
    public function i_check_section_collapsed($sectionnumber) {
        $xpath = "//li[@id='section-" . $sectionnumber . "']";
        $xpath .= "/descendant::div[contains(@class, 'section-header-content')
        and contains(@class, 'collapse') and contains(@data-toggle, 'collapse')]";
        $exception = "";
        $this->find('xpath', $xpath, $exception);
    }

    /**
     * Check the activity completion info for designer format.
     *
     * @Given /^I should see designerinfo "(?P<acti_id>(?:[^"]|\\")*)" "(?P<com_info>(?:[^"]|\\")*)" "(?P<Dur_info>(?:[^"]|\\")*)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param string $activityidendifier
     * @param string $completioninfo
     * @param string $duration
     */
    public function i_should_see_activity_completioninfo($activityidendifier, $completioninfo, $duration) {
        $xpath = $this->get_activity_idendifier_slug($activityidendifier);
        $durationinfo = behat_context_helper::escape($duration);
        $completioninfo .= str_replace("'", "", $durationinfo);
        $xpath .= "/descendant::div[contains(@class, 'completion-info')]/descendant::
        span[contains(., '" . $completioninfo . "')]";
        $exception = new ExpectationException(
            'Completion info for "' . $activityidendifier . '" was not found',
            $this->getSession()
        );
        $this->find('xpath', $xpath, $exception);
    }

    /**
     * Manual completion for designer format.
     *
     * @Given /^I toggle assignment manual completion designer "(?P<acti_id>(?:[^"]|\\")*)" "(?P<acti_type>(?:[^"]|\\")*)"$/
     * @throws DriverException The step is not available when Javascript is disabled
     * @param string $activityname
     * @param string $activityidendifier
     */
    public function i_toggle_assignment_manual_completion_designer($activityname, $activityidendifier) {
        global $CFG;
            // Moodle-3.11 and above.
        $this->i_click_on_activity($activityidendifier);
        $this->execute("behat_completion::toggle_the_manual_completion_state", [$activityname]);
        $this->execute("behat_completion::manual_completion_button_displayed_as", [$activityname, "Done"]);
    }

    /**
     * Get activity xpath selector
     *
     * @param string $activityidendifier
     * @return string activity selector xpath
     */
    public function get_activity_idendifier_slug($activityidendifier) {
        $cm = $this->get_course_module_for_identifier($activityidendifier);
        if (!$cm) {
            throw new Exception('The specified activity with idnumber "' . $activityidendifier . '" does not exist');
        }
        $moduleid = "module-" . $cm->id;
        $xpath = "//li[@id='" . $moduleid . "']";
        $exception = new ExpectationException(
            'Activity idendifier "' . $activityidendifier . '" was not found',
            $this->getSession()
        );
        $this->find('xpath', $xpath, $exception);
        return $xpath;
    }

    /**
     * Turns block editing mode on.
     * @Given I switch block editing mode on
     * @Given I turn block editing mode on
     */
    public function i_turn_block_editing_mode_on() {
        global $CFG;
        $this->execute('behat_forms::i_set_the_field_to', [get_string('editmode'), 1]);
        if (!$this->running_javascript()) {
            $this->execute('behat_general::i_click_on', [
                get_string('setmode', 'core'),
                'button',
            ]);
        }
    }

    /**
     * Turns block editing mode on.
     * @Given I check the designer section general section
     */
    public function i_check_the_designer_section_general_section() {
        global $CFG;
        $this->execute('behat_forms::the_field_matches_value', ["Section name", ""]);
        $this->execute('behat_general::assert_page_contains_text', ["General"]);
    }

    /**
     * Starts dragging an activity and moves it over another element, without dropping it.
     *
     * Uses the browser's drag and drop events, as a mouse drag would: the course editor then marks the drop position.
     *
     * @When /^I drag "(?P<activity>(?:[^"]|\\")*)" activity over "(?P<target>(?:[^"]|\\")*)" "(?P<selectortype>[^"]*)"$/
     * @param string $activity Name of the activity to drag.
     * @param string $target Element to drag it over.
     * @param string $selectortype Selector type of the element.
     */
    public function i_drag_activity_over(string $activity, string $target, string $selectortype): void {
        $source = $this->get_selected_node('activity', $activity);
        $over = $this->get_selected_node($selectortype, $target);
        $this->execute_script('(() => {
            const source = document.evaluate(' . json_encode($source->getXpath()) . ', document, null,
                XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;
            const over = document.evaluate(' . json_encode($over->getXpath()) . ', document, null,
                XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;
            const dataTransfer = new DataTransfer();
            const fire = (element, type) => element.dispatchEvent(
                new DragEvent(type, {bubbles: true, cancelable: true, dataTransfer: dataTransfer}));
            fire(source, "dragstart");
            fire(over, "dragenter");
            fire(over, "dragover");
            window.formatDesignerDrag = {source: source, over: over, dataTransfer: dataTransfer};
        })();');
    }

    /**
     * Checks that the drop position line is shown before or after an activity while an activity is dragged.
     *
     * @Then /^the drop position should be shown (?P<position>before|after) "(?P<activity>(?:[^"]|\\")*)" activity$/
     * @param string $position "before" (core's drop-up) or "after" (core's drop-down, the end of a section).
     * @param string $activity Name of the activity.
     */
    public function drop_position_should_be_shown(string $position, string $activity): void {
        $node = $this->get_selected_node('activity', $activity);
        $class = ($position == 'before') ? 'drop-up' : 'drop-down';
        $line = $this->evaluate_script('return (() => {
            const activity = document.evaluate(' . json_encode($node->getXpath()) . ', document, null,
                XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue.closest("li.activity");
            if (!activity.classList.contains(' . json_encode($class) . ')) {
                return "no " + ' . json_encode($class) . ' + " class";
            }
            const style = getComputedStyle(activity, "::after");
            const width = parseFloat(style.width) || 0;
            const height = parseFloat(style.height) || 0;
            if (style.content === "none" || style.display === "none" || style.visibility !== "visible" ||
                    width < 2 || height < 2 || style.backgroundColor === "rgba(0, 0, 0, 0)") {
                return "no visible line (" + style.content + ", " + width + "x" + height + ", " + style.backgroundColor + ")";
            }
            return "";
        })();');
        if ($line !== '') {
            throw new ExpectationException(
                "The drop position isn't shown {$position} \"{$activity}\": {$line}",
                $this->getSession()
            );
        }
    }

    /**
     * Drops the activity that is being dragged where it is.
     *
     * @When /^I drop the dragged activity$/
     */
    public function i_drop_the_dragged_activity(): void {
        $this->execute_script('(() => {
            const drag = window.formatDesignerDrag;
            const fire = (element, type) => element.dispatchEvent(
                new DragEvent(type, {bubbles: true, cancelable: true, dataTransfer: drag.dataTransfer}));
            fire(drag.over, "drop");
            fire(drag.source, "dragend");
        })();');
        $this->wait_for_pending_js();
    }

    /**
     * Select an activity from the activity chooser, handling differences between Moodle versions.
     *
     * In Moodle 5.1+, after clicking the activity link, an additional "Add selected activity" button
     * must be clicked to confirm the selection.
     *
     * @Given /^I select "(?P<activity>(?:[^"]|\\")*)" activity from the activity chooser$/
     * @param string $activity The activity name (e.g., "Forum", "Assignment")
     */
    public function i_select_activity_from_the_activity_chooser(string $activity): void {
        global $CFG;

        $this->execute('behat_general::i_click_on_in_the', [
            "Add a new $activity", "link",
            "Add an activity or resource", "dialogue",
        ]);

        // Moodle 5.1+ requires an additional confirmation button click.
        if ($CFG->branch >= 501) {
            $this->execute('behat_general::i_click_on_in_the', [
                "Add selected activity", "button",
                "Add an activity or resource", "dialogue",
            ]);
        }
    }

    /**
     * Checks that the visible elements in the same row have the same height, e.g. the section cards of a course.
     *
     * @Then /^the visible "(?P<selector>(?:[^"]|\\")*)" css elements in a row should have the same height$/
     * @param string $selector CSS selector of the elements.
     */
    public function visible_css_elements_in_a_row_should_have_the_same_height(string $selector): void {
        $this->find('css', $selector);
        $boxes = $this->evaluate_script('return Array.from(document.querySelectorAll(' . json_encode($selector) . '))' .
            '.filter(e => e.getClientRects().length).map(e => { const r = e.getBoundingClientRect(); ' .
            'return [Math.round(r.top), Math.round(r.height)]; });');
        $rows = [];
        foreach ($boxes as [$top, $height]) {
            $rows[$top][] = $height;
        }
        if (count($rows) == count($boxes)) {
            throw new ExpectationException('No two of the ' . count($boxes) . ' elements are in one row', $this->getSession());
        }
        foreach ($rows as $top => $heights) {
            if (max($heights) - min($heights) > 1) {
                $message = sprintf('The elements of the row at %dpx have the heights %s', $top, implode(', ', $heights));
                throw new ExpectationException($message, $this->getSession());
            }
        }
    }

    /**
     * Checks that the visible elements have the same width, e.g. the activities of a section in a list.
     *
     * @Then /^the visible "(?P<selector>(?:[^"]|\\")*)" css elements should have the same width$/
     * @param string $selector CSS selector of the elements.
     */
    public function visible_css_elements_should_have_the_same_width(string $selector): void {
        $this->find('css', $selector);
        $widths = $this->evaluate_script('return Array.from(document.querySelectorAll(' . json_encode($selector) . '))' .
            '.filter(e => e.getClientRects().length).map(e => Math.round(e.getBoundingClientRect().width));');
        if (count($widths) < 2) {
            throw new ExpectationException('Fewer than two visible elements match ' . $selector, $this->getSession());
        }
        if (max($widths) - min($widths) > 1) {
            $message = sprintf('The elements have the widths %s', implode(', ', $widths));
            throw new ExpectationException($message, $this->getSession());
        }
    }
}
