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
 * Training Pathways student dashboard block.
 *
 * Shows the current user their assigned training pathway(s) — colour-coded
 * progress bar, stage breakdown, target-date countdown, and a link to the
 * full view page. Gracefully hidden when local_trainingpathways is not installed
 * or the user has no assigned pathway.
 *
 * @package    block_trainingpathways
 * @copyright  2025 Essay Grader AI
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Block trainingpathways.
 *
 * @package    block_trainingpathways
 */
class block_trainingpathways extends block_base {
    /**
     * Init.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_trainingpathways');
    }

    /**
     * Applicable formats.
     */
    public function applicable_formats() {
        return [
            'my'             => true,
            'site'           => true,
            'course'         => true,
            'course-view'    => true,
            'mod'            => false,
        ];
    }

    /**
     * Has config.
     */
    public function has_config() {
        return false;
    }

    /**
     * Full name of a Training Pathways table.
     *
     * Training Pathways 1.1.1 renamed its tables from local_tp_* to local_trainingpathways_*;
     * older installs keep the old names.
     *
     * @param string $name Table name without its prefix, e.g. 'assignments'.
     * @return string
     */
    private static function tp(string $name): string {
        global $DB;
        static $prefix = null;
        if ($prefix === null) {
            $prefix = $DB->get_manager()->table_exists('local_trainingpathways_assignments') ?
                'local_trainingpathways_' : 'local_tp_';
        }
        return $prefix . $name;
    }

    /**
     * Get content.
     */
    public function get_content() {
        global $DB, $USER, $CFG;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->footer = '';

        // Guard: local_trainingpathways must be installed.
        if (!$DB->get_manager()->table_exists(self::tp('assignments'))) {
            $this->content->text = $this->render_empty(
                get_string('not_installed', 'block_trainingpathways'),
                '&#9888;'
            );
            return $this->content;
        }

        // Guard: user must have the view capability.
        $context = context_system::instance();
        if (
            !isloggedin() || isguestuser() ||
            !has_capability('local/trainingpathways:view', $context)
        ) {
            $this->content->text = '';
            return $this->content;
        }

        // Load user's assignments (active + completed).
        $assignments = $DB->get_records_sql(
            "SELECT a.*, p.name AS pathwayname, p.colour AS pathwaycolour, p.description AS pathwaydesc
               FROM {" . self::tp('assignments') . "} a
               JOIN {" . self::tp('pathways') . "} p ON p.id = a.pathwayid
              WHERE a.userid = :uid AND a.status IN ('active','completed')
              ORDER BY
                CASE WHEN a.status = 'active' THEN 0 ELSE 1 END,
                a.timeassigned DESC",
            ['uid' => (int)$USER->id]
        );

        if (empty($assignments)) {
            $this->content->text = $this->render_empty(
                get_string('no_pathway', 'block_trainingpathways'),
                '&#127775;'
            );
            return $this->content;
        }

        // Render one card per assignment.
        $this->page->requires->css('/blocks/trainingpathways/styles.css');

        $html = '';
        foreach ($assignments as $assignment) {
            $html .= $this->render_pathway_card($assignment);
        }

        $this->content->text = $html;
        return $this->content;
    }

    // Private helpers.

