<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;

class ProposalPdfService
{
    private static function getStorageDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/proposals';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Generate or retrieve authoritative proposal PDF for a specific version.
     *
     * Always includes authoritative Student & Academic Details from GradTrack DB records.
     * Preserves any originally uploaded PDF in storage untouched.
     * For legacy file-only proposals (no structured sections), generates an authoritative
     * details cover and appends the original uploaded PDF pages when compatible.
     */
    public static function getOrGeneratePdfPath(int $versionId): array
    {
        $sql = "SELECT pv.*, p.`group_id`, p.`solo_project_id`,
                       COALESCE(fg.`title`, sp_proj.`title`, 'Solo Project') AS `group_name`,
                       sf.`disk_key`, sf.`mime_type`, sf.`size_bytes`
                FROM `proposal_versions` pv
                JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                LEFT JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
                LEFT JOIN `solo_projects` sp_proj ON p.`solo_project_id` = sp_proj.`id`
                LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                WHERE pv.`id` = ?";
        $pv = Database::fetchOne($sql, [$versionId]);
        if (!$pv) {
            throw new RuntimeException("Proposal version not found.");
        }

        $groupName = $pv['group_name'] ?? 'Proposal';
        $downloadFilename = ProposalService::sanitizeGroupFilename($groupName);

        // If an uploaded PDF exists, return the saved PDF directly without extraction
        if (!empty($pv['file_id']) && !empty($pv['disk_key'])) {
            $existingPath = self::getStorageDir() . '/' . $pv['disk_key'];
            if (is_file($existingPath)) {
                return [
                    'file_path'         => $existingPath,
                    'download_filename' => $downloadFilename,
                    'mime_type'         => $pv['mime_type'] ?? 'application/pdf',
                    'size_bytes'        => (int)($pv['size_bytes'] ?? filesize($existingPath)),
                    'version_no'        => (int)$pv['version_no'],
                    'group_name'        => $groupName,
                    'is_generated'      => false,
                ];
            }
        }

        // Generate authoritative PDF from saved version + live DB records
        $generatedPath = self::generateProposalPdf((int)$pv['id']);
        $fileSize = file_exists($generatedPath) ? (int)filesize($generatedPath) : 0;

        return [
            'file_path'         => $generatedPath,
            'download_filename' => $downloadFilename,
            'mime_type'         => 'application/pdf',
            'size_bytes'        => $fileSize,
            'version_no'        => (int)$pv['version_no'],
            'group_name'        => $groupName,
            'is_generated'      => true,
        ];
    }

