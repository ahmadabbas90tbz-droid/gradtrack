-- ==============================================================================
-- Academic Structure Seed: Departments & Active Cohorts
-- ==============================================================================

INSERT INTO `departments` (`id`, `name`, `code`) VALUES
(1, 'Department of Computer Science', 'CS'),
(2, 'Department of Software Engineering', 'SE'),
(3, 'Department of Information Technology', 'IT')
ON DUPLICATE KEY UPDATE `name`=`name`;

INSERT INTO `cohorts` (`id`, `department_id`, `label`, `academic_year`, `is_active`) VALUES
(1, 1, 'BSCS Fall 2023 (Final Year)', '2023-2027', 1),
(2, 2, 'BSSE Fall 2023 (Final Year)', '2023-2027', 1),
(3, 3, 'BSIT Fall 2023 (Final Year)', '2023-2027', 1),
(4, 1, 'BSCS Fall 2024', '2024-2028', 1)
ON DUPLICATE KEY UPDATE `label`=`label`;