    /**
     * Render a compact card for one pathway assignment.
     *
     * @param stdClass $a
     * @return string
     */
    private function render_pathway_card(stdClass $a): string {
        global $DB;

        $colour    = $this->colour_hex($a->pathwaycolour);
        $viewurl   = (new moodle_url(
            '/local/trainingpathways/view.php',
            ['assignmentid' => $a->id]
        ))->out();

        // Progress: count required tasks done vs. total required.
        $totalrequired = (int)$DB->count_records_sql(
            "SELECT COUNT(t.id)
               FROM {" . self::tp('tasks') . "} t
               JOIN {" . self::tp('stages') . "} s ON s.id = t.stageid
              WHERE s.pathwayid = :pid AND t.required = 1",
            ['pid' => $a->pathwayid]
        );
        $donerequired = 0;
        if ($totalrequired > 0) {
            $donerequired = (int)$DB->count_records_sql(
                "SELECT COUNT(p.id)
                   FROM {" . self::tp('progress') . "} p
                   JOIN {" . self::tp('tasks') . "}    t ON t.id = p.taskid
                   JOIN {" . self::tp('stages') . "}   s ON s.id = t.stageid
                  WHERE p.assignmentid = :aid AND p.status = 'complete' AND t.required = 1",
                ['aid' => $a->id]
            );
        }
        $percent = ($totalrequired > 0) ? (int)round($donerequired / $totalrequired * 100) : 0;

        // Stages with per-stage done/total counts.
        $stages = $DB->get_records(
            self::tp('stages'),
            ['pathwayid' => $a->pathwayid],
            'sortorder ASC'
        );

        // Build progress map for this assignment.
        $progressrows = $DB->get_records(self::tp('progress'), ['assignmentid' => $a->id]);
        $progressmap  = [];
        foreach ($progressrows as $pr) {
            $progressmap[$pr->taskid] = $pr->status;
        }

        // Badge.
        $iscomplete  = ($a->status === 'completed');
        $badgeclass  = $iscomplete ? 'complete' : 'active';
        $badgelabel  = $iscomplete
            ? get_string('completed_badge', 'block_trainingpathways')
            : get_string('active_badge', 'block_trainingpathways');

        // Target date.
        $targethtml = '';
        if ($a->targetdate && !$iscomplete) {
            $diff = (int)(($a->targetdate - time()) / 86400);
            if ($diff < 0) {
                $targethtml = '<div class="tp-block-target overdue">&#9888; '
                    . get_string('days_overdue', 'block_trainingpathways', abs($diff))
                    . '</div>';
            } else {
                $targethtml = '<div class="tp-block-target ok">&#128197; '
                    . get_string('days_remaining', 'block_trainingpathways', $diff)
                    . '</div>';
            }
        }

        // Stage mini-list (max 5 shown to keep block compact).
        $stagelisthtml = '';
        if (!empty($stages)) {
            $stagelisthtml .= '<ul class="tp-block-stages">';
            $shown = 0;
            foreach ($stages as $stage) {
                if ($shown >= 5) {
                    $remaining = count($stages) - $shown;
                    $morestages = $remaining === 1
                        ? get_string('more_stage', 'block_trainingpathways')
                        : get_string('more_stages', 'block_trainingpathways', $remaining);
                    $stagelisthtml .= '<li class="tp-block-stage-row" style="color:#868e96;font-style:italic">'
                        . $morestages . '</li>';
                    break;
                }
                $tasks = $DB->get_records(self::tp('tasks'), ['stageid' => $stage->id]);
                $stagedone  = 0;
                $stagetotal = count($tasks);
                foreach ($tasks as $task) {
                    if (isset($progressmap[$task->id]) && $progressmap[$task->id] === 'complete') {
                        $stagedone++;
                    }
                }
                $stagestatus = 'notstarted';
                if ($stagedone > 0 && $stagedone >= $stagetotal) {
                    $stagestatus = 'complete';
                } else if ($stagedone > 0) {
                    $stagestatus = 'inprogress';
                }
                $stagelisthtml .= '<li class="tp-block-stage-row">'
                    . '<span class="tp-block-stage-dot ' . $stagestatus . '"></span>'
                    . '<span class="tp-block-stage-name">' . s($stage->name) . '</span>'
                    . '<span class="tp-block-stage-count">' . $stagedone . '/' . $stagetotal . '</span>'
                    . '</li>';
                $shown++;
            }
            $stagelisthtml .= '</ul>';
        }

        // Completed banner.
        $completebanner = '';
        if ($iscomplete) {
            $completebanner = '<div class="tp-block-complete-banner">&#10003; '
                . get_string('pathway_complete', 'block_trainingpathways') . '</div>';
        }

        return '
<div class="tp-block-card">
  <div class="tp-block-stripe" style="background:' . s($colour) . '"></div>
  <div class="tp-block-body">
    <div class="tp-block-title-row">
      <div class="tp-block-name">' . s($a->pathwayname) . '</div>
      <span class="tp-block-badge ' . $badgeclass . '">' . $badgelabel . '</span>
    </div>
    ' . $targethtml . '
    <div class="tp-block-progress-label">
      <strong>' . get_string('overall_progress', 'block_trainingpathways') . '</strong>
      <span>' . get_string('tasks_complete', 'block_trainingpathways', (object)['done' => $donerequired,
        'total' => $totalrequired]) . '</span>
    </div>
    <div class="tp-block-progress-wrap">
      <div class="tp-block-progress-bar"
           style="width:' . $percent . '%;background:' . s($colour) . '"></div>
    </div>
    ' . $stagelisthtml . '
    ' . $completebanner . '
    <a href="' . $viewurl . '" class="tp-block-btn">'
        . get_string('view_full', 'block_trainingpathways') . '</a>
  </div>
</div>';
    }

    /**
     * Render a centred empty / info state.
     *
     * @param string $message
     * @param string $icon
     * @return string
     */
    private function render_empty(string $message, string $icon = '&#127775;'): string {
        return '<div class="tp-block-empty">'
            . '<span class="tp-block-empty-icon">' . $icon . '</span>'
            . s($message)
            . '</div>';
    }

    /**
     * Map colour name to hex value (mirrors local_trainingpathways_colour_class).
     *
     * @param string $colour
     * @return string
     */
    private function colour_hex(string $colour): string {
        $map = [
            'blue'   => '#1565c0',
            'green'  => '#2e7d32',
            'red'    => '#c62828',
            'orange' => '#e65100',
            'purple' => '#6a1b9a',
            'teal'   => '#00695c',
            'indigo' => '#283593',
            'pink'   => '#880e4f',
        ];
        return $map[$colour] ?? '#1565c0';
    }
}