    /**
     * Generate authoritative PDF for a proposal version (supports both Group & Solo,
     * unlimited multi-page expansion, and legacy uploaded-PDF compatibility).
     */
    public static function generateProposalPdf(int $versionId): string
    {
        $sql = "SELECT pv.*, p.`group_id`, p.`solo_project_id`, p.`status` AS `proposal_status`,
                       COALESCE(fg.`title`, sp_proj.`title`, 'Solo Project') AS `group_name`,
                       fg.`group_code` AS `group_code`,
                       COALESCE(fg.`leader_student_id`, sp_proj.`student_id`) AS `leader_student_id`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`,
                       fc.`academic_program`, fc.`academic_session`, fc.`section`,
                       dept.`name` AS `department_name`, dept.`code` AS `department_code`,
                       coh.`label` AS `cohort_label`,
                       sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                       leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sp.`roll_no` AS `leader_roll_no`,
                       sf.`disk_key` AS `uploaded_disk_key`, sf.`original_name` AS `uploaded_original_name`
                FROM `proposal_versions` pv
                JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                LEFT JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
                LEFT JOIN `solo_projects` sp_proj ON p.`solo_project_id` = sp_proj.`id`
                JOIN `fyp_classes` fc ON COALESCE(fg.`class_id`, sp_proj.`class_id`) = fc.`id`
                JOIN `departments` dept ON fc.`department_id` = dept.`id`
                LEFT JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
                JOIN `users` sup ON COALESCE(fg.`supervisor_id`, sp_proj.`supervisor_id`) = sup.`id`
                JOIN `users` leader ON COALESCE(fg.`leader_student_id`, sp_proj.`student_id`) = leader.`id`
                LEFT JOIN `student_profiles` sp ON leader.`id` = sp.`user_id`
                LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                WHERE pv.`id` = ?";
        $data = Database::fetchOne($sql, [$versionId]);
        if (!$data) {
            throw new RuntimeException("Proposal version #{$versionId} not found.");
        }

        $isSolo = empty($data['group_id']) && !empty($data['solo_project_id']);

        // Institution / University name from SettingsService
        $institutionName = 'Not provided';
        try {
            $uni = trim((string)SettingsService::get('university_name', ''));
            if ($uni !== '') {
                $institutionName = $uni;
            }
        } catch (\Throwable $e) {
            // Fallback silently
        }

        // Assigned Co-Supervisor(s) for the class
        $coSupervisors = [];
        if (!empty($data['class_id'])) {
            try {
                $coRows = Database::fetchAll(
                    "SELECT u.`name`
                     FROM `class_supervisors` cs
                     JOIN `users` u ON cs.`supervisor_id` = u.`id`
                     WHERE cs.`class_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
                     ORDER BY u.`name` ASC",
                    [(int)$data['class_id']]
                );
                foreach ($coRows as $cr) {
                    if (!empty($cr['name'])) {
                        $coSupervisors[] = trim((string)$cr['name']);
                    }
                }
            } catch (\Throwable $e) {
                // Ignore if table unavailable
            }
        }
        $coSupervisorText = !empty($coSupervisors) ? implode(', ', $coSupervisors) : 'None assigned';

        // Group members (excluding the Group Leader to avoid duplication)
        $otherMembers = [];
        if (!$isSolo && !empty($data['group_id'])) {
            $allMembers = GroupService::getGroupMembers((int)$data['group_id']);
            $leaderId = (int)($data['leader_student_id'] ?? 0);
            foreach ($allMembers as $m) {
                if ((int)($m['student_id'] ?? 0) === $leaderId || !empty($m['is_leader'])) {
                    continue;
                }
                $otherMembers[] = [
                    'name'    => trim((string)($m['student_name'] ?? 'Unknown')),
                    'roll_no' => trim((string)($m['roll_no'] ?? '')) ?: 'Not provided',
                ];
            }
        }

        // Structured 10 Proposal Sections (with legacy fallbacks)
        $introduction = self::normalizeSectionText($data['introduction'] ?: ($data['description'] ?: ($data['summary'] ?? '')));
        $objective = self::normalizeSectionText($data['objective'] ?: ($data['objectives'] ?? ''));

        $sections = [
            '01. Project Title'     => self::normalizeSectionText($data['title'] ?? ''),
            '02. Introduction'      => $introduction,
            '03. Problem Statement' => self::normalizeSectionText($data['problem_statement'] ?? ''),
            '04. Objective'         => $objective,
            '05. Scope'             => self::normalizeSectionText($data['scope'] ?? ''),
            '06. Methodology'       => self::normalizeSectionText($data['methodology'] ?? ''),
            '07. Resources'         => self::normalizeSectionText($data['resources'] ?? ''),
            '08. Project Timeline'  => self::normalizeSectionText(PlanningService::formatTimelineToText($data['project_timeline'] ?? '')),
            '09. Estimated Budget'  => self::normalizeSectionText($data['estimated_budget'] ?? ''),
            '10. Conclusion'        => self::normalizeSectionText($data['conclusion'] ?? ''),
        ];

        $hasStructuredBody = false;
        foreach ($sections as $k => $v) {
            if ($k !== '01. Project Title' && $v !== '') {
                $hasStructuredBody = true;
                break;
            }
        }

        if (!empty($data['technologies'])) {
            $sections['Technologies & Tools (Legacy)'] = self::normalizeSectionText($data['technologies']);
        }
        if (!empty($data['expected_outcomes'])) {
            $sections['Expected Outcomes & Deliverables (Legacy)'] = self::normalizeSectionText($data['expected_outcomes']);
        }
        if (!empty($data['additional_notes'])) {
            $sections['Additional Notes (Legacy)'] = self::normalizeSectionText($data['additional_notes']);
        }
        if (!empty($data['change_reason'])) {
            $sections['Proposal Change Request Reason (v' . $data['version_no'] . ')'] = self::normalizeSectionText($data['change_reason']);
        }

        // Resolve legacy uploaded PDF path if present
        $legacyUploadedPath = null;
        if (!empty($data['uploaded_disk_key'])) {
            $candidate = self::getStorageDir() . '/' . $data['uploaded_disk_key'];
            if (is_file($candidate)) {
                $legacyUploadedPath = $candidate;
            }
        }

        $pdf = new SimplePdfWriter();
        $pdf->setTitle(($data['title'] ?: 'FYP Proposal') . ' - GradTrack');
        $pdf->setAuthor('GradTrack FYP Management System');

        // Page 1: Official Header & Student / Academic Details Cover
        $pdf->addPage();

        // Top Navy Header Bar
        $pdf->drawRect(40, 756, 515, 44, [15, 23, 42], [15, 23, 42], 0.5);
        $pdf->setFont('Helvetica-Bold', 15);
        $pdf->setColor(255, 255, 255);
        $pdf->writeText('GradTrack - FYP Management System', 52, 782);
        $pdf->setFont('Helvetica', 9);
        $pdf->setColor(191, 219, 254);
        $pdf->writeText($institutionName, 52, 766);

        // Document Title & Version/Status Line
        $pdf->setFont('Helvetica-Bold', 14);
        $pdf->setColor(15, 23, 42);
        $pdf->writeText('FINAL YEAR PROJECT PROPOSAL', 40, 734);

        $statusText = strtoupper(str_replace('_', ' ', (string)($data['status'] ?? 'SUBMITTED')));
        $subAt = !empty($data['submitted_at'])
            ? date('M d, Y h:i A', strtotime((string)$data['submitted_at'])) . ' (PKT)'
            : 'Not submitted yet';

        $pdf->setFont('Helvetica', 9);
        $pdf->setColor(71, 85, 105);
        $pdf->writeText("Version: v{$data['version_no']}   |   Status: {$statusText}   |   Submitted: {$subAt}", 40, 718);
        $pdf->drawLine(40, 710, 555, 710, [37, 99, 235], 1.5);

        // Student & Academic Details Section Header
        $curY = 690;
        $pdf->drawRect(40, $curY - 5, 515, 20, [239, 246, 255], [191, 219, 254], 0.8);
        $pdf->setFont('Helvetica-Bold', 10.5);
        $pdf->setColor(30, 58, 138);
        $pdf->writeText('STUDENT & ACADEMIC DETAILS (VERIFIED GRADTRACK RECORDS)', 48, $curY);
        $curY -= 22;

        $deptText = trim((string)($data['department_name'] ?? ''));
        if ($deptText !== '' && !empty($data['department_code'])) {
            $deptText .= ' (' . $data['department_code'] . ')';
        }
        $programText = trim((string)($data['academic_program'] ?? '')) ?: 'Not provided';
        $sessionText = trim((string)($data['academic_session'] ?? '')) ?: (trim((string)($data['cohort_label'] ?? '')) ?: 'Not provided');
        $classText = trim((string)($data['class_name'] ?? ''));
        if (!empty($data['class_code'])) {
            $classText .= ($classText !== '' ? ' ' : '') . '[' . $data['class_code'] . ']';
        }
        if (!empty($data['section'])) {
            $classText .= ($classText !== '' ? ' - Sec ' : 'Sec ') . $data['section'];
        }
        if ($classText === '') {
            $classText = 'Not provided';
        }

        $groupCodeDisplay = trim((string)($data['group_code'] ?? ''));
        $groupNameDisplay = trim((string)($data['group_name'] ?? ''));
        $groupLabel = ($groupNameDisplay !== '' && $groupCodeDisplay !== '')
            ? "{$groupNameDisplay} ({$groupCodeDisplay})"
            : ($groupNameDisplay ?: ($groupCodeDisplay ?: 'Not provided'));

        $detailRows = [
            ['Institution / University', $institutionName],
            ['Department', $deptText ?: 'Not provided'],
            ['Program / Degree', $programText],
            ['Academic Session', $sessionText],
            ['Class / Section', $classText],
            ['Primary Supervisor', trim((string)($data['supervisor_name'] ?? '')) ?: 'Not provided'],
            ['Co-Supervisor(s)', $coSupervisorText],
            ['Project Type', $isSolo ? 'Solo Project' : 'Group Project'],
        ];
        if (!$isSolo) {
            $detailRows[] = ['Group Name / Code', $groupLabel];
        }
        $detailRows[] = [$isSolo ? 'Student Name' : 'Group Leader', trim((string)($data['leader_name'] ?? '')) ?: 'Not provided'];
        $detailRows[] = ['Roll Number', trim((string)($data['leader_roll_no'] ?? '')) ?: 'Not provided'];
        $detailRows[] = ['Student Email', trim((string)($data['leader_email'] ?? '')) ?: 'Not provided'];
        $detailRows[] = ['Submission Date', $subAt];

        foreach ($detailRows as $row) {
            if ($curY < 80) {
                $pdf->addPage();
                $curY = 770;
            }
            $label = $row[0];
            $valLines = $pdf->wrapText($row[1], 335, 9);
            $rowHeight = max(18, count($valLines) * 13 + 5);

            $pdf->drawRect(40, $curY - $rowHeight + 13, 165, $rowHeight, [248, 250, 252], [226, 232, 240], 0.5);
            $pdf->drawRect(205, $curY - $rowHeight + 13, 350, $rowHeight, [255, 255, 255], [226, 232, 240], 0.5);

            $pdf->setFont('Helvetica-Bold', 9);
            $pdf->setColor(51, 65, 85);
            $pdf->writeText($label, 46, $curY - 1);

            $pdf->setFont('Helvetica', 9);
            $pdf->setColor(15, 23, 42);
            $lineY = $curY - 1;
            foreach ($valLines as $vl) {
                $pdf->writeText($vl, 212, $lineY);
                $lineY -= 13;
            }

            $curY -= $rowHeight;
        }

        // Other Group Members table (only for Group projects)
        if (!$isSolo) {
            $curY -= 14;
            if ($curY < 110) {
                $pdf->addPage();
                $curY = 770;
            }
            $pdf->drawRect(40, $curY - 5, 515, 20, [241, 245, 249], [203, 213, 225], 0.8);
            $pdf->setFont('Helvetica-Bold', 9.5);
            $pdf->setColor(15, 23, 42);
            $pdf->writeText('OTHER GROUP MEMBERS (EXCLUDING LEADER)', 48, $curY);
            $curY -= 20;

            if (empty($otherMembers)) {
                $pdf->drawRect(40, $curY - 5, 515, 20, [255, 255, 255], [226, 232, 240], 0.5);
                $pdf->setFont('Helvetica-Oblique', 9);
                $pdf->setColor(100, 116, 139);
                $pdf->writeText('No additional group members.', 48, $curY);
                $curY -= 24;
            } else {
                // Table header
                $pdf->drawRect(40, $curY - 5, 35, 18, [248, 250, 252], [203, 213, 225], 0.5);
                $pdf->drawRect(75, $curY - 5, 320, 18, [248, 250, 252], [203, 213, 225], 0.5);
                $pdf->drawRect(395, $curY - 5, 160, 18, [248, 250, 252], [203, 213, 225], 0.5);
                $pdf->setFont('Helvetica-Bold', 8.5);
                $pdf->setColor(51, 65, 85);
                $pdf->writeText('#', 48, $curY);
                $pdf->writeText('Student Name', 82, $curY);
                $pdf->writeText('Roll Number', 402, $curY);
                $curY -= 18;

                foreach ($otherMembers as $idx => $mem) {
                    if ($curY < 70) {
                        $pdf->addPage();
                        $curY = 770;
                    }
                    $pdf->drawRect(40, $curY - 5, 35, 18, [255, 255, 255], [226, 232, 240], 0.5);
                    $pdf->drawRect(75, $curY - 5, 320, 18, [255, 255, 255], [226, 232, 240], 0.5);
                    $pdf->drawRect(395, $curY - 5, 160, 18, [255, 255, 255], [226, 232, 240], 0.5);
                    $pdf->setFont('Helvetica', 9);
                    $pdf->setColor(15, 23, 42);
                    $pdf->writeText((string)($idx + 1), 48, $curY);
                    $pdf->writeText($mem['name'], 82, $curY);
                    $pdf->writeText($mem['roll_no'], 402, $curY);
                    $curY -= 18;
                }
                $curY -= 10;
            }
        }

        // Legacy file-only compatibility: if no structured section body exists but an uploaded PDF exists
        if (!$hasStructuredBody && $legacyUploadedPath !== null) {
            $curY -= 14;
            if ($curY < 100) {
                $pdf->addPage();
                $curY = 770;
            }
            $pdf->drawRect(40, $curY - 30, 515, 42, [254, 249, 195], [234, 179, 8], 0.8);
            $pdf->setFont('Helvetica-Bold', 9.5);
            $pdf->setColor(113, 63, 18);
            $pdf->writeText('Legacy Uploaded Proposal Document Attached', 50, $curY - 4);
            $pdf->setFont('Helvetica', 8.5);
            $origName = trim((string)($data['uploaded_original_name'] ?? basename($legacyUploadedPath)));
            $pdf->writeText("Project Title: " . ($sections['01. Project Title'] ?: 'Not provided'), 50, $curY - 17);
            $pdf->writeText("Original Uploaded File: {$origName} (preserved intact in GradTrack storage).", 50, $curY - 28);

            $destPath = self::getStorageDir() . "/proposal_v{$versionId}_generated.pdf";
            $pdf->saveToFile($destPath);
            return $destPath;
        }

        // Structured 10 Proposal Sections (starts cleanly on Page 2 or continues naturally)
        $pdf->addPage();
        $curY = 770;

        foreach ($sections as $secTitle => $secContent) {
            $contentToWrite = $secContent !== '' ? $secContent : 'Not provided.';

            if ($curY < 110) {
                $pdf->addPage();
                $curY = 770;
            }

            // Section Header
            $pdf->drawRect(40, $curY - 6, 515, 22, [241, 245, 249], [203, 213, 225], 0.8);
            $pdf->setFont('Helvetica-Bold', 10.5);
            $pdf->setColor(15, 23, 42);
            $pdf->writeText($secTitle, 48, $curY);
            $curY -= 26;

            // Section Body with automatic multi-page line wrapping
            $pdf->setFont('Helvetica', 9.5);
            $pdf->setColor(51, 65, 85);

            $lines = $pdf->wrapText($contentToWrite, 500, 9.5);
            foreach ($lines as $line) {
                if ($curY < 60) {
                    $pdf->addPage();
                    $curY = 770;
                }
                if ($line !== '') {
                    $pdf->writeText($line, 45, $curY);
                }
                $curY -= 14;
            }

            $curY -= 12;
        }

        $destPath = self::getStorageDir() . "/proposal_v{$versionId}_generated.pdf";
        $pdf->saveToFile($destPath);
        return $destPath;
    }

    /**
     * Normalize stored HTML/rich-text or plain text into clean readable lines for PDF output.
     */
    private static function normalizeSectionText(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }
        $s = trim($raw);
        if ($s === '') {
            return '';
        }
        if ($s !== strip_tags($s)) {
            $s = preg_replace('/<\s*br\s*\/?>/i', "\n", $s);
            $s = preg_replace('/<\/(?:p|div|li|tr|h[1-6])>/i', "\n", $s);
            $s = preg_replace('/<li\b[^>]*>/i', '* ', $s);
            $s = strip_tags($s);
            $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return trim($s);
    }
}

