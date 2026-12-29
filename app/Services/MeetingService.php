<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use DateTime;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class MeetingService
{
    public const TIMEZONE = 'Asia/Karachi';
    public const TIMEZONE_LABEL = 'Asia/Karachi (PKT)';

    private static ?bool $tablesReady = null;
    private static ?bool $multiClassReady = null;

    /**
     * Safely verify without running DDL whether base meeting management tables exist.
     */
    public static function tablesExist(): bool
    {
        if (self::$tablesReady !== null) {
            return self::$tablesReady;
        }
        try {
            $cnt = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name IN ('supervisor_meetings', 'meeting_targets', 'meeting_participants', 'meeting_history', 'meeting_notes')"
            );
            self::$tablesReady = ($cnt >= 5);
        } catch (\Throwable $e) {
            self::$tablesReady = false;
        }
        return self::$tablesReady;
    }

    /**
     * Safely check without running DDL whether migration 041 multi-class support is applied.
     */
    public static function hasMultiClassSupport(): bool
    {
        if (self::$multiClassReady !== null) {
            return self::$multiClassReady;
        }
        try {
            $tbl = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'meeting_classes'"
            );
            $col = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'supervisor_meetings' AND column_name = 'department_id'"
            );
            self::$multiClassReady = ($tbl >= 1 && $col >= 1);
        } catch (\Throwable $e) {
            self::$multiClassReady = false;
        }
        return self::$multiClassReady;
    }

    public static function resetSchemaCache(): void
    {
        self::$tablesReady = null;
        self::$multiClassReady = null;
    }

    /**
     * Check whether supervisor is authorized to schedule meetings in at least one active class.
     */
    public static function canScheduleMeetings(int $supervisorId): bool
    {
        if ($supervisorId <= 0) {
            return false;
        }

        $primaryCnt = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ? AND `status` = 'active'",
            [$supervisorId]
        );
        if ($primaryCnt > 0) {
            return true;
        }

        try {
            $coClasses = Database::fetchAll(
                "SELECT cs.`class_id`
                 FROM `class_supervisors` cs
                 JOIN `fyp_classes` fc ON fc.`id` = cs.`class_id`
                 WHERE cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor'
                   AND cs.`status` = 'active' AND fc.`status` = 'active'",
                [$supervisorId]
            );
            foreach ($coClasses as $c) {
                if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, (int)$c['class_id'], 'can_schedule_meetings')) {
                    return true;
                }
            }
        } catch (\Throwable $e) {}

        return false;
    }

    /**
     * Strict per-class authorization check for creating/managing meetings on a specific class.
     */
    public static function canManageClassMeetings(int $supervisorId, int $classId): bool
    {
        if ($supervisorId <= 0 || $classId <= 0) {
            return false;
        }

        $class = Database::fetchOne(
            "SELECT `id`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ? AND `status` = 'active'",
            [$classId]
        );
        if (!$class) {
            return false;
        }

        if ((int)$class['primary_supervisor_id'] === $supervisorId) {
            return true;
        }

        $coSup = Database::fetchOne(
            "SELECT `id` FROM `class_supervisors`
             WHERE `class_id` = ? AND `supervisor_id` = ? AND `role` = 'co_supervisor' AND `status` = 'active'",
            [$classId, $supervisorId]
        );
        if (!$coSup) {
            return false;
        }

        return CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classId, 'can_schedule_meetings');
    }

    /**
     * Determine whether supervisor can view a class's meetings (Primary OR active Co-Supervisor on class).
     */
    public static function canViewClassMeetings(int $supervisorId, int $classId): bool
    {
        if ($supervisorId <= 0 || $classId <= 0) {
            return false;
        }
        $class = Database::fetchOne("SELECT `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ?", [$classId]);
        if ($class && (int)$class['primary_supervisor_id'] === $supervisorId) {
            return true;
        }
        $coSup = Database::fetchOne(
            "SELECT `id` FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
            [$classId, $supervisorId]
        );
        return (bool)$coSup;
    }

    /**
     * Return flat list of authorized classes for supervisor.
     */
    public static function getAuthorizedClassesForSupervisor(int $supervisorId): array
    {
        return BroadcastService::getEligibleClassesForSupervisor($supervisorId, 'can_schedule_meetings');
    }

    /**
     * Return authorized departments and all authorized classes grouped by department_id.
     * Intentionally never filters classes by Semester, Session, Section, or Cohort.
     */
    public static function getAuthorizedDepartmentsAndClasses(int $supervisorId): array
    {
        $classes = self::getAuthorizedClassesForSupervisor($supervisorId);
        if (empty($classes)) {
            return ['departments' => [], 'classes_by_department' => [], 'all_classes' => []];
        }

        $departments = [];
        $byDept = [];
        $nameCountsByDept = [];

        foreach ($classes as $c) {
            $deptId = (int)($c['department_id'] ?? 0);
            $cNameKey = strtolower(trim((string)($c['name'] ?? '')));
            $nameCountsByDept[$deptId][$cNameKey] = ($nameCountsByDept[$deptId][$cNameKey] ?? 0) + 1;
        }

        foreach ($classes as $c) {
            $deptId = (int)($c['department_id'] ?? 0);
            if ($deptId <= 0) {
                continue;
            }
            if (!isset($departments[$deptId])) {
                $departments[$deptId] = [
                    'id' => $deptId,
                    'name' => (string)($c['department_name'] ?? 'Department'),
                    'code' => (string)($c['department_code'] ?? ''),
                    'class_count' => 0,
                ];
            }
            $departments[$deptId]['class_count']++;

            $cName = (string)($c['name'] ?? '');
            $cNameKey = strtolower(trim($cName));
            $isDuplicateName = (($nameCountsByDept[$deptId][$cNameKey] ?? 0) > 1);
            $contextParts = array_filter([
                $c['class_code'] ?? '',
                $c['section'] ?? '',
                $c['academic_session'] ?? '',
                $c['semester'] ?? '',
            ], fn($v) => trim((string)$v) !== '');

            $c['id'] = (int)$c['id'];
            $c['department_id'] = $deptId;
            $c['has_duplicate_name'] = $isDuplicateName;
            $c['distinguishing_meta'] = implode(' · ', $contextParts);
            $c['display_label'] = $isDuplicateName && $c['distinguishing_meta'] !== ''
                ? ($cName . ' [' . $c['distinguishing_meta'] . ']')
                : $cName;

            $byDept[$deptId][] = $c;
        }

        uasort($departments, fn($a, $b) => strcmp($a['name'], $b['name']));

        return [
            'departments' => array_values($departments),
            'classes_by_department' => $byDept,
            'all_classes' => $classes,
        ];
    }

    /**
     * Authorize selected classes within the selected department and resolve deduplicated student summary.
     */
    public static function getParticipantBreakdownForClasses(
        int $supervisorId,
        int $departmentId,
        array $classIds
    ): array {
        if ($departmentId <= 0) {
            throw new InvalidArgumentException('Please select an authorized Academic Department.');
        }

        $requestedClassIds = array_values(array_unique(array_filter(array_map('intval', $classIds), fn($v) => $v > 0)));
        if (empty($requestedClassIds)) {
            throw new InvalidArgumentException('Please select at least one authorized Academic Class.');
        }

        $placeholders = implode(',', array_fill(0, count($requestedClassIds), '?'));
        $classRows = Database::fetchAll(
            "SELECT fc.`id`, fc.`name`, fc.`class_code`, fc.`department_id`, fc.`section`, fc.`academic_session`,
                    fc.`semester`, fc.`primary_supervisor_id`, d.`name` AS `department_name`, d.`code` AS `department_code`
             FROM `fyp_classes` fc
             JOIN `departments` d ON fc.`department_id` = d.`id`
             WHERE fc.`id` IN ({$placeholders}) AND fc.`status` = 'active'",
            $requestedClassIds
        );

        $classMap = [];
        foreach ($classRows as $cr) {
            $classMap[(int)$cr['id']] = $cr;
        }

        $validClasses = [];
        $validClassIds = [];
        foreach ($requestedClassIds as $cid) {
            if (!isset($classMap[$cid])) {
                throw new RuntimeException('One or more selected classes were not found or are inactive.');
            }
            $row = $classMap[$cid];
            if ((int)$row['department_id'] !== $departmentId) {
                throw new RuntimeException("Class \"{$row['name']}\" does not belong to the selected Academic Department.");
            }
            if (!self::canManageClassMeetings($supervisorId, $cid)) {
                throw new RuntimeException("You are not authorized to schedule meetings for class \"{$row['name']}\".");
            }
            $validClasses[] = $row;
            $validClassIds[] = $cid;
        }

        // Collect all targets (groups and solo projects) across all selected classes
        $targetRows = [];
        foreach ($validClassIds as $cid) {
            $classTargets = BroadcastService::getEligibleTargetsForScope($supervisorId, $cid, 'can_schedule_meetings');
            foreach ($classTargets['groups'] as $g) {
                $targetRows[] = [
                    'target_type' => 'group',
                    'group_id' => (int)$g['group_id'],
                    'solo_project_id' => null,
                    'class_id' => $cid,
                ];
            }
            foreach ($classTargets['solo_projects'] as $s) {
                $targetRows[] = [
                    'target_type' => !empty($s['solo_project_id']) ? 'solo_project' : 'group',
                    'group_id' => !empty($s['group_id']) ? (int)$s['group_id'] : null,
                    'solo_project_id' => !empty($s['solo_project_id']) ? (int)$s['solo_project_id'] : null,
                    'class_id' => $cid,
                ];
            }
        }

        $recipients = BroadcastService::getEligibleRecipientsForClasses($supervisorId, $validClassIds, 'can_schedule_meetings');

        $leaders = 0;
        $members = 0;
        $solos = 0;
        foreach ($recipients as $r) {
            if (!empty($r['is_solo'])) {
                $solos++;
            } elseif (!empty($r['is_leader'])) {
                $leaders++;
            } else {
                $members++;
            }
        }

        return [
            'department_id' => $departmentId,
            'department_name' => (string)($validClasses[0]['department_name'] ?? 'Department'),
            'valid_classes' => $validClasses,
            'valid_class_ids' => $validClassIds,
            'target_rows' => $targetRows,
            'recipients' => $recipients,
            'summary' => [
                'selected_classes_count' => count($validClassIds),
                'group_leaders_count' => $leaders,
                'group_members_count' => $members,
                'solo_students_count' => $solos,
                'total_unique_students' => count($recipients),
            ],
        ];
    }

    /**
     * Validate external meeting URL (HTTPS only; rejects javascript:, data:, relative, malformed URLs).
     */
    public static function validateExternalMeetingUrl(string $rawUrl): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return '';
        }
        if (strlen($url) > 500) {
            throw new InvalidArgumentException('Meeting link cannot exceed 500 characters.');
        }
        if (preg_match('/[\s<>"\'\x00-\x1F\x7F]/', $url)) {
            throw new InvalidArgumentException('Meeting link contains invalid characters or spaces.');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Please enter a valid external meeting link (e.g. https://meet.google.com/...).');
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));

        if ($scheme !== 'https') {
            throw new InvalidArgumentException('Only secure HTTPS meeting links (https://) are allowed.');
        }
        if ($host === '' || !str_contains($host, '.')) {
            throw new InvalidArgumentException('Please enter a valid external HTTPS meeting URL.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Embedded credentials inside meeting URLs are not allowed.');
        }

        return $url;
    }

    /**
     * Defense-in-depth URL safety helper for view rendering.
     */
    public static function isSafeExternalUrl(?string $url): bool
    {
        try {
            $cleaned = self::validateExternalMeetingUrl((string)$url);
            return $cleaned !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Parse submitted class IDs cleanly from either `class_ids` (array/CSV) or fallback `class_id`.
     */
    public static function extractSubmittedClassIds(array $data): array
    {
        $raw = $data['class_ids'] ?? [];
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw) || empty($raw)) {
            if (!empty($data['class_id'])) {
                $raw = [(int)$data['class_id']];
            } else {
                $raw = [];
            }
        }
        return array_values(array_unique(array_filter(array_map('intval', $raw), fn($v) => $v > 0)));
    }

    /**
     * Validate and normalize meeting schedule inputs in Asia/Karachi (PKT).
     * Collects structured field errors in `$fieldErrors` when supplied by caller.
     */
    public static function validateScheduleInputs(
        array $data,
        ?array $existingMeeting = null,
        array &$fieldErrors = []
    ): array {
        $tz = new DateTimeZone(Config::get('app.timezone', self::TIMEZONE));
        $nowPkt = new DateTime('now', $tz);
        $fieldErrors = [];

        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') {
            $fieldErrors['title'] = 'Meeting title is required.';
        } elseif (mb_strlen($title) > 255) {
            $fieldErrors['title'] = 'Meeting title cannot exceed 255 characters.';
        }

        $meetingDateStr = trim((string)($data['meeting_date'] ?? ''));
        $startTimeStr = trim((string)($data['start_time'] ?? ''));
        if ($meetingDateStr === '') {
            $fieldErrors['meeting_date'] = 'Meeting date is required.';
        }
        if ($startTimeStr === '') {
            $fieldErrors['start_time'] = 'Meeting time is required.';
        }

        $startDt = null;
        if ($meetingDateStr !== '' && $startTimeStr !== '') {
            $startDt = DateTime::createFromFormat('Y-m-d H:i', $meetingDateStr . ' ' . substr($startTimeStr, 0, 5), $tz);
            if (!$startDt || $startDt->format('Y-m-d') !== $meetingDateStr) {
                $fieldErrors['meeting_date'] = 'Invalid meeting date or time value.';
                $startDt = null;
            }
        }

        // Prevent scheduling in the past (and reject moving an active meeting to a past timestamp)
        if ($startDt !== null) {
            $existingDate = $existingMeeting['meeting_date'] ?? null;
            $existingStartHm = $existingMeeting ? substr((string)($existingMeeting['start_time'] ?? ''), 0, 5) : null;
            $dateOrTimeChanged = !$existingMeeting
                || ($existingDate !== $startDt->format('Y-m-d'))
                || ($existingStartHm !== $startDt->format('H:i'));

            if ($dateOrTimeChanged && $startDt < (clone $nowPkt)->modify('-2 minutes')) {
                if ($startDt->format('Y-m-d') < $nowPkt->format('Y-m-d')) {
                    $fieldErrors['meeting_date'] = 'Meeting date cannot be in the past (Asia/Karachi · PKT).';
                } else {
                    $fieldErrors['start_time'] = 'Meeting time cannot be in the past (Asia/Karachi · PKT).';
                }
            }
        }

        $endTimeStr = trim((string)($data['end_time'] ?? ''));
        $durationInput = isset($data['duration_minutes']) && $data['duration_minutes'] !== '' ? (int)$data['duration_minutes'] : null;

        $normalizedEndTime = null;
        $normalizedDuration = null;

        if ($endTimeStr !== '' && $startDt !== null) {
            $endDt = DateTime::createFromFormat('Y-m-d H:i', $meetingDateStr . ' ' . substr($endTimeStr, 0, 5), $tz);
            if (!$endDt) {
                $fieldErrors['end_time'] = 'Invalid end time format.';
            } elseif ($endDt <= $startDt) {
                $fieldErrors['end_time'] = 'End time must be after start time.';
            } else {
                $normalizedEndTime = $endDt->format('H:i:s');
                $diffMinutes = (int)round(($endDt->getTimestamp() - $startDt->getTimestamp()) / 60);
                $normalizedDuration = ($durationInput && $durationInput > 0) ? $durationInput : $diffMinutes;
            }
        } elseif ($durationInput !== null) {
            if ($durationInput < 5 || $durationInput > 480) {
                $fieldErrors['duration_minutes'] = 'Duration must be between 5 and 480 minutes.';
            } elseif ($startDt !== null) {
                $normalizedDuration = $durationInput;
                $endDt = clone $startDt;
                $endDt->modify('+' . $durationInput . ' minutes');
                if ($endDt->format('Y-m-d') === $meetingDateStr) {
                    $normalizedEndTime = $endDt->format('H:i:s');
                }
            }
        }

        $meetingType = strtolower(trim((string)($data['meeting_type'] ?? 'online')));
        if (!in_array($meetingType, ['online', 'physical', 'hybrid'], true)) {
            $fieldErrors['meeting_type'] = 'Invalid meeting type selected.';
        }

        $rawUrl = trim((string)($data['meeting_url'] ?? ''));
        $physicalVenue = trim((string)($data['physical_venue'] ?? ''));
        if (mb_strlen($physicalVenue) > 255) {
            $fieldErrors['physical_venue'] = 'Meeting venue cannot exceed 255 characters.';
        }

        $meetingUrl = null;
        if ($meetingType === 'online') {
            try {
                $validated = self::validateExternalMeetingUrl($rawUrl);
                if ($validated === '') {
                    $fieldErrors['meeting_url'] = 'An external HTTPS meeting link (Google Meet, Zoom, or Teams) is required for Online meetings.';
                } else {
                    $meetingUrl = $validated;
                }
            } catch (InvalidArgumentException $e) {
                $fieldErrors['meeting_url'] = $e->getMessage();
            }
            $physicalVenue = null; // Clear irrelevant field on mode switch
        } elseif ($meetingType === 'physical') {
            if ($physicalVenue === '') {
                $fieldErrors['physical_venue'] = 'A meeting venue / location is required for Physical meetings.';
            }
            $meetingUrl = null; // Clear irrelevant field on mode switch
        } else {
            // Hybrid requires both
            try {
                $validated = self::validateExternalMeetingUrl($rawUrl);
                if ($validated === '') {
                    $fieldErrors['meeting_url'] = 'An external HTTPS meeting link is required for Hybrid meetings.';
                } else {
                    $meetingUrl = $validated;
                }
            } catch (InvalidArgumentException $e) {
                $fieldErrors['meeting_url'] = $e->getMessage();
            }
            if ($physicalVenue === '') {
                $fieldErrors['physical_venue'] = 'A physical meeting venue is required for Hybrid meetings.';
            }
        }

        $agenda = trim((string)($data['agenda'] ?? ''));
        if (mb_strlen($agenda) > 4000) {
            $fieldErrors['agenda'] = 'Meeting agenda cannot exceed 4000 characters.';
        }

        $reminderHours = isset($data['reminder_hours_before']) && $data['reminder_hours_before'] !== ''
            ? (int)$data['reminder_hours_before']
            : 24;
        if (!in_array($reminderHours, [0, 1, 2, 6, 12, 24, 48], true)) {
            $reminderHours = 24;
        }

        if (!empty($fieldErrors)) {
            throw new InvalidArgumentException((string)reset($fieldErrors));
        }

        return [
            'title' => $title,
            'meeting_type' => $meetingType,
            'meeting_date' => $startDt->format('Y-m-d'),
            'start_time' => $startDt->format('H:i:s'),
            'end_time' => $normalizedEndTime,
            'duration_minutes' => $normalizedDuration,
            'timezone' => self::TIMEZONE,
            'agenda' => $agenda !== '' ? $agenda : null,
            'meeting_url' => $meetingUrl,
            'physical_venue' => $physicalVenue !== '' ? $physicalVenue : null,
            'instructions' => trim((string)($data['instructions'] ?? '')) ?: null,
            'reminder_hours_before' => $reminderHours,
            'start_dt' => $startDt,
        ];
    }

    /**
     * Format clean schedule/announcement summary copy shared across announcements, notifications & emails.
     */
    private static function buildMeetingAnnouncementContent(array $m, string $eventPrefix = 'Scheduled Meeting'): array
    {
        $tz = new DateTimeZone(self::TIMEZONE);
        $dt = new DateTime($m['meeting_date'] . ' ' . $m['start_time'], $tz);
        $dateDisplay = $dt->format('l, M d, Y');
        $timeDisplay = $dt->format('h:i A');
        if (!empty($m['end_time'])) {
            $endDt = new DateTime($m['meeting_date'] . ' ' . $m['end_time'], $tz);
            $timeDisplay .= ' - ' . $endDt->format('h:i A');
        } elseif (!empty($m['duration_minutes'])) {
            $timeDisplay .= ' (' . (int)$m['duration_minutes'] . ' mins)';
        }
        $timeDisplay .= ' (PKT)';

        $typeLabel = ucfirst((string)$m['meeting_type']) . ' Meeting';
        $subject = "{$eventPrefix}: {$m['title']}";
        $classesLabel = trim((string)($m['classes_display'] ?? $m['class_name'] ?? 'Class'));
        $deptLabel = trim((string)($m['department_name'] ?? ''));

        $lines = [
            "Status: " . ucfirst((string)($m['status'] ?? 'scheduled')),
        ];
        if ($deptLabel !== '') {
            $lines[] = "Department: {$deptLabel}";
        }
        $lines = array_merge($lines, [
            "Academic Classes: {$classesLabel}",
            "Type: {$typeLabel}",
            "Date: {$dateDisplay}",
            "Time: {$timeDisplay} [" . self::TIMEZONE_LABEL . "]",
        ]);

        if (!empty($m['physical_venue'])) {
            $lines[] = "Venue: " . $m['physical_venue'];
        }
        if (!empty($m['meeting_url']) && (($m['status'] ?? 'scheduled') !== 'cancelled')) {
            $lines[] = "Meeting Link: " . $m['meeting_url'];
        }
        if (!empty($m['cancellation_reason'])) {
            $lines[] = "Cancellation Reason: " . $m['cancellation_reason'];
        }
        if (!empty($m['agenda'])) {
            $lines[] = "\nAgenda:\n" . $m['agenda'];
        }
        if (!empty($m['instructions'])) {
            $lines[] = "\nAdditional Instructions:\n" . $m['instructions'];
        }

        return [
            'subject' => mb_substr($subject, 0, 255),
            'message' => implode("\n", $lines),
            'date_display' => $dateDisplay,
            'time_display' => $timeDisplay,
        ];
    }

    /**
     * Create a new FYP meeting across one or multiple authorized classes in a department.
     */
    public static function createMeeting(int $supervisorId, array $data, array &$fieldErrors = []): array
    {
        if (!self::tablesExist()) {
            throw new RuntimeException('Meeting management tables are not installed yet. Please apply database migration 040 & 041 first.');
        }

        $supervisor = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?",
            [$supervisorId]
        );
        if (!$supervisor || $supervisor['role'] !== 'supervisor' || $supervisor['status'] !== 'active') {
            throw new RuntimeException('Only active faculty supervisors can schedule meetings.');
        }

        $departmentId = (int)($data['department_id'] ?? 0);
        $classIds = self::extractSubmittedClassIds($data);

        // Fallback if single legacy class_id was submitted without department_id
        if ($departmentId <= 0 && count($classIds) === 1) {
            $fallbackDept = (int)Database::fetchColumn("SELECT `department_id` FROM `fyp_classes` WHERE `id` = ?", [$classIds[0]]);
            if ($fallbackDept > 0) {
                $departmentId = $fallbackDept;
            }
        }

        if ($departmentId <= 0) {
            $fieldErrors['department_id'] = 'Please select an authorized Academic Department.';
        }
        if (empty($classIds)) {
            $fieldErrors['class_ids'] = 'Please select at least one authorized Academic Class.';
        }

        $sched = null;
        $schedErrors = [];
        try {
            $sched = self::validateScheduleInputs($data, null, $schedErrors);
        } catch (InvalidArgumentException $e) {
            $fieldErrors = array_merge($fieldErrors, $schedErrors);
        }

        if (!empty($fieldErrors)) {
            throw new InvalidArgumentException((string)reset($fieldErrors));
        }

        try {
            $resolved = self::getParticipantBreakdownForClasses($supervisorId, $departmentId, $classIds);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fieldErrors['class_ids'] = $e->getMessage();
            throw $e;
        }

        $validClassIds = $resolved['valid_class_ids'];
        $validClasses = $resolved['valid_classes'];
        $recipients = $resolved['recipients'];
        $multiClassSupported = self::hasMultiClassSupport();

        if (count($validClassIds) > 1 && !$multiClassSupported) {
            $msg = 'Multi-class meeting scheduling requires applying database migration 041_multi_class_meetings.sql first.';
            $fieldErrors['class_ids'] = $msg;
            throw new RuntimeException($msg);
        }

        if (empty($recipients)) {
            $msg = 'No active non-suspended students were found in the selected authorized classes.';
            $fieldErrors['class_ids'] = $msg;
            throw new RuntimeException($msg);
        }

        $primaryClassId = $validClassIds[0];
        $classesDisplay = implode(', ', array_map(fn($c) => $c['name'], $validClasses));
        $supervisorName = trim((string)$supervisor['name']);

        $meetingMeta = array_merge($sched, [
            'department_id' => $departmentId,
            'department_name' => $resolved['department_name'],
            'class_id' => $primaryClassId,
            'class_name' => $classesDisplay,
            'classes_display' => $classesDisplay,
            'status' => 'scheduled',
        ]);
        $annCopy = self::buildMeetingAnnouncementContent($meetingMeta, 'FYP Meeting Scheduled');

        $meetingId = 0;
        $broadcastId = 0;

        Database::beginTransaction();
        try {
            if ($multiClassSupported) {
                Database::execute(
                    "INSERT INTO `supervisor_meetings`
                        (`department_id`, `class_id`, `supervisor_id`, `title`, `meeting_type`, `meeting_date`, `start_time`, `end_time`,
                         `duration_minutes`, `timezone`, `agenda`, `meeting_url`, `physical_venue`, `instructions`,
                         `target_mode`, `status`, `reminder_hours_before`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'all_authorized', 'scheduled', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [
                        $departmentId,
                        $primaryClassId,
                        $supervisorId,
                        $sched['title'],
                        $sched['meeting_type'],
                        $sched['meeting_date'],
                        $sched['start_time'],
                        $sched['end_time'],
                        $sched['duration_minutes'],
                        self::TIMEZONE,
                        $sched['agenda'],
                        $sched['meeting_url'],
                        $sched['physical_venue'],
                        $sched['instructions'],
                        $sched['reminder_hours_before'],
                    ]
                );
            } else {
                Database::execute(
                    "INSERT INTO `supervisor_meetings`
                        (`class_id`, `supervisor_id`, `title`, `meeting_type`, `meeting_date`, `start_time`, `end_time`,
                         `duration_minutes`, `timezone`, `agenda`, `meeting_url`, `physical_venue`, `instructions`,
                         `target_mode`, `status`, `reminder_hours_before`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'all_authorized', 'scheduled', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [
                        $primaryClassId,
                        $supervisorId,
                        $sched['title'],
                        $sched['meeting_type'],
                        $sched['meeting_date'],
                        $sched['start_time'],
                        $sched['end_time'],
                        $sched['duration_minutes'],
                        self::TIMEZONE,
                        $sched['agenda'],
                        $sched['meeting_url'],
                        $sched['physical_venue'],
                        $sched['instructions'],
                        $sched['reminder_hours_before'],
                    ]
                );
            }

            $meetingId = (int)Database::lastInsertId();
            if ($meetingId <= 0) {
                throw new RuntimeException('Failed to generate meeting database record.');
            }

            if ($multiClassSupported) {
                foreach ($validClassIds as $cid) {
                    Database::execute(
                        "INSERT INTO `meeting_classes` (`meeting_id`, `class_id`, `created_at`)
                         VALUES (?, ?, UTC_TIMESTAMP())",
                        [$meetingId, $cid]
                    );
                }
            }

            foreach ($resolved['target_rows'] as $tRow) {
                Database::execute(
                    "INSERT INTO `meeting_targets` (`meeting_id`, `target_type`, `group_id`, `solo_project_id`, `class_id`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                    [$meetingId, $tRow['target_type'], $tRow['group_id'], $tRow['solo_project_id'], (int)$tRow['class_id']]
                );
            }

            foreach ($recipients as $recip) {
                $stuId = (int)$recip['student_id'];
                Database::execute(
                    "INSERT INTO `meeting_participants`
                        (`meeting_id`, `student_id`, `group_id`, `solo_project_id`, `class_id`, `is_leader`, `is_solo`, `notified_at`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [
                        $meetingId,
                        $stuId,
                        !empty($recip['group_id']) ? (int)$recip['group_id'] : null,
                        !empty($recip['solo_project_id']) ? (int)$recip['solo_project_id'] : null,
                        (int)$recip['class_id'],
                        !empty($recip['is_leader']) ? 1 : 0,
                        !empty($recip['is_solo']) ? 1 : 0,
                    ]
                );

                $notifTitle = "Meeting Scheduled: {$sched['title']}";
                $notifBody = "{$supervisorName} scheduled an FYP {$sched['meeting_type']} meeting ({$classesDisplay}) on {$annCopy['date_display']} at {$annCopy['time_display']}.";
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'meeting_scheduled', ?, ?, ?, UTC_TIMESTAMP())",
                    [$stuId, $notifTitle, $notifBody, $meetingId]
                );
            }

            $bcRes = BroadcastService::sendBroadcast($supervisorId, [
                'subject' => $annCopy['subject'],
                'message' => $annCopy['message'],
                'scope_type' => count($validClassIds) > 1 ? 'all_classes' : 'specific_class',
                'class_id' => $primaryClassId,
                'announcement_type' => 'meeting',
                'meeting_id' => $meetingId,
                'pre_resolved_recipients' => $recipients,
                'authorized_for_meeting' => true,
                'skip_notification' => true,
                'skip_email' => true,
                'inside_transaction' => true,
            ]);
            $broadcastId = (int)($bcRes['broadcast_id'] ?? 0);
            if ($broadcastId > 0) {
                Database::execute(
                    "UPDATE `supervisor_meetings` SET `broadcast_id` = ? WHERE `id` = ?",
                    [$broadcastId, $meetingId]
                );
            }

            $historyNew = [
                'title' => $sched['title'],
                'department_id' => $departmentId,
                'class_ids' => $validClassIds,
                'classes_display' => $classesDisplay,
                'meeting_type' => $sched['meeting_type'],
                'meeting_date' => $sched['meeting_date'],
                'start_time' => $sched['start_time'],
                'end_time' => $sched['end_time'],
                'meeting_url' => $sched['meeting_url'],
                'physical_venue' => $sched['physical_venue'],
                'participant_count' => count($recipients),
            ];
            Database::execute(
                "INSERT INTO `meeting_history` (`meeting_id`, `actor_user_id`, `event_type`, `summary`, `new_values_json`, `created_at`)
                 VALUES (?, ?, 'created', ?, ?, UTC_TIMESTAMP())",
                [
                    $meetingId,
                    $supervisorId,
                    "Meeting scheduled for {$classesDisplay} on {$annCopy['date_display']} at {$annCopy['time_display']}.",
                    json_encode($historyNew, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]
            );

            Database::commit();
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[MeetingService::createMeeting] Rolled back: " . $e->getMessage());
            throw new RuntimeException('Unable to schedule meeting: ' . $e->getMessage());
        }

        $queuedEmails = self::enqueueMeetingEmails(
            $meetingId,
            'meeting_scheduled',
            "GradTrack — FYP Meeting Scheduled: {$sched['title']}",
            $meetingMeta,
            $supervisorName,
            $recipients,
            "meeting_{$meetingId}_scheduled"
        );

        return [
            'success' => true,
            'meeting_id' => $meetingId,
            'broadcast_id' => $broadcastId,
            'participant_count' => count($recipients),
            'queued_emails' => $queuedEmails,
        ];
    }

    /**
     * Edit or reschedule an active meeting while keeping department/multi-class scope and participants synchronized.
     */
    public static function updateMeeting(int $meetingId, int $supervisorId, array $data, array &$fieldErrors = []): array
    {
        if (!self::tablesExist()) {
            throw new RuntimeException('Meeting management tables are not installed.');
        }

        $existing = self::getMeetingDetailForSupervisor($meetingId, $supervisorId);
        if (!$existing || empty($existing['can_modify'])) {
            throw new RuntimeException('You are not authorized to edit or reschedule this meeting.');
        }
        if ($existing['status'] === 'cancelled') {
            throw new RuntimeException('Cancelled meetings cannot be edited or rescheduled.');
        }
        if ($existing['status'] === 'completed') {
            throw new RuntimeException('Completed meetings cannot be rescheduled.');
        }

        $departmentId = (int)($data['department_id'] ?? ($existing['department_id'] ?? 0));
        $classIds = self::extractSubmittedClassIds($data);
        if (empty($classIds) && !empty($existing['classes'])) {
            $classIds = array_map(fn($c) => (int)$c['id'], $existing['classes']);
        }
        if ($departmentId <= 0 && !empty($classIds)) {
            $departmentId = (int)Database::fetchColumn("SELECT `department_id` FROM `fyp_classes` WHERE `id` = ?", [$classIds[0]]);
        }

        if ($departmentId <= 0) {
            $fieldErrors['department_id'] = 'Please select an authorized Academic Department.';
        }
        if (empty($classIds)) {
            $fieldErrors['class_ids'] = 'Please select at least one authorized Academic Class.';
        }

        $sched = null;
        $schedErrors = [];
        try {
            $sched = self::validateScheduleInputs($data, $existing, $schedErrors);
        } catch (InvalidArgumentException $e) {
            $fieldErrors = array_merge($fieldErrors, $schedErrors);
        }

        if (!empty($fieldErrors)) {
            throw new InvalidArgumentException((string)reset($fieldErrors));
        }

        try {
            $resolved = self::getParticipantBreakdownForClasses($supervisorId, $departmentId, $classIds);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $fieldErrors['class_ids'] = $e->getMessage();
            throw $e;
        }

        $validClassIds = $resolved['valid_class_ids'];
        $validClasses = $resolved['valid_classes'];
        $recipients = $resolved['recipients'];
        $multiClassSupported = self::hasMultiClassSupport();

        if (count($validClassIds) > 1 && !$multiClassSupported) {
            $msg = 'Multi-class meeting scheduling requires applying database migration 041_multi_class_meetings.sql first.';
            $fieldErrors['class_ids'] = $msg;
            throw new RuntimeException($msg);
        }
        if (empty($recipients)) {
            $msg = 'No active non-suspended students found in the selected classes.';
            $fieldErrors['class_ids'] = $msg;
            throw new RuntimeException($msg);
        }

        $oldClassIds = array_map(fn($c) => (int)$c['id'], $existing['classes'] ?? []);
        sort($oldClassIds);
        $sortedNewClassIds = $validClassIds;
        sort($sortedNewClassIds);
        $classesChanged = ($oldClassIds !== $sortedNewClassIds);

        $scheduleChanged = (
            $existing['meeting_date'] !== $sched['meeting_date']
            || substr((string)$existing['start_time'], 0, 5) !== substr($sched['start_time'], 0, 5)
            || substr((string)($existing['end_time'] ?? ''), 0, 5) !== substr((string)($sched['end_time'] ?? ''), 0, 5)
            || $existing['meeting_type'] !== $sched['meeting_type']
            || ($existing['meeting_url'] ?? '') !== ($sched['meeting_url'] ?? '')
            || ($existing['physical_venue'] ?? '') !== ($sched['physical_venue'] ?? '')
        );

        $oldParticipantIds = array_map(fn($p) => (int)$p['student_id'], $existing['participants'] ?? []);
        $newParticipantIds = array_map(fn($r) => (int)$r['student_id'], $recipients);
        $addedIds = array_values(array_diff($newParticipantIds, $oldParticipantIds));

        $eventType = $scheduleChanged ? 'rescheduled' : 'updated';
        $eventHeading = $scheduleChanged ? 'FYP Meeting Rescheduled' : 'FYP Meeting Details Updated';
        $primaryClassId = $validClassIds[0];
        $classesDisplay = implode(', ', array_map(fn($c) => $c['name'], $validClasses));

        $newMeta = array_merge($sched, [
            'id' => $meetingId,
            'department_id' => $departmentId,
            'department_name' => $resolved['department_name'],
            'class_id' => $primaryClassId,
            'class_name' => $classesDisplay,
            'classes_display' => $classesDisplay,
            'status' => 'scheduled',
        ]);
        $annCopy = self::buildMeetingAnnouncementContent($newMeta, $eventHeading);
        $supervisor = Database::fetchOne("SELECT `name` FROM `users` WHERE `id` = ?", [$supervisorId]);
        $supervisorName = trim((string)($supervisor['name'] ?? $existing['supervisor_name'] ?? 'Supervisor'));

        $versionTag = (int)($existing['reschedule_count'] ?? 0) + 1;
        $prevSnapshot = [
            'title' => $existing['title'],
            'department_id' => $existing['department_id'] ?? null,
            'class_ids' => $oldClassIds,
            'classes_display' => $existing['classes_display'] ?? $existing['class_name'],
            'meeting_type' => $existing['meeting_type'],
            'meeting_date' => $existing['meeting_date'],
            'start_time' => $existing['start_time'],
            'end_time' => $existing['end_time'],
            'meeting_url' => $existing['meeting_url'],
            'physical_venue' => $existing['physical_venue'],
        ];
        $newSnapshot = [
            'title' => $sched['title'],
            'department_id' => $departmentId,
            'class_ids' => $validClassIds,
            'classes_display' => $classesDisplay,
            'meeting_type' => $sched['meeting_type'],
            'meeting_date' => $sched['meeting_date'],
            'start_time' => $sched['start_time'],
            'end_time' => $sched['end_time'],
            'meeting_url' => $sched['meeting_url'],
            'physical_venue' => $sched['physical_venue'],
        ];

        Database::beginTransaction();
        try {
            $reschedIncrement = $scheduleChanged ? 1 : 0;
            $reschedAtSql = $scheduleChanged ? "UTC_TIMESTAMP()" : "`last_rescheduled_at`";

            if ($multiClassSupported) {
                Database::execute(
                    "UPDATE `supervisor_meetings`
                     SET `department_id` = ?, `class_id` = ?, `title` = ?, `meeting_type` = ?, `meeting_date` = ?, `start_time` = ?, `end_time` = ?,
                         `duration_minutes` = ?, `agenda` = ?, `meeting_url` = ?, `physical_venue` = ?, `instructions` = ?,
                         `reminder_hours_before` = ?,
                         `reschedule_count` = `reschedule_count` + {$reschedIncrement},
                         `last_rescheduled_at` = {$reschedAtSql},
                         `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [
                        $departmentId,
                        $primaryClassId,
                        $sched['title'],
                        $sched['meeting_type'],
                        $sched['meeting_date'],
                        $sched['start_time'],
                        $sched['end_time'],
                        $sched['duration_minutes'],
                        $sched['agenda'],
                        $sched['meeting_url'],
                        $sched['physical_venue'],
                        $sched['instructions'],
                        $sched['reminder_hours_before'],
                        $meetingId,
                    ]
                );

                Database::execute("DELETE FROM `meeting_classes` WHERE `meeting_id` = ?", [$meetingId]);
                foreach ($validClassIds as $cid) {
                    Database::execute(
                        "INSERT INTO `meeting_classes` (`meeting_id`, `class_id`, `created_at`)
                         VALUES (?, ?, UTC_TIMESTAMP())",
                        [$meetingId, $cid]
                    );
                }
            } else {
                Database::execute(
                    "UPDATE `supervisor_meetings`
                     SET `class_id` = ?, `title` = ?, `meeting_type` = ?, `meeting_date` = ?, `start_time` = ?, `end_time` = ?,
                         `duration_minutes` = ?, `agenda` = ?, `meeting_url` = ?, `physical_venue` = ?, `instructions` = ?,
                         `reminder_hours_before` = ?,
                         `reschedule_count` = `reschedule_count` + {$reschedIncrement},
                         `last_rescheduled_at` = {$reschedAtSql},
                         `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [
                        $primaryClassId,
                        $sched['title'],
                        $sched['meeting_type'],
                        $sched['meeting_date'],
                        $sched['start_time'],
                        $sched['end_time'],
                        $sched['duration_minutes'],
                        $sched['agenda'],
                        $sched['meeting_url'],
                        $sched['physical_venue'],
                        $sched['instructions'],
                        $sched['reminder_hours_before'],
                        $meetingId,
                    ]
                );
            }

            Database::execute("DELETE FROM `meeting_targets` WHERE `meeting_id` = ?", [$meetingId]);
            foreach ($resolved['target_rows'] as $tRow) {
                Database::execute(
                    "INSERT INTO `meeting_targets` (`meeting_id`, `target_type`, `group_id`, `solo_project_id`, `class_id`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                    [$meetingId, $tRow['target_type'], $tRow['group_id'], $tRow['solo_project_id'], (int)$tRow['class_id']]
                );
            }

            // Replace participant roster cleanly (removes dropped students so they can no longer access details)
            Database::execute("DELETE FROM `meeting_participants` WHERE `meeting_id` = ?", [$meetingId]);
            foreach ($recipients as $recip) {
                $stuId = (int)$recip['student_id'];
                $isNewlyAdded = in_array($stuId, $addedIds, true);

                Database::execute(
                    "INSERT INTO `meeting_participants`
                        (`meeting_id`, `student_id`, `group_id`, `solo_project_id`, `class_id`, `is_leader`, `is_solo`, `notified_at`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [
                        $meetingId,
                        $stuId,
                        !empty($recip['group_id']) ? (int)$recip['group_id'] : null,
                        !empty($recip['solo_project_id']) ? (int)$recip['solo_project_id'] : null,
                        (int)$recip['class_id'],
                        !empty($recip['is_leader']) ? 1 : 0,
                        !empty($recip['is_solo']) ? 1 : 0,
                    ]
                );

                if ($isNewlyAdded) {
                    $notifType = 'meeting_scheduled';
                    $notifTitle = "Meeting Scheduled: {$sched['title']}";
                    $notifBody = "{$supervisorName} added your class to FYP {$sched['meeting_type']} meeting ({$classesDisplay}) on {$annCopy['date_display']} at {$annCopy['time_display']}.";
                } else {
                    $notifType = $scheduleChanged ? 'meeting_rescheduled' : 'meeting_updated';
                    $notifTitle = ($scheduleChanged ? "Meeting Rescheduled: " : "Meeting Updated: ") . $sched['title'];
                    $notifBody = "{$supervisorName} updated the meeting details ({$classesDisplay}) for {$annCopy['date_display']} at {$annCopy['time_display']}.";
                }

                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                    [$stuId, $notifType, $notifTitle, $notifBody, $meetingId]
                );
            }

            if (!empty($existing['broadcast_id'])) {
                BroadcastService::syncMeetingBroadcast(
                    (int)$existing['broadcast_id'],
                    $annCopy['subject'],
                    $annCopy['message'],
                    $recipients,
                    $meetingId
                );
            }

            $histSummary = ($scheduleChanged ? 'Rescheduled' : 'Updated')
                . ($classesChanged ? ' (updated classes scope)' : '')
                . " meeting for {$classesDisplay} on {$annCopy['date_display']} at {$annCopy['time_display']}.";

            Database::execute(
                "INSERT INTO `meeting_history` (`meeting_id`, `actor_user_id`, `event_type`, `summary`, `previous_values_json`, `new_values_json`, `created_at`)
                 VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                [
                    $meetingId,
                    $supervisorId,
                    $eventType,
                    $histSummary,
                    json_encode($prevSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode($newSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]
            );

            Database::commit();
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[MeetingService::updateMeeting] Rolled back: " . $e->getMessage());
            throw new RuntimeException('Unable to update meeting: ' . $e->getMessage());
        }

        // Send material schedule update or newly-added notifications cleanly
        $existingRecipients = [];
        $addedRecipients = [];
        foreach ($recipients as $recip) {
            if (in_array((int)$recip['student_id'], $addedIds, true)) {
                $addedRecipients[] = $recip;
            } else {
                $existingRecipients[] = $recip;
            }
        }

        if (!empty($addedRecipients)) {
            self::enqueueMeetingEmails(
                $meetingId,
                'meeting_scheduled',
                "GradTrack — FYP Meeting Scheduled: {$sched['title']}",
                $newMeta,
                $supervisorName,
                $addedRecipients,
                "meeting_{$meetingId}_rev_{$versionTag}_added_" . gmdate('YmdHis')
            );
        }

        $materialChanged = $scheduleChanged
            || $classesChanged
            || ($existing['title'] !== $sched['title'])
            || (($existing['agenda'] ?? '') !== ($sched['agenda'] ?? ''));

        if ($materialChanged && !empty($existingRecipients)) {
            $emailSubject = $scheduleChanged
                ? "GradTrack — FYP Meeting Rescheduled: {$sched['title']}"
                : "GradTrack — FYP Meeting Updated: {$sched['title']}";

            self::enqueueMeetingEmails(
                $meetingId,
                $scheduleChanged ? 'meeting_rescheduled' : 'meeting_updated',
                $emailSubject,
                $newMeta,
                $supervisorName,
                $existingRecipients,
                "meeting_{$meetingId}_rev_{$versionTag}_" . gmdate('YmdHis'),
                $prevSnapshot
            );
        }

        return ['success' => true, 'rescheduled' => $scheduleChanged];
    }

    /**
     * Cancel a scheduled meeting, preserving full audit history & linked announcement status.
     */
    public static function cancelMeeting(int $meetingId, int $supervisorId, string $reason = ''): bool
    {
        if (!self::tablesExist()) {
            throw new RuntimeException('Meeting management tables are not installed.');
        }

        $existing = self::getMeetingDetailForSupervisor($meetingId, $supervisorId);
        if (!$existing || empty($existing['can_modify'])) {
            throw new RuntimeException('You are not authorized to cancel this meeting.');
        }
        if ($existing['status'] === 'cancelled') {
            throw new RuntimeException('This meeting is already cancelled.');
        }
        if ($existing['status'] === 'completed') {
            throw new RuntimeException('Completed meetings cannot be cancelled.');
        }

        $reason = trim($reason);
        $supervisor = Database::fetchOne("SELECT `name` FROM `users` WHERE `id` = ?", [$supervisorId]);
        $supervisorName = trim((string)($supervisor['name'] ?? $existing['supervisor_name'] ?? 'Supervisor'));
        $recipients = $existing['participants'] ?? [];

        $cancelledMeta = array_merge($existing, [
            'status' => 'cancelled',
            'cancellation_reason' => $reason !== '' ? $reason : null,
        ]);
        $annCopy = self::buildMeetingAnnouncementContent($cancelledMeta, '[Cancelled] FYP Meeting');

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `supervisor_meetings`
                 SET `status` = 'cancelled',
                     `cancellation_reason` = ?,
                     `cancelled_at` = UTC_TIMESTAMP(),
                     `cancelled_by` = ?,
                     `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$reason !== '' ? $reason : null, $supervisorId, $meetingId]
            );

            if (!empty($existing['broadcast_id'])) {
                BroadcastService::syncMeetingBroadcast(
                    (int)$existing['broadcast_id'],
                    $annCopy['subject'],
                    $annCopy['message'],
                    $recipients,
                    $meetingId
                );
            }

            foreach ($recipients as $recip) {
                $stuId = (int)$recip['student_id'];
                $notifTitle = "Meeting Cancelled: {$existing['title']}";
                $notifBody = "{$supervisorName} cancelled the meeting originally scheduled for {$annCopy['date_display']} at {$annCopy['time_display']}."
                    . ($reason !== '' ? " Reason: {$reason}" : '');
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'meeting_cancelled', ?, ?, ?, UTC_TIMESTAMP())",
                    [$stuId, $notifTitle, $notifBody, $meetingId]
                );
            }

            Database::execute(
                "INSERT INTO `meeting_history` (`meeting_id`, `actor_user_id`, `event_type`, `summary`, `new_values_json`, `created_at`)
                 VALUES (?, ?, 'cancelled', ?, ?, UTC_TIMESTAMP())",
                [
                    $meetingId,
                    $supervisorId,
                    'Meeting cancelled' . ($reason !== '' ? ": {$reason}" : '.'),
                    json_encode(['cancellation_reason' => $reason], JSON_UNESCAPED_UNICODE),
                ]
            );

            Database::commit();
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[MeetingService::cancelMeeting] Rolled back: " . $e->getMessage());
            throw new RuntimeException('Unable to cancel meeting: ' . $e->getMessage());
        }

        self::enqueueMeetingEmails(
            $meetingId,
            'meeting_cancelled',
            "GradTrack — FYP Meeting Cancelled: {$existing['title']}",
            $cancelledMeta,
            $supervisorName,
            $recipients,
            "meeting_{$meetingId}_cancelled"
        );

        return true;
    }

    /**
     * Explicitly mark a meeting completed.
     */
    public static function completeMeeting(int $meetingId, int $supervisorId): bool
    {
        if (!self::tablesExist()) {
            throw new RuntimeException('Meeting management tables are not installed.');
        }

        $existing = self::getMeetingDetailForSupervisor($meetingId, $supervisorId);
        if (!$existing || empty($existing['can_modify'])) {
            throw new RuntimeException('You are not authorized to complete this meeting.');
        }
        if ($existing['status'] === 'cancelled') {
            throw new RuntimeException('Cancelled meetings cannot be marked completed.');
        }
        if ($existing['status'] === 'completed') {
            return true;
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `supervisor_meetings`
                 SET `status` = 'completed', `completed_at` = UTC_TIMESTAMP(), `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$meetingId]
            );
            Database::execute(
                "INSERT INTO `meeting_history` (`meeting_id`, `actor_user_id`, `event_type`, `summary`, `created_at`)
                 VALUES (?, ?, 'completed', 'Meeting marked as completed.', UTC_TIMESTAMP())",
                [$meetingId, $supervisorId]
            );
            Database::commit();
            return true;
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            throw new RuntimeException('Failed to update meeting status.');
        }
    }

    /**
     * Save or update follow-up meeting notes while keeping `private_notes` strictly restricted to supervisors.
     */
    public static function saveMeetingNotes(int $meetingId, int $supervisorId, array $data): bool
    {
        if (!self::tablesExist()) {
            throw new RuntimeException('Meeting management tables are not installed.');
        }

        $existing = self::getMeetingDetailForSupervisor($meetingId, $supervisorId);
        if (!$existing || empty($existing['can_modify'])) {
            throw new RuntimeException('You are not authorized to manage notes for this meeting.');
        }

        $discussionSummary = trim((string)($data['discussion_summary'] ?? '')) ?: null;
        $progressObs = trim((string)($data['progress_observations'] ?? '')) ?: null;
        $nextSteps = trim((string)($data['next_steps'] ?? '')) ?: null;
        $followup = trim((string)($data['followup_instructions'] ?? '')) ?: null;
        $privateNotes = trim((string)($data['private_notes'] ?? '')) ?: null;
        $notifyParticipants = !empty($data['notify_participants']);

        Database::beginTransaction();
        try {
            Database::execute(
                "INSERT INTO `meeting_notes`
                    (`meeting_id`, `supervisor_id`, `discussion_summary`, `progress_observations`, `next_steps`, `followup_instructions`, `private_notes`, `created_at`, `updated_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                    `supervisor_id` = VALUES(`supervisor_id`),
                    `discussion_summary` = VALUES(`discussion_summary`),
                    `progress_observations` = VALUES(`progress_observations`),
                    `next_steps` = VALUES(`next_steps`),
                    `followup_instructions` = VALUES(`followup_instructions`),
                    `private_notes` = VALUES(`private_notes`),
                    `updated_at` = UTC_TIMESTAMP()",
                [$meetingId, $supervisorId, $discussionSummary, $progressObs, $nextSteps, $followup, $privateNotes]
            );

            Database::execute(
                "INSERT INTO `meeting_history` (`meeting_id`, `actor_user_id`, `event_type`, `summary`, `created_at`)
                 VALUES (?, ?, 'notes_saved', 'Supervisor updated meeting notes / follow-up actions.', UTC_TIMESTAMP())",
                [$meetingId, $supervisorId]
            );

            if ($notifyParticipants && ($discussionSummary || $nextSteps || $followup)) {
                foreach ($existing['participants'] ?? [] as $p) {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                         VALUES (?, 'meeting_notes', ?, ?, ?, UTC_TIMESTAMP())",
                        [
                            (int)$p['student_id'],
                            "Meeting Notes Added: {$existing['title']}",
                            "Your supervisor posted follow-up notes and next steps for meeting \"{$existing['title']}\".",
                            $meetingId,
                        ]
                    );
                }
            }

            Database::commit();
            return true;
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            throw new RuntimeException('Unable to save meeting notes: ' . $e->getMessage());
        }
    }

    /**
     * Categorize a meeting into 'upcoming', 'completed', or 'cancelled' using PKT local wall-clock time.
     */
    public static function classifyMeetingBucket(array $m): string
    {
        if (($m['status'] ?? '') === 'cancelled') {
            return 'cancelled';
        }
        if (($m['status'] ?? '') === 'completed') {
            return 'completed';
        }

        $tz = new DateTimeZone(Config::get('app.timezone', self::TIMEZONE));
        $now = new DateTime('now', $tz);
        $date = $m['meeting_date'] ?? '1970-01-01';
        $cmpTime = !empty($m['end_time']) ? $m['end_time'] : ($m['start_time'] ?? '00:00:00');
        $cmpDt = DateTime::createFromFormat('Y-m-d H:i:s', "{$date} " . substr((string)$cmpTime, 0, 8), $tz);

        if (!$cmpDt) {
            return 'upcoming';
        }

        if (empty($m['end_time'])) {
            $duration = !empty($m['duration_minutes']) ? (int)$m['duration_minutes'] : 60;
            $cmpDt->modify('+' . $duration . ' minutes');
        }

        return ($cmpDt >= $now) ? 'upcoming' : 'completed';
    }

    /**
     * Fetch associated classes for a meeting (multi-class table first, falling back to primary class_id).
     */
    public static function fetchMeetingClasses(int $meetingId, ?int $fallbackClassId = null): array
    {
        if (self::hasMultiClassSupport()) {
            $rows = Database::fetchAll(
                "SELECT fc.`id`, fc.`name`, fc.`class_code`, fc.`department_id`, fc.`section`,
                        fc.`academic_session`, fc.`semester`, fc.`primary_supervisor_id`,
                        d.`name` AS `department_name`, d.`code` AS `department_code`
                 FROM `meeting_classes` mc
                 JOIN `fyp_classes` fc ON mc.`class_id` = fc.`id`
                 JOIN `departments` d ON fc.`department_id` = d.`id`
                 WHERE mc.`meeting_id` = ?
                 ORDER BY fc.`name` ASC, fc.`section` ASC",
                [$meetingId]
            );
            if (!empty($rows)) {
                return $rows;
            }
        }

        if ($fallbackClassId && $fallbackClassId > 0) {
            $single = Database::fetchAll(
                "SELECT fc.`id`, fc.`name`, fc.`class_code`, fc.`department_id`, fc.`section`,
                        fc.`academic_session`, fc.`semester`, fc.`primary_supervisor_id`,
                        d.`name` AS `department_name`, d.`code` AS `department_code`
                 FROM `fyp_classes` fc
                 JOIN `departments` d ON fc.`department_id` = d.`id`
                 WHERE fc.`id` = ?",
                [$fallbackClassId]
            );
            return $single;
        }

        return [];
    }

    /**
     * Format display helper fields & associated classes on a meeting row.
     */
    private static function enrichMeetingRow(array $m): array
    {
        $tz = new DateTimeZone(Config::get('app.timezone', self::TIMEZONE));
        $startDt = DateTime::createFromFormat('Y-m-d H:i:s', ($m['meeting_date'] ?? '1970-01-01') . ' ' . substr((string)($m['start_time'] ?? '00:00:00'), 0, 8), $tz);
        $m['date_formatted'] = $startDt ? $startDt->format('M d, Y') : (string)($m['meeting_date'] ?? '');
        $m['day_date_formatted'] = $startDt ? $startDt->format('l, M d, Y') : $m['date_formatted'];
        $m['start_time_formatted'] = $startDt ? $startDt->format('h:i A') : (string)($m['start_time'] ?? '');

        if (!empty($m['end_time'])) {
            $endDt = DateTime::createFromFormat('Y-m-d H:i:s', ($m['meeting_date'] ?? '1970-01-01') . ' ' . substr((string)$m['end_time'], 0, 8), $tz);
            $m['end_time_formatted'] = $endDt ? $endDt->format('h:i A') : (string)$m['end_time'];
        } else {
            $m['end_time_formatted'] = null;
        }

        $m['timezone_label'] = self::TIMEZONE_LABEL;
        $m['bucket'] = self::classifyMeetingBucket($m);
        $m['is_past_unclosed'] = (($m['status'] ?? '') === 'scheduled' && $m['bucket'] === 'completed');
        $m['has_safe_url'] = self::isSafeExternalUrl($m['meeting_url'] ?? '');

        if (!isset($m['classes']) && !empty($m['id'])) {
            $m['classes'] = self::fetchMeetingClasses((int)$m['id'], !empty($m['class_id']) ? (int)$m['class_id'] : null);
        }
        $classes = $m['classes'] ?? [];
        if (!empty($classes)) {
            $m['classes_display'] = implode(', ', array_map(fn($c) => $c['name'], $classes));
            if (empty($m['department_id'])) {
                $m['department_id'] = (int)($classes[0]['department_id'] ?? 0);
            }
            if (empty($m['department_name'])) {
                $m['department_name'] = (string)($classes[0]['department_name'] ?? '');
            }
        } else {
            $m['classes_display'] = (string)($m['class_name'] ?? 'Class');
        }

        return $m;
    }

    /**
     * Fetch supervisor meetings segmented into upcoming, completed, and cancelled, strictly scoped to authorized classes.
     */
    public static function getSupervisorMeetingsGrouped(int $supervisorId): array
    {
        $empty = ['upcoming' => [], 'completed' => [], 'cancelled' => [], 'all' => []];
        if ($supervisorId <= 0 || !self::tablesExist()) {
            return $empty;
        }

        $multiClass = self::hasMultiClassSupport();
        $multiAuthSql = $multiClass
            ? "OR EXISTS (
                   SELECT 1 FROM `meeting_classes` mc2
                   JOIN `fyp_classes` fc2 ON mc2.`class_id` = fc2.`id`
                   LEFT JOIN `class_supervisors` cs2 ON cs2.`class_id` = fc2.`id` AND cs2.`supervisor_id` = ? AND cs2.`status` = 'active'
                   WHERE mc2.`meeting_id` = sm.`id` AND (fc2.`primary_supervisor_id` = ? OR cs2.`supervisor_id` IS NOT NULL)
               )"
            : '';
        $deptSelect = $multiClass
            ? "COALESCE(sm.`department_id`, fc.`department_id`) AS `department_id`,"
            : "fc.`department_id`,";

        $sql = "
            SELECT
                sm.*,
                {$deptSelect}
                d.`name` AS `department_name`,
                fc.`name` AS `class_name`, fc.`class_code`, fc.`primary_supervisor_id`,
                sup.`name` AS `supervisor_name`,
                (SELECT COUNT(*) FROM `meeting_participants` mp WHERE mp.`meeting_id` = sm.`id`) AS `participants_count`
            FROM `supervisor_meetings` sm
            JOIN `fyp_classes` fc ON sm.`class_id` = fc.`id`
            JOIN `departments` d ON " . ($multiClass ? "COALESCE(sm.`department_id`, fc.`department_id`)" : "fc.`department_id`") . " = d.`id`
            JOIN `users` sup ON sm.`supervisor_id` = sup.`id`
            LEFT JOIN `class_supervisors` cs
              ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (sm.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL {$multiAuthSql})
            ORDER BY sm.`meeting_date` ASC, sm.`start_time` ASC, sm.`id` DESC
        ";

        $params = $multiClass
            ? [$supervisorId, $supervisorId, $supervisorId, $supervisorId, $supervisorId]
            : [$supervisorId, $supervisorId, $supervisorId];

        $rows = Database::fetchAll($sql, $params);

        $grouped = $empty;
        foreach ($rows as $r) {
            $r = self::enrichMeetingRow($r);
            $r['target_summary'] = self::getTargetSummaryText((int)$r['id'], (string)$r['target_mode'], null, $r['classes'] ?? []);
            $r['can_modify'] = self::canSupervisorModifyMeeting($supervisorId, $r);
            $grouped['all'][] = $r;
            $grouped[$r['bucket']][] = $r;
        }

        usort($grouped['completed'], fn($a, $b) => strcmp($b['meeting_date'] . $b['start_time'], $a['meeting_date'] . $a['start_time']));
        usort($grouped['cancelled'], fn($a, $b) => strcmp($b['updated_at'] ?? $b['meeting_date'], $a['updated_at'] ?? $a['meeting_date']));

        return $grouped;
    }

    /**
     * Evaluate modify authority across every class attached to the meeting.
     */
    private static function canSupervisorModifyMeeting(int $supervisorId, array $meeting): bool
    {
        $classes = $meeting['classes'] ?? [];
        if (empty($classes) && !empty($meeting['class_id'])) {
            $classes = [['id' => (int)$meeting['class_id'], 'primary_supervisor_id' => (int)($meeting['primary_supervisor_id'] ?? 0)]];
        }
        if (empty($classes)) {
            return false;
        }

        $isCreator = ((int)($meeting['supervisor_id'] ?? 0) === $supervisorId);
        $isPrimaryOfAll = true;
        foreach ($classes as $c) {
            $cid = (int)$c['id'];
            if (!self::canManageClassMeetings($supervisorId, $cid)) {
                return false;
            }
            if ((int)($c['primary_supervisor_id'] ?? 0) !== $supervisorId) {
                $isPrimaryOfAll = false;
            }
        }

        return $isCreator || $isPrimaryOfAll;
    }

    /**
     * Get compact upcoming meetings list for supervisor dashboard widget.
     */
    public static function getSupervisorUpcomingMeetings(int $supervisorId, int $limit = 5): array
    {
        $grouped = self::getSupervisorMeetingsGrouped($supervisorId);
        return array_slice($grouped['upcoming'], 0, max(1, $limit));
    }

    /**
     * Fetch detailed meeting record for an authorized supervisor.
     */
    public static function getMeetingDetailForSupervisor(int $meetingId, int $supervisorId): ?array
    {
        if ($meetingId <= 0 || $supervisorId <= 0 || !self::tablesExist()) {
            return null;
        }

        $multiClass = self::hasMultiClassSupport();
        $deptSelect = $multiClass
            ? "COALESCE(sm.`department_id`, fc.`department_id`) AS `department_id`,"
            : "fc.`department_id`,";

        $sql = "
            SELECT
                sm.*,
                {$deptSelect}
                d.`name` AS `department_name`,
                fc.`name` AS `class_name`, fc.`class_code`, fc.`primary_supervisor_id`,
                sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                canc.`name` AS `cancelled_by_name`
            FROM `supervisor_meetings` sm
            JOIN `fyp_classes` fc ON sm.`class_id` = fc.`id`
            JOIN `departments` d ON " . ($multiClass ? "COALESCE(sm.`department_id`, fc.`department_id`)" : "fc.`department_id`") . " = d.`id`
            JOIN `users` sup ON sm.`supervisor_id` = sup.`id`
            LEFT JOIN `users` canc ON sm.`cancelled_by` = canc.`id`
            WHERE sm.`id` = ?
            LIMIT 1
        ";
        $meeting = Database::fetchOne($sql, [$meetingId]);
        if (!$meeting) {
            return null;
        }

        $classes = self::fetchMeetingClasses($meetingId, (int)$meeting['class_id']);
        $meeting['classes'] = $classes;

        $isAuthorized = ((int)$meeting['supervisor_id'] === $supervisorId);
        if (!$isAuthorized) {
            foreach ($classes as $c) {
                if (self::canViewClassMeetings($supervisorId, (int)$c['id'])) {
                    $isAuthorized = true;
                    break;
                }
            }
        }
        if (!$isAuthorized) {
            return null;
        }

        $meeting = self::enrichMeetingRow($meeting);
        $meeting['can_modify'] = self::canSupervisorModifyMeeting($supervisorId, $meeting);
        $meeting['targets'] = self::fetchMeetingTargets($meetingId);
        $meeting['target_summary'] = self::getTargetSummaryText($meetingId, (string)$meeting['target_mode'], $meeting['targets'], $classes);
        $meeting['participants'] = self::fetchMeetingParticipants($meetingId);
        $meeting['history'] = Database::fetchAll(
            "SELECT mh.*, u.`name` AS `actor_name`
             FROM `meeting_history` mh
             LEFT JOIN `users` u ON mh.`actor_user_id` = u.`id`
             WHERE mh.`meeting_id` = ?
             ORDER BY mh.`created_at` DESC, mh.`id` DESC",
            [$meetingId]
        );
        $meeting['notes'] = Database::fetchOne(
            "SELECT * FROM `meeting_notes` WHERE `meeting_id` = ? LIMIT 1",
            [$meetingId]
        );

        return $meeting;
    }

    /**
     * Fetch student meetings grouped cleanly using actual participant records.
     */
    public static function getStudentMeetingsGrouped(int $studentId): array
    {
        $empty = ['upcoming' => [], 'completed' => [], 'cancelled' => [], 'all' => []];
        if ($studentId <= 0 || !self::tablesExist()) {
            return $empty;
        }

        $sql = "
            SELECT
                sm.`id`, sm.`class_id`, sm.`supervisor_id`, sm.`broadcast_id`, sm.`title`, sm.`meeting_type`,
                sm.`meeting_date`, sm.`start_time`, sm.`end_time`, sm.`duration_minutes`, sm.`timezone`,
                sm.`agenda`, sm.`meeting_url`, sm.`physical_venue`, sm.`instructions`, sm.`target_mode`,
                sm.`status`, sm.`reschedule_count`, sm.`last_rescheduled_at`, sm.`cancellation_reason`,
                sm.`cancelled_at`, sm.`completed_at`, sm.`created_at`, sm.`updated_at`,
                fc.`name` AS `class_name`, fc.`class_code`,
                d.`name` AS `department_name`,
                sup.`name` AS `supervisor_name`,
                mp.`class_id` AS `participant_class_id`,
                mp.`group_id` AS `participant_group_id`,
                mp.`solo_project_id` AS `participant_solo_project_id`,
                mp.`is_leader` AS `participant_is_leader`,
                mp.`is_solo` AS `participant_is_solo`,
                fg.`group_code`, fg.`title` AS `group_title`,
                spj.`title` AS `solo_title`
            FROM `meeting_participants` mp
            JOIN `supervisor_meetings` sm ON mp.`meeting_id` = sm.`id`
            JOIN `fyp_classes` fc ON mp.`class_id` = fc.`id`
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `users` sup ON sm.`supervisor_id` = sup.`id`
            LEFT JOIN `fyp_groups` fg ON mp.`group_id` = fg.`id`
            LEFT JOIN `solo_projects` spj ON mp.`solo_project_id` = spj.`id`
            WHERE mp.`student_id` = ?
            ORDER BY sm.`meeting_date` ASC, sm.`start_time` ASC, sm.`id` DESC
        ";

        $rows = Database::fetchAll($sql, [$studentId]);
        $grouped = $empty;
        foreach ($rows as $r) {
            $r = self::enrichMeetingRow($r);
            $r['project_label'] = !empty($r['group_code'])
                ? ($r['group_code'] . (!empty($r['group_title']) ? ' — ' . $r['group_title'] : ''))
                : (!empty($r['solo_title']) ? 'Solo — ' . $r['solo_title'] : 'Solo Project');
            $grouped['all'][] = $r;
            $grouped[$r['bucket']][] = $r;
        }

        usort($grouped['completed'], fn($a, $b) => strcmp($b['meeting_date'] . $b['start_time'], $a['meeting_date'] . $a['start_time']));
        usort($grouped['cancelled'], fn($a, $b) => strcmp($b['updated_at'] ?? $b['meeting_date'], $a['updated_at'] ?? $a['meeting_date']));

        return $grouped;
    }

    /**
     * Get compact upcoming meetings list for student dashboard widget.
     */
    public static function getStudentUpcomingMeetings(int $studentId, int $limit = 4): array
    {
        $grouped = self::getStudentMeetingsGrouped($studentId);
        return array_slice($grouped['upcoming'], 0, max(1, $limit));
    }

    /**
     * Fetch student-authorized meeting detail (strict participant check; excludes `private_notes`!).
     */
    public static function getMeetingDetailForStudent(int $meetingId, int $studentId): ?array
    {
        if ($meetingId <= 0 || $studentId <= 0 || !self::tablesExist()) {
            return null;
        }

        $sql = "
            SELECT
                sm.`id`, sm.`class_id`, sm.`supervisor_id`, sm.`broadcast_id`, sm.`title`, sm.`meeting_type`,
                sm.`meeting_date`, sm.`start_time`, sm.`end_time`, sm.`duration_minutes`, sm.`timezone`,
                sm.`agenda`, sm.`meeting_url`, sm.`physical_venue`, sm.`instructions`, sm.`target_mode`,
                sm.`status`, sm.`reschedule_count`, sm.`last_rescheduled_at`, sm.`cancellation_reason`,
                sm.`cancelled_at`, sm.`completed_at`, sm.`created_at`, sm.`updated_at`,
                fc.`name` AS `class_name`, fc.`class_code`,
                d.`name` AS `department_name`,
                sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                mp.`group_id` AS `participant_group_id`,
                mp.`solo_project_id` AS `participant_solo_project_id`,
                mp.`is_leader` AS `participant_is_leader`,
                mp.`is_solo` AS `participant_is_solo`,
                fg.`group_code`, fg.`title` AS `group_title`,
                spj.`title` AS `solo_title`
            FROM `meeting_participants` mp
            JOIN `supervisor_meetings` sm ON mp.`meeting_id` = sm.`id`
            JOIN `fyp_classes` fc ON mp.`class_id` = fc.`id`
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `users` sup ON sm.`supervisor_id` = sup.`id`
            LEFT JOIN `fyp_groups` fg ON mp.`group_id` = fg.`id`
            LEFT JOIN `solo_projects` spj ON mp.`solo_project_id` = spj.`id`
            WHERE mp.`meeting_id` = ? AND mp.`student_id` = ?
            LIMIT 1
        ";
        $meeting = Database::fetchOne($sql, [$meetingId, $studentId]);
        if (!$meeting) {
            return null;
        }

        $meeting = self::enrichMeetingRow($meeting);
        $meeting['project_label'] = !empty($meeting['group_code'])
            ? ($meeting['group_code'] . (!empty($meeting['group_title']) ? ' — ' . $meeting['group_title'] : ''))
            : (!empty($meeting['solo_title']) ? 'Solo — ' . $meeting['solo_title'] : 'Solo Project');

        // Student-safe notes ONLY (explicitly exclude `private_notes`)
        $meeting['notes'] = Database::fetchOne(
            "SELECT `discussion_summary`, `progress_observations`, `next_steps`, `followup_instructions`, `updated_at`
             FROM `meeting_notes`
             WHERE `meeting_id` = ?
             LIMIT 1",
            [$meetingId]
        );

        $meeting['history'] = Database::fetchAll(
            "SELECT `event_type`, `summary`, `created_at`
             FROM `meeting_history`
             WHERE `meeting_id` = ? AND `event_type` != 'reminder_sent'
             ORDER BY `created_at` DESC, `id` DESC",
            [$meetingId]
        );

        return $meeting;
    }

    private static function fetchMeetingTargets(int $meetingId): array
    {
        return Database::fetchAll(
            "SELECT mt.*, fg.`group_code`, fg.`title` AS `group_title`,
                    spj.`title` AS `solo_title`, solo_u.`name` AS `solo_student_name`
             FROM `meeting_targets` mt
             LEFT JOIN `fyp_groups` fg ON mt.`group_id` = fg.`id`
             LEFT JOIN `solo_projects` spj ON mt.`solo_project_id` = spj.`id`
             LEFT JOIN `users` solo_u ON spj.`student_id` = solo_u.`id`
             WHERE mt.`meeting_id` = ?
             ORDER BY mt.`id` ASC",
            [$meetingId]
        );
    }

    private static function fetchMeetingParticipants(int $meetingId): array
    {
        $rows = Database::fetchAll(
            "SELECT mp.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no`,
                    COALESCE(fg.`group_code`, CONCAT('SOLO-', spj.`id`), 'SOLO') AS `group_code`,
                    COALESCE(fg.`title`, spj.`title`, 'Solo Project') AS `group_title`,
                    fc.`name` AS `class_name`
             FROM `meeting_participants` mp
             JOIN `users` u ON mp.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `fyp_groups` fg ON mp.`group_id` = fg.`id`
             LEFT JOIN `solo_projects` spj ON mp.`solo_project_id` = spj.`id`
             JOIN `fyp_classes` fc ON mp.`class_id` = fc.`id`
             WHERE mp.`meeting_id` = ?
             ORDER BY fc.`name` ASC, mp.`group_id` ASC, mp.`is_leader` DESC, u.`name` ASC",
            [$meetingId]
        );

        foreach ($rows as &$r) {
            if (!empty($r['is_solo'])) {
                $r['role_label'] = 'Solo Student';
            } elseif (!empty($r['is_leader'])) {
                $r['role_label'] = 'Group Leader';
            } else {
                $r['role_label'] = 'Group Member';
            }
        }
        unset($r);
        return $rows;
    }

    private static function getTargetSummaryText(int $meetingId, string $targetMode, ?array $targets = null, array $classes = []): string
    {
        $classCount = count($classes);
        $targets = $targets ?? self::fetchMeetingTargets($meetingId);
        if ($targetMode === 'all_authorized') {
            $classWord = $classCount === 1 ? '1 Class' : "{$classCount} Classes";
            return "{$classWord} · All Groups & Solo Students (" . count($targets) . ' projects)';
        }
        $labels = [];
        foreach ($targets as $t) {
            if (!empty($t['group_code'])) {
                $labels[] = $t['group_code'];
            } elseif (!empty($t['solo_student_name'])) {
                $labels[] = 'Solo: ' . $t['solo_student_name'];
            } elseif (!empty($t['solo_project_id'])) {
                $labels[] = 'SOLO-' . (int)$t['solo_project_id'];
            }
        }
        if (empty($labels)) {
            return $targetMode === 'selected_solo' ? 'Selected Solo Students' : 'Selected FYP Groups';
        }
        if (count($labels) > 4) {
            return implode(', ', array_slice($labels, 0, 4)) . ' +' . (count($labels) - 4) . ' more';
        }
        return implode(', ', $labels);
    }

    /**
     * Dispatch automated due meeting reminders cleanly (skipping cancelled/completed and deduplicating by scheduled timestamp).
     */
    public static function processDueMeetingReminders(): array
    {
        if (!self::tablesExist()) {
            return ['checked' => 0, 'reminded_meetings' => 0, 'queued_emails' => 0, 'skipped' => 'tables_missing'];
        }

        $tz = new DateTimeZone(Config::get('app.timezone', self::TIMEZONE));
        $nowPkt = new DateTime('now', $tz);
        $nowDate = $nowPkt->format('Y-m-d');
        $maxDate = (clone $nowPkt)->modify('+3 days')->format('Y-m-d');

        $meetings = Database::fetchAll(
            "SELECT sm.*, fc.`name` AS `class_name`, fc.`class_code`, d.`name` AS `department_name`, sup.`name` AS `supervisor_name`
             FROM `supervisor_meetings` sm
             JOIN `fyp_classes` fc ON sm.`class_id` = fc.`id`
             JOIN `departments` d ON fc.`department_id` = d.`id`
             JOIN `users` sup ON sm.`supervisor_id` = sup.`id`
             WHERE sm.`status` = 'scheduled'
               AND sm.`reminder_hours_before` > 0
               AND sm.`meeting_date` BETWEEN ? AND ?
             ORDER BY sm.`meeting_date` ASC, sm.`start_time` ASC",
            [$nowDate, $maxDate]
        );

        $remindedMeetings = 0;
        $queuedEmails = 0;

        foreach ($meetings as $m) {
            $meetingId = (int)$m['id'];
            $hoursBefore = (int)($m['reminder_hours_before'] ?? 24);
            $schedStr = $m['meeting_date'] . ' ' . substr((string)$m['start_time'], 0, 8);
            $meetingDt = DateTime::createFromFormat('Y-m-d H:i:s', $schedStr, $tz);
            if (!$meetingDt || $meetingDt <= $nowPkt) {
                continue;
            }

            $windowStartDt = (clone $meetingDt)->modify("-{$hoursBefore} hours");
            if ($nowPkt < $windowStartDt) {
                continue;
            }

            $dueParticipants = Database::fetchAll(
                "SELECT mp.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                        COALESCE(fg.`group_code`, CONCAT('SOLO-', spj.`id`), 'SOLO') AS `group_code`
                 FROM `meeting_participants` mp
                 JOIN `users` u ON mp.`student_id` = u.`id` AND u.`status` = 'active' AND u.`role` = 'student'
                 LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                 LEFT JOIN `fyp_groups` fg ON mp.`group_id` = fg.`id`
                 LEFT JOIN `solo_projects` spj ON mp.`solo_project_id` = spj.`id`
                 WHERE mp.`meeting_id` = ?
                   AND us.`id` IS NULL
                   AND (mp.`reminder_for_datetime` IS NULL OR mp.`reminder_for_datetime` != ?)",
                [$meetingId, $schedStr]
            );

            if (empty($dueParticipants)) {
                continue;
            }

            $mEnriched = self::enrichMeetingRow($m);
            $remKeyDate = $meetingDt->format('YmdHi');

            foreach ($dueParticipants as $p) {
                $stuId = (int)$p['student_id'];
                Database::execute(
                    "UPDATE `meeting_participants`
                     SET `reminder_sent_at` = UTC_TIMESTAMP(), `reminder_for_datetime` = ?
                     WHERE `meeting_id` = ? AND `student_id` = ?",
                    [$schedStr, $meetingId, $stuId]
                );

                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'meeting_reminder', ?, ?, ?, UTC_TIMESTAMP())",
                    [
                        $stuId,
                        "Meeting Reminder: {$m['title']}",
                        "Upcoming {$m['meeting_type']} FYP meeting on {$mEnriched['date_formatted']} at {$mEnriched['start_time_formatted']} (PKT).",
                        $meetingId,
                    ]
                );
            }

            Database::execute(
                "INSERT INTO `meeting_history` (`meeting_id`, `actor_user_id`, `event_type`, `summary`, `created_at`)
                 VALUES (?, NULL, 'reminder_sent', ?, UTC_TIMESTAMP())",
                [$meetingId, 'Automated reminder queued for ' . count($dueParticipants) . ' participants.']
            );

            $queuedEmails += self::enqueueMeetingEmails(
                $meetingId,
                'meeting_reminder',
                "GradTrack — Reminder: Upcoming FYP Meeting ({$m['title']})",
                $mEnriched,
                trim((string)$m['supervisor_name']),
                $dueParticipants,
                "meeting_{$meetingId}_rem_{$remKeyDate}"
            );

            $remindedMeetings++;
        }

        return [
            'checked' => count($meetings),
            'reminded_meetings' => $remindedMeetings,
            'queued_emails' => $queuedEmails,
        ];
    }

    /**
     * Queue HTML & plain-text emails for all targeted participants post-transaction.
     */
    private static function enqueueMeetingEmails(
        int $meetingId,
        string $eventType,
        string $emailSubject,
        array $meetingMeta,
        string $supervisorName,
        array $recipients,
        string $keyPrefix,
        ?array $previousSnapshot = null
    ): int {
        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if ($baseUrl === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $portalUrl = "{$baseUrl}/student/meetings/{$meetingId}";

        $enriched = self::enrichMeetingRow($meetingMeta);
        $queuedCount = 0;

        foreach ($recipients as $recip) {
            $studentId = (int)($recip['student_id'] ?? 0);
            $studentEmail = trim((string)($recip['student_email'] ?? ''));
            $studentName = trim((string)($recip['student_name'] ?? 'Student'));
            $groupCode = trim((string)($recip['group_code'] ?? 'Project'));
            $canContactSup = !empty($recip['is_leader']) || !empty($recip['is_solo']);

            if ($studentId <= 0 || $studentEmail === '') {
                continue;
            }

            $payload = [
                'event_type' => $eventType,
                'student_name' => $studentName,
                'supervisor_name' => $supervisorName,
                'department_name' => $enriched['department_name'] ?? '',
                'class_name' => $enriched['classes_display'] ?: ($enriched['class_name'] ?? 'Academic Class'),
                'group_code' => $groupCode,
                'title' => $enriched['title'] ?? 'FYP Meeting',
                'meeting_type' => ucfirst((string)($enriched['meeting_type'] ?? 'online')),
                'date_display' => $enriched['day_date_formatted'] ?: ($enriched['meeting_date'] ?? ''),
                'time_display' => $enriched['start_time_formatted']
                    . (!empty($enriched['end_time_formatted']) ? ' - ' . $enriched['end_time_formatted'] : '')
                    . (!empty($enriched['duration_minutes']) ? ' (' . (int)$enriched['duration_minutes'] . ' mins)' : '')
                    . ' · ' . self::TIMEZONE_LABEL,
                'meeting_url' => $enriched['has_safe_url'] ? (string)$enriched['meeting_url'] : '',
                'physical_venue' => (string)($enriched['physical_venue'] ?? ''),
                'agenda' => (string)($enriched['agenda'] ?? ''),
                'instructions' => (string)($enriched['instructions'] ?? ''),
                'cancellation_reason' => (string)($enriched['cancellation_reason'] ?? ''),
                'status' => (string)($enriched['status'] ?? 'scheduled'),
                'previous_snapshot' => $previousSnapshot,
                'portal_url' => $portalUrl,
                'can_contact_supervisor' => $canContactSup,
            ];

            $bodyHtml = self::buildMeetingEmailHtml($payload);
            $bodyPlain = self::buildMeetingEmailPlain($payload);
            $idemKey = "{$keyPrefix}_stu_{$studentId}";

            try {
                $jobId = EmailQueueService::enqueue(
                    $eventType,
                    $studentId,
                    $studentEmail,
                    $emailSubject,
                    $bodyHtml,
                    $bodyPlain,
                    $idemKey
                );
                if ($jobId) {
                    $queuedCount++;
                }
            } catch (\Throwable $e) {
                Logger::error("[MeetingService] Failed queuing email for student {$studentId}: " . $e->getMessage());
            }
        }

        return $queuedCount;
    }

    private static function buildMeetingEmailHtml(array $p): string
    {
        $isCancelled = ($p['event_type'] === 'meeting_cancelled' || $p['status'] === 'cancelled');
        $isRescheduled = ($p['event_type'] === 'meeting_rescheduled');
        $isReminder = ($p['event_type'] === 'meeting_reminder');

        $bannerBg = $isCancelled ? '#fef2f2' : ($isRescheduled ? '#fffbeb' : ($isReminder ? '#eff6ff' : '#f0fdf4'));
        $bannerBorder = $isCancelled ? '#ef4444' : ($isRescheduled ? '#f59e0b' : ($isReminder ? '#3b82f6' : '#16a34a'));
        $bannerHeading = $isCancelled
            ? 'FYP Meeting Cancelled'
            : ($isRescheduled ? 'FYP Meeting Rescheduled' : ($isReminder ? 'Upcoming FYP Meeting Reminder' : 'New FYP Meeting Scheduled'));

        $escStudent = htmlspecialchars($p['student_name'], ENT_QUOTES, 'UTF-8');
        $escSup = htmlspecialchars($p['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escDept = htmlspecialchars($p['department_name'] ?? '', ENT_QUOTES, 'UTF-8');
        $escClass = htmlspecialchars($p['class_name'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8');
        $escTitle = htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8');
        $escType = htmlspecialchars($p['meeting_type'], ENT_QUOTES, 'UTF-8');
        $escDate = htmlspecialchars($p['date_display'], ENT_QUOTES, 'UTF-8');
        $escTime = htmlspecialchars($p['time_display'], ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($p['portal_url'], ENT_QUOTES, 'UTF-8');
        $escVenue = htmlspecialchars($p['physical_venue'], ENT_QUOTES, 'UTF-8');
        $escMeetUrl = htmlspecialchars($p['meeting_url'], ENT_QUOTES, 'UTF-8');
        $escReason = nl2br(htmlspecialchars($p['cancellation_reason'], ENT_QUOTES, 'UTF-8'));
        $escAgenda = nl2br(htmlspecialchars($p['agenda'], ENT_QUOTES, 'UTF-8'));
        $escInstr = nl2br(htmlspecialchars($p['instructions'], ENT_QUOTES, 'UTF-8'));

        $prevBlock = '';
        if ($isRescheduled && !empty($p['previous_snapshot'])) {
            $prevDate = htmlspecialchars((string)($p['previous_snapshot']['meeting_date'] ?? ''), ENT_QUOTES, 'UTF-8');
            $prevStart = htmlspecialchars(substr((string)($p['previous_snapshot']['start_time'] ?? ''), 0, 5), ENT_QUOTES, 'UTF-8');
            $prevBlock = "<div style='background:#f8fafc;border:1px solid #e2e8f0;padding:10px 14px;border-radius:6px;margin-bottom:16px;font-size:0.88rem;color:#64748b;'>
                <strong>Previous Schedule:</strong> {$prevDate} at {$prevStart} (PKT)
            </div>";
        }

        $deptRow = $escDept !== '' ? "<tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Department:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escDept}</td></tr>" : '';
        $venueRow = $escVenue !== '' ? "<tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Physical Venue:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escVenue}</td></tr>" : '';
        $linkRow = (!$isCancelled && $escMeetUrl !== '') ? "<tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Meeting Link:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'><a href='{$escMeetUrl}' style='color:#1d4ed8;'>{$escMeetUrl}</a></td></tr>" : '';
        $cancelBlock = ($isCancelled && $escReason !== '') ? "<div style='background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:6px;margin-bottom:16px;'><strong>Cancellation Reason:</strong><br>{$escReason}</div>" : '';
        $agendaBlock = $escAgenda !== '' ? "<div style='background:#f8fafc;border:1px solid #e2e8f0;padding:12px;border-radius:6px;margin-bottom:14px;'><strong>Agenda:</strong><br>{$escAgenda}</div>" : '';
        $instrBlock = $escInstr !== '' ? "<div style='background:#f8fafc;border:1px solid #e2e8f0;padding:12px;border-radius:6px;margin-bottom:14px;'><strong>Instructions:</strong><br>{$escInstr}</div>" : '';
        $joinBtn = (!$isCancelled && $escMeetUrl !== '') ? "<a href='{$escMeetUrl}' style='background:#16a34a;color:#fff;padding:11px 22px;text-decoration:none;border-radius:6px;font-weight:bold;display:inline-block;margin:4px;'>Join Meeting</a>" : '';
        $footerHelp = !empty($p['can_contact_supervisor'])
            ? 'If you have questions, use your private Contact Supervisor channel in GradTrack.'
            : 'Please coordinate with your Group Leader via Group Chat if you have questions.';

        return "
            <div style='font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",Roboto,Helvetica,Arial,sans-serif;line-height:1.6;color:#1e293b;max-width:620px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;background:#ffffff;'>
                <div style='text-align:center;margin-bottom:20px;'>
                    <h2 style='color:#1a56db;margin:0 0 4px 0;'>GradTrack FYP System</h2>
                    <span style='font-size:0.88rem;color:#64748b;'>FYP Meeting Notification</span>
                </div>
                <div style='background:{$bannerBg};border-left:4px solid {$bannerBorder};padding:12px 16px;border-radius:6px;margin-bottom:18px;'>
                    <h3 style='margin:0;color:#0f172a;font-size:1.1rem;'>{$bannerHeading}</h3>
                </div>
                <p>Hello <strong>{$escStudent}</strong>,</p>
                {$prevBlock}
                {$cancelBlock}
                <table style='width:100%;border-collapse:collapse;margin-bottom:18px;font-size:0.92rem;'>
                    <tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;width:34%;'>Meeting Title:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;font-weight:bold;'>{$escTitle}</td></tr>
                    <tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Supervisor:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escSup}</td></tr>
                    {$deptRow}
                    <tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Classes / Project:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escClass} ({$escGroup})</td></tr>
                    <tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Type:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escType}</td></tr>
                    <tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Date:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escDate}</td></tr>
                    <tr><td style='padding:9px 12px;border:1px solid #e2e8f0;background:#f8fafc;font-weight:bold;'>Time:</td><td style='padding:9px 12px;border:1px solid #e2e8f0;'>{$escTime}</td></tr>
                    {$venueRow}
                    {$linkRow}
                </table>
                {$agendaBlock}
                {$instrBlock}
                <div style='text-align:center;margin:22px 0;'>
                    {$joinBtn}
                    <a href='{$escUrl}' style='background:#1a56db;color:#fff;padding:11px 22px;text-decoration:none;border-radius:6px;font-weight:bold;display:inline-block;margin:4px;'>View Meeting in GradTrack</a>
                </div>
                <div style='background:#f1f5f9;border-radius:6px;padding:12px;font-size:0.84rem;color:#64748b;text-align:center;'>
                    {$footerHelp}
                </div>
            </div>
        ";
    }

    private static function buildMeetingEmailPlain(array $p): string
    {
        $lines = [
            "GradTrack FYP System — Meeting Update",
            "Hello {$p['student_name']},",
            "",
            "Meeting: {$p['title']}",
            "Status: " . ucfirst($p['status']),
            "Supervisor: {$p['supervisor_name']}",
        ];
        if (!empty($p['department_name'])) {
            $lines[] = "Department: {$p['department_name']}";
        }
        $lines = array_merge($lines, [
            "Classes / Project: {$p['class_name']} ({$p['group_code']})",
            "Type: {$p['meeting_type']}",
            "Date: {$p['date_display']}",
            "Time: {$p['time_display']}",
        ]);
        if ($p['physical_venue'] !== '') {
            $lines[] = "Venue: {$p['physical_venue']}";
        }
        if ($p['status'] !== 'cancelled' && $p['meeting_url'] !== '') {
            $lines[] = "Meeting Link: {$p['meeting_url']}";
        }
        if ($p['cancellation_reason'] !== '') {
            $lines[] = "Cancellation Reason: {$p['cancellation_reason']}";
        }
        if ($p['agenda'] !== '') {
            $lines[] = "\nAgenda:\n{$p['agenda']}";
        }
        if ($p['instructions'] !== '') {
            $lines[] = "\nInstructions:\n{$p['instructions']}";
        }
        $lines[] = "\nView details in GradTrack: {$p['portal_url']}";
        return implode("\n", $lines);
    }
}