/**
 * Lightweight, self-contained pure PHP PDF 1.4 Writer.
 * Generates standards-compliant vector PDF documents without external dependencies.
 */
class SimplePdfWriter
{
    private string $title = 'Document';
    private string $author = 'GradTrack';
    private array $pages = [];
    private int $currentPage = -1;
    private string $currentFont = 'Helvetica';
    private float $currentFontSize = 10.0;
    private array $currentColor = [0, 0, 0];

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function setAuthor(string $author): void
    {
        $this->author = $author;
    }

    public function addPage(): void
    {
        $this->currentPage++;
        $this->pages[$this->currentPage] = [
            'stream' => '',
        ];
    }

    public function setFont(string $name, float $size): void
    {
        $this->currentFont = $name;
        $this->currentFontSize = $size;
    }

    public function setColor(int $r, int $g, int $b): void
    {
        $this->currentColor = [$r, $g, $b];
    }

    public function writeText(string $text, float $x, float $y): void
    {
        if ($this->currentPage < 0) {
            $this->addPage();
        }

        $fontKey = match ($this->currentFont) {
            'Helvetica-Bold'    => '/F2',
            'Helvetica-Oblique' => '/F3',
            default             => '/F1',
        };

        $escaped = $this->escapePdfString($text);
        $r = number_format($this->currentColor[0] / 255, 3, '.', '');
        $g = number_format($this->currentColor[1] / 255, 3, '.', '');
        $b = number_format($this->currentColor[2] / 255, 3, '.', '');
        $size = number_format($this->currentFontSize, 1, '.', '');

        $stream = "BT\n";
        $stream .= "{$r} {$g} {$b} rg\n";
        $stream .= "{$fontKey} {$size} Tf\n";
        $stream .= "1 0 0 1 " . number_format($x, 2, '.', '') . " " . number_format($y, 2, '.', '') . " Tm\n";
        $stream .= "({$escaped}) Tj\n";
        $stream .= "ET\n";

        $this->pages[$this->currentPage]['stream'] .= $stream;
    }

    public function drawLine(float $x1, float $y1, float $x2, float $y2, array $rgb = [0, 0, 0], float $lineWidth = 1.0): void
    {
        if ($this->currentPage < 0) {
            $this->addPage();
        }

        $r = number_format(($rgb[0] ?? 0) / 255, 3, '.', '');
        $g = number_format(($rgb[1] ?? 0) / 255, 3, '.', '');
        $b = number_format(($rgb[2] ?? 0) / 255, 3, '.', '');
        $w = number_format($lineWidth, 2, '.', '');

        $stream = "q\n";
        $stream .= "{$r} {$g} {$b} RG\n";
        $stream .= "{$w} w\n";
        $stream .= number_format($x1, 2, '.', '') . " " . number_format($y1, 2, '.', '') . " m\n";
        $stream .= number_format($x2, 2, '.', '') . " " . number_format($y2, 2, '.', '') . " l\n";
        $stream .= "S\n";
        $stream .= "Q\n";

        $this->pages[$this->currentPage]['stream'] .= $stream;
    }

    public function drawRect(float $x, float $y, float $w, float $h, array $fillRgb = [255, 255, 255], array $strokeRgb = [0, 0, 0], float $lineWidth = 1.0): void
    {
        if ($this->currentPage < 0) {
            $this->addPage();
        }

        $rf = number_format(($fillRgb[0] ?? 255) / 255, 3, '.', '');
        $gf = number_format(($fillRgb[1] ?? 255) / 255, 3, '.', '');
        $bf = number_format(($fillRgb[2] ?? 255) / 255, 3, '.', '');

        $rs = number_format(($strokeRgb[0] ?? 0) / 255, 3, '.', '');
        $gs = number_format(($strokeRgb[1] ?? 0) / 255, 3, '.', '');
        $bs = number_format(($strokeRgb[2] ?? 0) / 255, 3, '.', '');

        $stream = "q\n";
        $stream .= "{$rf} {$gf} {$bf} rg\n";
        $stream .= "{$rs} {$gs} {$bs} RG\n";
        $stream .= number_format($lineWidth, 2, '.', '') . " w\n";
        $stream .= number_format($x, 2, '.', '') . " " . number_format($y, 2, '.', '') . " " . number_format($w, 2, '.', '') . " " . number_format($h, 2, '.', '') . " re\n";
        $stream .= "B\n";
        $stream .= "Q\n";

        $this->pages[$this->currentPage]['stream'] .= $stream;
    }

    public function wrapText(string $text, float $maxWidth, float $fontSize): array
    {
        $charWidth = $fontSize * 0.50;
        $maxCharsPerLine = (int)floor($maxWidth / $charWidth);
        if ($maxCharsPerLine < 10) {
            $maxCharsPerLine = 10;
        }

        $lines = [];
        $rawParagraphs = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));

        foreach ($rawParagraphs as $p) {
            $p = trim($p);
            if ($p === '') {
                $lines[] = '';
                continue;
            }

            $words = preg_split('/\s+/', $p);
            if (!is_array($words)) {
                continue;
            }
            $currentLine = '';

            foreach ($words as $word) {
                // Break ultra-long tokens (e.g. URLs) so they never overflow right margin
                while (strlen($word) > $maxCharsPerLine) {
                    if ($currentLine !== '') {
                        $lines[] = $currentLine;
                        $currentLine = '';
                    }
                    $lines[] = substr($word, 0, $maxCharsPerLine);
                    $word = substr($word, $maxCharsPerLine);
                }

                if ($currentLine === '') {
                    $currentLine = $word;
                } elseif (strlen($currentLine . ' ' . $word) <= $maxCharsPerLine) {
                    $currentLine .= ' ' . $word;
                } else {
                    $lines[] = $currentLine;
                    $currentLine = $word;
                }
            }

            if ($currentLine !== '') {
                $lines[] = $currentLine;
            }
        }

        return $lines;
    }

    private function escapePdfString(string $s): string
    {
        $replacements = [
            "\xE2\x80\x94" => ' - ',
            "\xE2\x80\x93" => '-',
            "\xE2\x80\x98" => "'",
            "\xE2\x80\x99" => "'",
            "\xE2\x80\x9C" => '"',
            "\xE2\x80\x9D" => '"',
            "\xE2\x80\xA2" => '*',
            "\xE2\x80\xA6" => '...',
            "\xC2\xB7"     => ' - ',
            "\xC2\xA0"     => ' ',
            '—'            => ' - ',
            '–'            => '-',
            '‘'            => "'",
            '’'            => "'",
            '“'            => '"',
            '”'            => '"',
            '•'            => '*',
            '…'            => '...',
            '·'            => ' - ',
        ];
        $s = str_replace(array_keys($replacements), array_values($replacements), $s);

        $s = mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
        $s = str_replace('\\', '\\\\', $s);
        $s = str_replace('(', '\\(', $s);
        $s = str_replace(')', '\\)', $s);
        return $s;
    }

    public function render(): string
    {
        if (empty($this->pages)) {
            $this->addPage();
        }

        $totalPages = count($this->pages);

        for ($i = 0; $i < $totalPages; $i++) {
            $footerText = "GradTrack FYP System - Page " . ($i + 1) . " of {$totalPages}";
            $escaped = $this->escapePdfString($footerText);
            $this->pages[$i]['stream'] .= "BT\n0.5 0.5 0.5 rg\n/F1 8.0 Tf\n1 0 0 1 240.00 30.00 Tm\n({$escaped}) Tj\nET\n";
        }

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        $offsets[1] = strlen($out);
        $out .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

        $kids = [];
        $pageObjectIds = [];
        $contentObjectIds = [];
        $nextObjId = 3;

        $font1Id = $nextObjId++;
        $font2Id = $nextObjId++;
        $font3Id = $nextObjId++;

        $offsets[$font1Id] = strlen($out);
        $out .= "{$font1Id} 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";

        $offsets[$font2Id] = strlen($out);
        $out .= "{$font2Id} 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";

        $offsets[$font3Id] = strlen($out);
        $out .= "{$font3Id} 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>\nendobj\n";

        foreach ($this->pages as $p) {
            $pId = $nextObjId++;
            $cId = $nextObjId++;
            $pageObjectIds[] = $pId;
            $contentObjectIds[] = $cId;
            $kids[] = "{$pId} 0 R";
        }

        $offsets[2] = strlen($out);
        $kidsStr = implode(' ', $kids);
        $out .= "2 0 obj\n<< /Type /Pages /Kids [{$kidsStr}] /Count {$totalPages} >>\nendobj\n";

        for ($i = 0; $i < $totalPages; $i++) {
            $pId = $pageObjectIds[$i];
            $cId = $contentObjectIds[$i];
            $streamData = $this->pages[$i]['stream'];

            $offsets[$pId] = strlen($out);
            $out .= "{$pId} 0 obj\n";
            $out .= "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Contents {$cId} 0 R ";
            $out .= "/Resources << /Font << /F1 {$font1Id} 0 R /F2 {$font2Id} 0 R /F3 {$font3Id} 0 R >> /ProcSet [/PDF /Text] >> >>\n";
            $out .= "endobj\n";

            $streamLength = strlen($streamData);
            $offsets[$cId] = strlen($out);
            $out .= "{$cId} 0 obj\n<< /Length {$streamLength} >>\nstream\n";
            $out .= $streamData;
            $out .= "\nendstream\nendobj\n";
        }

        $infoId = $nextObjId++;
        $offsets[$infoId] = strlen($out);
        $titleEsc = $this->escapePdfString($this->title);
        $authorEsc = $this->escapePdfString($this->author);
        $out .= "{$infoId} 0 obj\n<< /Title ({$titleEsc}) /Author ({$authorEsc}) /Creator (GradTrack FYP System) /CreationDate (D:" . date('YmdHis') . ") >>\nendobj\n";

        $xrefOffset = strlen($out);
        $out .= "xref\n";
        $out .= "0 {$nextObjId}\n";
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i < $nextObjId; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $out .= "trailer\n";
        $out .= "<< /Size {$nextObjId} /Root 1 0 R /Info {$infoId} 0 R >>\n";
        $out .= "startxref\n";
        $out .= "{$xrefOffset}\n";
        $out .= "%%EOF\n";

        return $out;
    }

    public function saveToFile(string $filePath): void
    {
        $content = $this->render();
        file_put_contents($filePath, $content);
    }
}
