<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use DateTime;
use DateTimeZone;
use RuntimeException;

class PlanningService
{
    /**
     * Master Software FYP Modular Task Library (Reference: GradTrack Weekly Task Scheduling Implementation Guide).
     * Categorized into Foundation, Core Development, Optional Enhancements,
     * and Delivery / Quality.
     */
    public static function getMasterTaskCatalog(): array
    {
        return [
            'T01' => [
                'code' => 'T01',
                'name' => 'Problem Identification',
                'scope' => 'Foundation',
                'description' => 'Define the problem statement, target beneficiaries, existing gaps, and research background.',
                'deliverable' => 'Problem Statement & Scope Brief',
                'complexity' => 'low',
                'priority' => 'high',
                'skills' => [10 => 'intermediate'], // Technical Documentation
                'dependencies' => [],
            ],
            'T02' => [
                'code' => 'T02',
                'name' => 'Requirements Gathering',
                'scope' => 'Foundation',
                'description' => 'Elicit and document complete functional and non-functional requirements and user personas.',
                'deliverable' => 'Detailed SRS Document (Functional & Non-Functional Specifications)',
                'complexity' => 'low',
                'priority' => 'high',
                'skills' => [10 => 'intermediate'],
                'dependencies' => ['T01'],
            ],
            'T03' => [
                'code' => 'T03',
                'name' => 'Feature Prioritization',
                'scope' => 'Foundation',
                'description' => 'Classify features into MVP core, secondary enhancements, and optional semester stretch deliverables.',
                'deliverable' => 'Prioritized Feature Backlog (MoSCoW Matrix)',
                'complexity' => 'low',
                'priority' => 'medium',
                'skills' => [10 => 'beginner'],
                'dependencies' => ['T02'],
            ],
            'T04' => [
                'code' => 'T04',
                'name' => 'Project Planning',
                'scope' => 'Foundation',
                'description' => 'Select application technology stack, define milestone schedule, and align academic project scope.',
                'deliverable' => 'Project Roadmap & Technology Architecture Specification',
                'complexity' => 'low',
                'priority' => 'high',
                'skills' => [10 => 'intermediate'],
                'dependencies' => ['T03'],
            ],
            'T05' => [
                'code' => 'T05',
                'name' => 'System Architecture',
                'scope' => 'Foundation',
                'description' => 'Define system roles, data flow boundaries, module interactions, and service layers.',
                'deliverable' => 'High-Level Architecture & DFD/UML Diagrams',
                'complexity' => 'medium',
                'priority' => 'high',
                'skills' => [10 => 'intermediate', 1 => 'intermediate'], // Docs, PHP
                'dependencies' => ['T02', 'T04'],
            ],
            'T06' => [
                'code' => 'T06',
                'name' => 'UI/UX Wireframes',
                'scope' => 'Foundation',
                'description' => 'Draft responsive wireframes, user interaction flows, mobile layouts, and navigation structure.',
                'deliverable' => 'Figma / Interactive UI Wireframe Prototypes',
                'complexity' => 'medium',
                'priority' => 'medium',
                'skills' => [8 => 'intermediate'], // UI/UX
                'dependencies' => ['T02'],
            ],
            'T07' => [
                'code' => 'T07',
                'name' => 'Database Design',
                'scope' => 'Foundation',
                'description' => 'Model normalized 3NF relational schema, entity relationships, foreign keys, and data dictionary.',
                'deliverable' => 'Normalized ERD Diagram & SQL Schema Script',
                'complexity' => 'medium',
                'priority' => 'high',
                'skills' => [2 => 'intermediate'], // MySQL
                'dependencies' => ['T05'],
            ],
            'T08' => [
                'code' => 'T08',
                'name' => 'Development Setup',
                'scope' => 'Foundation',
                'description' => 'Initialize Git repository, folder structure, environment config (.env), and local database instance.',
                'deliverable' => 'Initialized Git Repo, Clean Folder Scaffold & DB Connection',
                'complexity' => 'low',
                'priority' => 'high',
                'skills' => [12 => 'intermediate', 1 => 'beginner'], // Git, PHP
                'dependencies' => ['T07'],
            ],
            'T09' => [
                'code' => 'T09',
                'name' => 'Frontend Development',
                'scope' => 'Foundation',
                'description' => 'Build responsive master layouts, navigation bars, CSS styling, and reusable form components.',
                'deliverable' => 'Responsive Frontend Layouts & Component Templates',
                'complexity' => 'medium',
                'priority' => 'medium',
                'skills' => [4 => 'intermediate', 5 => 'intermediate', 6 => 'intermediate'], // HTML5, CSS3, Bootstrap
                'dependencies' => ['T06', 'T08'],
            ],
            'T10' => [
                'code' => 'T10',
                'name' => 'Authentication & Roles',
                'scope' => 'Foundation',
                'description' => 'Implement secure registration, bcrypt password hashing, session guards, and role-based access control (RBAC).',
                'deliverable' => 'Secure Authentication Controller & RBAC Middleware',
                'complexity' => 'high',
                'priority' => 'high',
                'skills' => [1 => 'intermediate', 2 => 'intermediate'], // PHP, MySQL
                'dependencies' => ['T07', 'T08'],
            ],
            'T11' => [
                'code' => 'T11',
                'name' => 'Core Module 1',
                'scope' => 'Core Development',
                'description' => 'Implement the first project-specific main domain module with database models, service layer, and controller workflows.',
                'deliverable' => 'First Complete Working Project Module with CRUD & UI',
                'complexity' => 'high',
                'priority' => 'high',
                'skills' => [1 => 'intermediate', 2 => 'intermediate'], // PHP, MySQL
                'dependencies' => ['T10'],
            ],
            'T12' => [
                'code' => 'T12',
                'name' => 'Core Module 2',
                'scope' => 'Core Development',
                'description' => 'Implement the second project-specific main domain module, business logic, validation rules, and relational joins.',
                'deliverable' => 'Second Complete Working Project Module',
                'complexity' => 'high',
                'priority' => 'high',
                'skills' => [1 => 'intermediate', 2 => 'intermediate'], // PHP, MySQL
                'dependencies' => ['T10'],
            ],
            'T13' => [
                'code' => 'T13',
                'name' => 'Core Module 3',
                'scope' => 'Core Development',
                'description' => 'Implement the third project-specific main domain module, interconnected workflows, and multi-entity processing.',
                'deliverable' => 'Third Complete Working Project Module',
                'complexity' => 'high',
                'priority' => 'high',
                'skills' => [1 => 'intermediate', 2 => 'intermediate'], // PHP, MySQL
                'dependencies' => ['T11', 'T12'],
            ],
            'T14' => [
                'code' => 'T14',
                'name' => 'Data & File Handling',
                'scope' => 'Core Development',
                'description' => 'Build CRUD operations, server-side validation, secure file upload/download, and MIME type verification.',
                'deliverable' => 'Data CRUD Handlers & Secure File Attachment Engine',
                'complexity' => 'medium',
                'priority' => 'high',
                'skills' => [1 => 'intermediate', 2 => 'intermediate'], // PHP, MySQL
                'dependencies' => ['T11'],
            ],
            'T15' => [
                'code' => 'T15',
                'name' => 'Advanced Logic',
                'scope' => 'Optional Enhancements',
                'description' => 'Implement approved domain-specific algorithms, automated calculations, scoring rules, or workflow automation.',
                'deliverable' => 'Automated Business Rule Engine & Algorithmic Processing',
                'complexity' => 'high',
                'priority' => 'medium',
                'skills' => [1 => 'advanced', 7 => 'intermediate'], // PHP, Python
                'dependencies' => ['T11', 'T12'],
            ],
            'T16' => [
                'code' => 'T16',
                'name' => 'Notification System',
                'scope' => 'Optional Enhancements',
                'description' => 'Build automated transactional email alerts, in-app notification center, and event-driven trigger dispatchers.',
                'deliverable' => 'Email Notification Worker & In-App User Alerts',
                'complexity' => 'medium',
                'priority' => 'medium',
                'skills' => [1 => 'intermediate'], // PHP
                'dependencies' => ['T10'],
            ],
            'T17' => [
                'code' => 'T17',
                'name' => 'Dashboard & Analytics',
                'scope' => 'Optional Enhancements',
                'description' => 'Create role-specific KPI cards, metric summaries, and visual progress indicators for users and supervisors.',
                'deliverable' => 'Interactive Dashboard & Progress Visualizations',
                'complexity' => 'medium',
                'priority' => 'medium',
                'skills' => [3 => 'intermediate', 1 => 'intermediate'], // JS, PHP
                'dependencies' => ['T11', 'T12'],
            ],
            'T18' => [
                'code' => 'T18',
                'name' => 'Reports & Export',
                'scope' => 'Optional Enhancements',
                'description' => 'Build filtered summary queries, printable report layouts, and CSV export functionality.',
                'deliverable' => 'Dynamic Filtered Reports & CSV Export Engine',
                'complexity' => 'medium',
                'priority' => 'low',
                'skills' => [1 => 'intermediate', 2 => 'intermediate'], // PHP, MySQL
                'dependencies' => ['T14'],
            ],
            'T19' => [
                'code' => 'T19',
                'name' => 'System Integration',
                'scope' => 'Delivery',
                'description' => 'Connect end-to-end module workflows, resolve cross-dependency data flow, and ensure seamless interaction.',
                'deliverable' => 'Fully Integrated End-to-End System Workflow',
                'complexity' => 'high',
                'priority' => 'high',
                'skills' => [1 => 'advanced', 11 => 'intermediate'], // PHP, REST API
                'dependencies' => ['T11', 'T12', 'T13', 'T14'],
            ],
            'T20' => [
                'code' => 'T20',
                'name' => 'Security Hardening',
                'scope' => 'Delivery',
                'description' => 'Protect against SQL injection, XSS vulnerabilities, CSRF exploits, enforce strict object permissions, and sanitize inputs.',
                'deliverable' => 'Vulnerability Remediation & Security Audit Report',
                'complexity' => 'high',
                'priority' => 'high',
                'skills' => [1 => 'advanced', 9 => 'intermediate'], // PHP, QA
                'dependencies' => ['T10', 'T19'],
            ],
            'T21' => [
                'code' => 'T21',
                'name' => 'Functional Checking',
                'scope' => 'Delivery',
                'description' => 'Perform student-led and supervisor-led walkthroughs of all functional features against SRS specifications.',
                'deliverable' => 'Comprehensive Test Execution Log & Defect Sheet',
                'complexity' => 'medium',
                'priority' => 'high',
                'skills' => [9 => 'intermediate'], // QA
                'dependencies' => ['T19'],
            ],
            'T22' => [
                'code' => 'T22',
                'name' => 'Bug Fixing & Optimization',
                'scope' => 'Delivery',
                'description' => 'Remediate identified functional bugs, resolve edge cases, optimize database queries, and improve page response speed.',
                'deliverable' => 'Resolved Issue Log & Performance Optimization Diff',
                'complexity' => 'medium',
                'priority' => 'high',
                'skills' => [1 => 'intermediate', 2 => 'intermediate', 9 => 'intermediate'], // PHP, MySQL, QA
                'dependencies' => ['T21'],
            ],
            'T23' => [
                'code' => 'T23',
                'name' => 'Deployment Preparation',
                'scope' => 'Delivery',
                'description' => 'Prepare hosting environment, web server virtual hosts, database production migrations, and configuration runbook.',
                'deliverable' => 'Deployment Guide, Environment Config & Release Package',
                'complexity' => 'medium',
                'priority' => 'medium',
                'skills' => [12 => 'intermediate', 1 => 'intermediate'], // Git, PHP
                'dependencies' => ['T20', 'T22'],
            ],
            'T24' => [
                'code' => 'T24',
                'name' => 'Final Documentation Submission',
                'scope' => 'Delivery',
                'description' => 'Compile and submit comprehensive university final FYP documentation report (PDF), user manual, and documentation for supervisor review.',
                'deliverable' => 'Final FYP Documentation Report (PDF)',
                'complexity' => 'low',
                'priority' => 'high',
                'skills' => [10 => 'advanced'], // Technical Documentation
                'dependencies' => ['T21', 'T23'],
                'is_final_thesis' => true,
                'task_type' => 'final_thesis',
            ],
        ];
    }

    /**
     * Worked Presets for 4, 6, 8, 10, and 12 Weeks (Reference: PDF Pages 3-5).
     * Exact week-to-task mappings and weekly milestone deliverables.
     */
    public static function getWorkedPresets(): array
    {
        return [
            4 => [
                'duration_weeks' => 4,
                'label' => '4-Week Schedule — Essential MVP only',
                'description' => 'Target minimal demonstrable MVP. Advanced features T15–T18 are transparently deferred.',
                'deferred_tasks' => ['T15', 'T16', 'T17', 'T18'],
                'weeks' => [
                    1 => [
                        'tasks' => ['T01', 'T02', 'T03', 'T04', 'T05', 'T06', 'T07', 'T08'],
                        'deliverable' => 'Approved MVP scope and technical foundation'
                    ],
                    2 => [
                        'tasks' => ['T09', 'T10', 'T11'],
                        'deliverable' => 'Usable login and first working module'
                    ],
                    3 => [
                        'tasks' => ['T12', 'T13', 'T14', 'T19'],
                        'deliverable' => 'Main end-to-end project workflow'
                    ],
                    4 => [
                        'tasks' => ['T20', 'T21', 'T22', 'T23', 'T24'],
                        'deliverable' => 'Minimal release and demonstration package'
                    ],
                ]
            ],
            6 => [
                'duration_weeks' => 6,
                'label' => '6-Week Schedule — Extended MVP',
                'description' => 'Extended MVP with basic automation and dashboards. Detailed reporting T18 is deferred.',
                'deferred_tasks' => ['T18'],
                'weeks' => [
                    1 => [
                        'tasks' => ['T01', 'T02', 'T03', 'T04', 'T05'],
                        'deliverable' => 'Defined scope and system design'
                    ],
                    2 => [
                        'tasks' => ['T06', 'T07', 'T08', 'T09'],
                        'deliverable' => 'Core screens and database'
                    ],
                    3 => [
                        'tasks' => ['T10', 'T11'],
                        'deliverable' => 'Roles and first major workflow'
                    ],
                    4 => [
                        'tasks' => ['T12', 'T13', 'T14'],
                        'deliverable' => 'MVP core implementation'
                    ],
                    5 => [
                        'tasks' => ['T15', 'T16', 'T17', 'T19'],
                        'deliverable' => 'Enhanced workflow and progress view'
                    ],
                    6 => [
                        'tasks' => ['T20', 'T21', 'T22', 'T23', 'T24'],
                        'deliverable' => 'Ready-for-demo extended MVP'
                    ],
                ]
            ],
            8 => [
                'duration_weeks' => 8,
                'label' => '8-Week Schedule — Standard FYP',
                'description' => 'Full standard FYP schedule covering complete foundation, core modules, analytics, and delivery.',
                'deferred_tasks' => [],
                'weeks' => [
                    1 => [
                        'tasks' => ['T01', 'T02', 'T03', 'T04'],
                        'deliverable' => 'Approved project scope'
                    ],
                    2 => [
                        'tasks' => ['T05', 'T06', 'T07', 'T08'],
                        'deliverable' => 'Technical design and environment'
                    ],
                    3 => [
                        'tasks' => ['T09', 'T10'],
                        'deliverable' => 'Base UI and authentication'
                    ],
                    4 => [
                        'tasks' => ['T11', 'T12'],
                        'deliverable' => 'Two primary features'
                    ],
                    5 => [
                        'tasks' => ['T13', 'T14'],
                        'deliverable' => 'Primary workflows complete'
                    ],
                    6 => [
                        'tasks' => ['T15', 'T16'],
                        'deliverable' => 'Rule-based advanced capabilities'
                    ],
                    7 => [
                        'tasks' => ['T17', 'T18', 'T19', 'T20'],
                        'deliverable' => 'Integrated analytics and safeguards'
                    ],
                    8 => [
                        'tasks' => ['T21', 'T22', 'T23', 'T24'],
                        'deliverable' => 'Demonstration-ready FYP'
                    ],
                ]
            ],
            10 => [
                'duration_weeks' => 10,
                'label' => '10-Week Schedule — Advanced FYP',
                'description' => 'Advanced FYP with dedicated weeks for architecture, security, and progressive feature rollouts.',
                'deferred_tasks' => [],
                'weeks' => [
                    1 => [
                        'tasks' => ['T01', 'T02', 'T03'],
                        'deliverable' => 'Requirements and core scope'
                    ],
                    2 => [
                        'tasks' => ['T04', 'T05', 'T06'],
                        'deliverable' => 'System design and wireframes'
                    ],
                    3 => [
                        'tasks' => ['T07', 'T08', 'T09'],
                        'deliverable' => 'Data foundation and base interface'
                    ],
                    4 => [
                        'tasks' => ['T10'],
                        'deliverable' => 'Role-specific access'
                    ],
                    5 => [
                        'tasks' => ['T11', 'T12'],
                        'deliverable' => 'Main workflow features'
                    ],
                    6 => [
                        'tasks' => ['T13', 'T14'],
                        'deliverable' => 'Core operations complete'
                    ],
                    7 => [
                        'tasks' => ['T15', 'T16'],
                        'deliverable' => 'Automation and messaging'
                    ],
                    8 => [
                        'tasks' => ['T17', 'T18'],
                        'deliverable' => 'Progress insights and exports'
                    ],
                    9 => [
                        'tasks' => ['T19', 'T20', 'T21'],
                        'deliverable' => 'Integrated and reviewed system'
                    ],
                    10 => [
                        'tasks' => ['T22', 'T23', 'T24'],
                        'deliverable' => 'Final handover package'
                    ],
                ]
            ],
            12 => [
                'duration_weeks' => 12,
                'label' => '12-Week Schedule — Full 3-Month Project',
                'description' => 'Complete three-month timeline providing maximum depth for modular development, optimization, and final report.',
                'deferred_tasks' => [],
                'weeks' => [
                    1 => [
                        'tasks' => ['T01', 'T02'],
                        'deliverable' => 'Problem statement + requirements document'
                    ],
                    2 => [
                        'tasks' => ['T03', 'T04', 'T05'],
                        'deliverable' => 'Scope, milestone plan and architecture'
                    ],
                    3 => [
                        'tasks' => ['T06', 'T07', 'T08'],
                        'deliverable' => 'Wireframes, ERD and initialized repository'
                    ],
                    4 => [
                        'tasks' => ['T09', 'T10'],
                        'deliverable' => 'Responsive layouts and roles'
                    ],
                    5 => [
                        'tasks' => ['T11'],
                        'deliverable' => 'First complete module'
                    ],
                    6 => [
                        'tasks' => ['T12'],
                        'deliverable' => 'Second complete module'
                    ],
                    7 => [
                        'tasks' => ['T13', 'T14'],
                        'deliverable' => 'Full core feature path'
                    ],
                    8 => [
                        'tasks' => ['T15'],
                        'deliverable' => 'Project-specific enhancement'
                    ],
                    9 => [
                        'tasks' => ['T16', 'T17', 'T18'],
                        'deliverable' => 'User updates and meaningful progress reports'
                    ],
                    10 => [
                        'tasks' => ['T19', 'T20'],
                        'deliverable' => 'Complete connected workflows'
                    ],
                    11 => [
                        'tasks' => ['T21', 'T22'],
                        'deliverable' => 'Improved, presentation-ready behavior'
                    ],
                    12 => [
                        'tasks' => ['T23', 'T24'],
                        'deliverable' => 'Final deliverables, user guide and demonstration'
                    ],
                ]
            ]
        ];
    }

    /**
     * Default module templates for engineering FYP projects (backwards compatible).
     */
    public static function getDefaultModuleTemplates(): array
    {
        return [
            [
                'name' => 'Requirements Analysis & System Specification',
                'description' => 'Comprehensive requirements elicitation, SRS document, functional/non-functional requirements, and use case modeling.',
                'complexity' => 'low',
                'dependencies' => [],
                'skills' => [10],
                'tasks' => [
                    [
                        'title' => 'Software Requirements Specification (SRS)',
                        'description' => 'Draft detailed SRS document specifying user roles, functional workflows, and constraint specifications.',
                        'deliverable' => 'Finalized SRS Document (PDF)',
                        'priority' => 'high',
                        'skills' => [10 => 'intermediate'],
                    ],
                    [
                        'title' => 'System Use Case Diagrams & Workflow Modeling',
                        'description' => 'Construct high-level use case diagrams, activity diagrams, and user journey flowcharts.',
                        'deliverable' => 'UML Diagrams and Workflow Diagrams',
                        'priority' => 'medium',
                        'skills' => [10 => 'beginner'],
                    ]
                ]
            ],
            [
                'name' => 'UI/UX Design & Frontend Wireframing',
                'description' => 'Interactive wireframes, responsive screen prototypes, user interface components, and design system tokens.',
                'complexity' => 'medium',
                'dependencies' => ['Requirements Analysis & System Specification'],
                'skills' => [8, 4, 5, 6],
                'tasks' => [
                    [
                        'title' => 'Responsive UI/UX Wireframes & Component Design',
                        'description' => 'Create high-fidelity wireframes for core dashboard and portal interfaces using design system guidelines.',
                        'deliverable' => 'Figma/Interactive Wireframe Prototypes',
                        'priority' => 'high',
                        'skills' => [8 => 'intermediate'],
                    ],
                    [
                        'title' => 'Core Layout Templates & Navigation System',
                        'description' => 'Build responsive master layouts, navigation bars, and mobile-responsive viewport containers.',
                        'deliverable' => 'HTML5/Bootstrap Layout Templates',
                        'priority' => 'medium',
                        'skills' => [4 => 'intermediate', 5 => 'intermediate', 6 => 'intermediate'],
                    ]
                ]
            ],
            [
                'name' => 'Database Architecture & Data Modeling',
                'description' => 'Relational database schema, ERD diagrams, 3NF normalization, foreign key constraints, and indexing strategy.',
                'complexity' => 'medium',
                'dependencies' => ['Requirements Analysis & System Specification'],
                'skills' => [2],
                'tasks' => [
                    [
                        'title' => 'Entity-Relationship Diagram & Schema Normalization',
                        'description' => 'Model relational entities, establish foreign keys, cardinality rules, and enforce 3NF normalization.',
                        'deliverable' => 'Normalized ERD Diagram & Data Dictionary',
                        'priority' => 'high',
                        'skills' => [2 => 'intermediate'],
                    ],
                    [
                        'title' => 'Database Migration Scripts & Initial Seeding',
                        'description' => 'Author version-controlled MySQL migration scripts, schema DDL, and development seed fixtures.',
                        'deliverable' => 'Tested SQL Migration Files',
                        'priority' => 'high',
                        'skills' => [2 => 'intermediate'],
                    ]
                ]
            ],
            [
                'name' => 'Authentication, Authorization & User Management',
                'description' => 'Secure session authentication, bcrypt password hashing, CSRF token filters, and role-based access control.',
                'complexity' => 'high',
                'dependencies' => ['Database Architecture & Data Modeling'],
                'skills' => [1, 2],
                'tasks' => [
                    [
                        'title' => 'User Registration, Password Hashing & Email Verification',
                        'description' => 'Implement registration endpoint with bcrypt password hashing and tokenized email verification.',
                        'deliverable' => 'Functional Registration & Email Verification',
                        'priority' => 'high',
                        'skills' => [1 => 'intermediate', 2 => 'intermediate'],
                    ],
                    [
                        'title' => 'Role-Based Access Control (RBAC) & Session Guards',
                        'description' => 'Implement session authentication guards, CSRF protection middleware, and object-level authorization.',
                        'deliverable' => 'RBAC Middleware & Session Controller',
                        'priority' => 'high',
                        'skills' => [1 => 'advanced'],
                    ]
                ]
            ],
            [
                'name' => 'Core Business Logic & Module Implementation',
                'description' => 'Primary application business logic, service classes, domain workflows, and database transaction handlers.',
                'complexity' => 'high',
                'dependencies' => ['Authentication, Authorization & User Management', 'UI/UX Design & Frontend Wireframing'],
                'skills' => [1, 2, 3, 11],
                'tasks' => [
                    [
                        'title' => 'Backend Service Controllers & Transaction Handlers',
                        'description' => 'Implement domain service classes with PDO prepared statements and atomic transaction guarantees.',
                        'deliverable' => 'Backend Service Classes & Unit Handlers',
                        'priority' => 'high',
                        'skills' => [1 => 'advanced', 2 => 'intermediate'],
                    ],
                    [
                        'title' => 'Interactive UI Views & Form Processing',
                        'description' => 'Connect frontend views to backend controller actions with client-side and server-side validation.',
                        'deliverable' => 'Integrated Views & Processing Handlers',
                        'priority' => 'medium',
                        'skills' => [3 => 'intermediate', 4 => 'intermediate'],
                    ]
                ]
            ],
            [
                'name' => 'Quality Assurance, Testing & Bug Fixing',
                'description' => 'Automated regression test suites, input validation edge cases, authorization isolation, and bug remediation.',
                'complexity' => 'medium',
                'dependencies' => ['Core Business Logic & Module Implementation'],
                'skills' => [9],
                'tasks' => [
                    [
                        'title' => 'Automated Functional Test Suite & Edge Case Tests',
                        'description' => 'Author automated test scenarios validating business rules, validation constraints, and role isolation.',
                        'deliverable' => 'Automated Test Scripts & Test Log',
                        'priority' => 'high',
                        'skills' => [9 => 'intermediate'],
                    ],
                    [
                        'title' => 'Security Audit & Vulnerability Remediation',
                        'description' => 'Audit against SQL injection, XSS vulnerabilities, privilege escalations, and unvalidated file uploads.',
                        'deliverable' => 'Security Audit Report & Fixes',
                        'priority' => 'high',
                        'skills' => [9 => 'advanced', 1 => 'intermediate'],
                    ]
                ]
            ],
            [
                'name' => 'Final Project Documentation & Deployment',
                'description' => 'Comprehensive final FYP project report, deployment documentation, user manual, and presentation slides.',
                'complexity' => 'low',
                'dependencies' => ['Quality Assurance, Testing & Bug Fixing'],
                'skills' => [10],
                'tasks' => [
                    [
                        'title' => 'Final Project Report & Technical Documentation',
                        'description' => 'Compile complete university final project report covering architecture, implementation, and test findings.',
                        'deliverable' => 'Comprehensive Project Report (PDF)',
                        'priority' => 'high',
                        'skills' => [10 => 'advanced'],
                    ],
                    [
                        'title' => 'Deployment Guide & Evaluation Presentation',
                        'description' => 'Produce system installation runbook, environment configuration manual, and evaluation slide deck.',
                        'deliverable' => 'Deployment Runbook & Slide Deck',
                        'priority' => 'medium',
                        'skills' => [10 => 'intermediate'],
                    ]
                ]
            ]
        ];
    }

    /**
     * Compute current project week (1 to duration_weeks) in Asia/Karachi time.
     */
    public static function getCurrentProjectWeek(string $startDate, int $durationWeeks): int
    {
        $tzPkt = new DateTimeZone('Asia/Karachi');
        $now = new DateTime('now', $tzPkt);
        $start = new DateTime($startDate, $tzPkt);

        $dayOfWeek = (int)$start->format('N');
        if ($dayOfWeek !== 2) {
            if ($dayOfWeek < 2) {
                $start->modify('+1 day');
            } else {
                $offset = $dayOfWeek - 2;
                $start->modify("-{$offset} days");
            }
        }
        $start->setTime(0, 0, 0);

        if ($now < $start) {
            return 1;
        }

        $diffDays = (int)$start->diff($now)->format('%r%a');
        $currentWeek = (int)floor($diffDays / 7) + 1;

        if ($currentWeek < 1) $currentWeek = 1;
        if ($currentWeek > $durationWeeks) $currentWeek = $durationWeeks;

        return $currentWeek;
    }

    /**
     * Verify whether an FYP group is eligible for weekly project planning.
     * Rule: Project planning can only be created after the group has an APPROVED proposal.
     */
    public static function verifyGroupPlanningEligibility(int $groupId, int $supervisorId): array
    {
        $group = Database::fetchOne(
            "SELECT fg.*, fc.`name` AS `class_name`, fc.`class_code`, fc.`status` AS `class_status`,
                    fc.`section`, fc.`academic_session`,
                    p.`id` AS `proposal_id`, p.`status` AS `proposal_status`,
                    pv.`title` AS `project_title`, pv.`summary` AS `project_summary`,
                    pv.`objectives` AS `project_objectives`,
                    leader.`name` AS `leader_name`, leader.`email` AS `leader_email`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `proposals` p ON fg.`id` = p.`group_id`
             LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
             LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            throw new RuntimeException("FYP Group not found.");
        }

        // Authorize supervisor (primary, group-level, or active class co-supervisor)
        $isClassSupervisor = Database::fetchOne(
            "SELECT 1 FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
            [(int)$group['class_id'], $supervisorId]
        );

        if ((int)$group['supervisor_id'] !== $supervisorId && !$isClassSupervisor) {
            throw new RuntimeException("Forbidden: You are not authorized to manage planning for this group.");
        }

        if ($group['class_status'] === 'archived') {
            throw new RuntimeException("Cannot create or modify project plans for an archived class.");
        }

        if (empty($group['proposal_status']) || $group['proposal_status'] !== 'approved') {
            throw new RuntimeException("Weekly project planning can only be generated for groups with an officially approved FYP proposal. (Current status: " . ($group['proposal_status'] ?? 'Not Submitted') . ")");
        }

        return $group;
    }

    /**
     * Compute weekly schedule timeline based on start date and project duration.
     * Aligns with the standard GradTrack weekly cycle: Tuesday 00:00:00 to Monday 23:59:59 PKT.
     */
    public static function calculateWeeklyTimeline(?string $startDate, int $durationWeeks): array
    {
        $tzPkt = new DateTimeZone('Asia/Karachi');
        $tzUtc = new DateTimeZone('UTC');

        $startDt = new DateTime(!empty($startDate) ? $startDate : 'now', $tzPkt);

        // Find Tuesday of the chosen start date's week
        $dayOfWeek = (int)$startDt->format('N'); // 1 = Mon, 2 = Tue, ..., 7 = Sun
        if ($dayOfWeek !== 2) {
            if ($dayOfWeek < 2) {
                $startDt->modify('+1 day');
            } else {
                $offset = $dayOfWeek - 2;
                $startDt->modify("-{$offset} days");
            }
        }
        $startDt->setTime(0, 0, 0);

        $weeks = [];
        $currentStart = clone $startDt;

        for ($w = 1; $w <= $durationWeeks; $w++) {
            $weekStartPkt = clone $currentStart;
            $weekEndPkt = clone $currentStart;
            $weekEndPkt->modify('+6 days');
            $weekEndPkt->setTime(23, 59, 59);

            $dueUtc = clone $weekEndPkt;
            $dueUtc->setTimezone($tzUtc);

            $weeks[$w] = [
                'week_number' => $w,
                'start_date_pkt' => $weekStartPkt->format('Y-m-d'),
                'end_date_pkt' => $weekEndPkt->format('Y-m-d'),
                'due_at_pkt' => $weekEndPkt->format('Y-m-d H:i:s'),
                'due_at_utc' => $dueUtc->format('Y-m-d H:i:s'),
                'display_label' => "Week {$w} (" . $weekStartPkt->format('M d') . " – " . $weekEndPkt->format('M d, Y') . ")",
            ];

            $currentStart->modify('+7 days');
        }

        return $weeks;
    }

    /**
     * Automatic Task Generation & Distribution Engine.
     * Integrates modular task templates and worked presets (4, 6, 8, 10, 12 weeks).
     * Supports custom durations (1-52 weeks) via rule-based topological sort and complexity weighting.
     */
    public static function generateTemplateSchedule(int $durationWeeks, array $customModules = [], array $options = []): array
    {
        if ($durationWeeks < 1 || $durationWeeks > 52) {
            throw new RuntimeException("Project duration must be a positive integer between 1 and 52 weeks.");
        }

        $catalog = self::getMasterTaskCatalog();
        $presets = self::getWorkedPresets();

        // 1. Customize Core Modules (T11 - T13) with project-specific module names if provided
        if (!empty($customModules)) {
            $modIndex = 1;
            foreach ($customModules as $cm) {
                $modName = trim($cm['name'] ?? '');
                if (empty($modName)) continue;

                $targetCode = match ($modIndex) {
                    1 => 'T11',
                    2 => 'T12',
                    3 => 'T13',
                    default => null
                };

                if ($targetCode && isset($catalog[$targetCode])) {
                    $catalog[$targetCode]['name'] = "Core Module {$modIndex}: {$modName}";
                    if (!empty($cm['description'])) {
                        $catalog[$targetCode]['description'] = trim($cm['description']);
                    }
                    if (!empty($cm['complexity'])) {
                        $catalog[$targetCode]['complexity'] = $cm['complexity'];
                    }
                    $catalog[$targetCode]['deliverable'] = "Verified implementation & codebase for {$modName}";
                }
                $modIndex++;
            }
        }

        $scheduledTasks = [];
        $deferredTasks = [];
        $weeklyDeliverables = [];
        $complexityWeights = ['low' => 1, 'medium' => 2, 'high' => 3];
        $totalWorkloadPoints = 0;

        // 2. Check if a worked preset exists for the selected duration
        if (isset($presets[$durationWeeks])) {
            $preset = $presets[$durationWeeks];
            $deferredCodes = $preset['deferred_tasks'] ?? [];

            foreach ($deferredCodes as $defCode) {
                if (isset($catalog[$defCode])) {
                    $deferredTasks[] = array_merge($catalog[$defCode], [
                        'is_deferred' => true,
                        'deferred_reason' => 'Transparently deferred to preserve minimal viable MVP scope for ' . $durationWeeks . '-week timeline.'
                    ]);
                }
            }

            foreach ($preset['weeks'] as $weekNo => $weekDef) {
                $weeklyDeliverables[$weekNo] = $weekDef['deliverable'];
                foreach ($weekDef['tasks'] as $taskCode) {
                    if (!isset($catalog[$taskCode])) continue;
                    $t = $catalog[$taskCode];
                    $weight = $complexityWeights[$t['complexity']] ?? 2;
                    $totalWorkloadPoints += $weight;

                    $isThesis = ($taskCode === 'T24' || !empty($t['is_final_thesis']));
                    $scheduledTasks[] = [
                        'task_code' => $t['code'],
                        'week_number' => $isThesis ? $durationWeeks : $weekNo,
                        'module_name' => $t['scope'] . ' — ' . $t['name'],
                        'title' => $isThesis ? 'Final Documentation Submission' : $t['name'],
                        'description' => $t['description'],
                        'expected_deliverable' => $t['deliverable'],
                        'complexity' => $t['complexity'],
                        'priority' => $t['priority'],
                        'skills' => $t['skills'],
                        'dependencies' => $t['dependencies'],
                        'is_deferred' => false,
                        'is_final_thesis' => $isThesis,
                        'task_type' => $isThesis ? 'final_thesis' : 'development',
                    ];
                }
            }
        } else {
            // 3. Custom Duration (1-52 Weeks): Dynamic Rule-Based Allocation
            // Use topological sorting over the master task dependency graph
            $adj = [];
            $inDegree = [];
            foreach ($catalog as $code => $t) {
                $adj[$code] = [];
                $inDegree[$code] = 0;
            }

            foreach ($catalog as $code => $t) {
                foreach ($t['dependencies'] as $dep) {
                    if (isset($catalog[$dep])) {
                        $adj[$dep][] = $code;
                        $inDegree[$code]++;
                    }
                }
            }

            $queue = [];
            foreach ($catalog as $code => $t) {
                if ($inDegree[$code] === 0) {
                    $queue[] = $code;
                }
            }

            $sortedCodes = [];
            while (!empty($queue)) {
                $curr = array_shift($queue);
                $sortedCodes[] = $curr;
                foreach ($adj[$curr] as $neighbor) {
                    $inDegree[$neighbor]--;
                    if ($inDegree[$neighbor] === 0) {
                        $queue[] = $neighbor;
                    }
                }
            }

            // Calculate critical path depth
            $criticalPath = [];
            foreach ($sortedCodes as $code) {
                $maxPred = 0;
                foreach ($catalog[$code]['dependencies'] as $dep) {
                    if (isset($criticalPath[$dep])) {
                        $maxPred = max($maxPred, $criticalPath[$dep]);
                    }
                }
                $criticalPath[$code] = $maxPred + 1;
            }
            $criticalPathDepth = empty($criticalPath) ? 1 : max($criticalPath);

            $availableWeeks = range(1, $durationWeeks);
            $numAvailable = count($availableWeeks);
            $runningWeight = 0;
            $allTotalWeight = 0;
            foreach ($catalog as $t) {
                $allTotalWeight += $complexityWeights[$t['complexity']] ?? 2;
            }

            $taskAssignedWeeks = [];

            // If duration is extremely short (e.g. 1-3 weeks), defer T15-T18 to prevent unfeasible cramming
            $autoDeferred = ($durationWeeks < 4) ? ['T15', 'T16', 'T17', 'T18'] : [];

            foreach ($sortedCodes as $code) {
                $t = $catalog[$code];
                if (in_array($code, $autoDeferred, true)) {
                    $deferredTasks[] = array_merge($t, [
                        'is_deferred' => true,
                        'deferred_reason' => 'Deferred to preserve feasibility in compressed ' . $durationWeeks . '-week schedule.'
                    ]);
                    continue;
                }

                $weight = $complexityWeights[$t['complexity']] ?? 2;
                $totalWorkloadPoints += $weight;

                // Respect prerequisite weeks
                $minWeek = 1;
                foreach ($t['dependencies'] as $dep) {
                    if (isset($taskAssignedWeeks[$dep])) {
                        $minWeek = max($minWeek, $taskAssignedWeeks[$dep] + 1);
                    }
                }
                if ($minWeek > $durationWeeks) {
                    $minWeek = $durationWeeks;
                }

                // Proportional week bucket based on accumulated complexity
                $targetIndex = (int)floor(($runningWeight / max(1, $allTotalWeight)) * $numAvailable);
                $assignedWeek = $availableWeeks[min($numAvailable - 1, $targetIndex)];

                if ($assignedWeek < $minWeek) {
                    $assignedWeek = $minWeek;
                }
                if ($assignedWeek > $durationWeeks) {
                    $assignedWeek = $durationWeeks;
                }

                $isThesis = ($code === 'T24' || !empty($t['is_final_thesis']));
                if ($isThesis) {
                    $assignedWeek = $durationWeeks; // Pin to the last week
                }

                $taskAssignedWeeks[$code] = $assignedWeek;
                $runningWeight += $weight;

                $scheduledTasks[] = [
                    'task_code' => $t['code'],
                    'week_number' => $assignedWeek,
                    'module_name' => $t['scope'] . ' — ' . $t['name'],
                    'title' => $isThesis ? 'Final Documentation Submission' : $t['name'],
                    'description' => $t['description'],
                    'expected_deliverable' => $t['deliverable'],
                    'complexity' => $t['complexity'],
                    'priority' => $t['priority'],
                    'skills' => $t['skills'],
                    'dependencies' => $t['dependencies'],
                    'is_deferred' => false,
                    'is_final_thesis' => $isThesis,
                    'task_type' => $isThesis ? 'final_thesis' : 'development',
                ];
            }
        }

        // Guarantee exactly ONE Final Documentation task exists and belongs to the final week
        $hasThesis = false;
        foreach ($scheduledTasks as &$st) {
            if ($st['task_code'] === 'T24' || !empty($st['is_final_thesis']) || strcasecmp($st['title'], 'Final Documentation Submission') === 0) {
                $st['is_final_thesis'] = true;
                $st['task_type'] = 'final_thesis';
                $st['title'] = 'Final Documentation Submission';
                $st['week_number'] = $durationWeeks;
                $hasThesis = true;
            }
        }
        unset($st);

        if (!$hasThesis && isset($catalog['T24'])) {
            $t24 = $catalog['T24'];
            $scheduledTasks[] = [
                'task_code' => 'T24',
                'week_number' => $durationWeeks,
                'module_name' => $t24['scope'] . ' — ' . $t24['name'],
                'title' => 'Final Documentation Submission',
                'description' => $t24['description'],
                'expected_deliverable' => $t24['deliverable'],
                'complexity' => $t24['complexity'],
                'priority' => $t24['priority'],
                'skills' => $t24['skills'],
                'dependencies' => $t24['dependencies'],
                'is_deferred' => false,
                'is_final_thesis' => true,
                'task_type' => 'final_thesis',
            ];
        }

        // Sort scheduled tasks by week number and task code
        usort($scheduledTasks, function ($a, $b) {
            if ($a['week_number'] === $b['week_number']) {
                return strcmp($a['task_code'] ?? '', $b['task_code'] ?? '');
            }
            return $a['week_number'] <=> $b['week_number'];
        });

        // Feasibility density assessment
        $density = $totalWorkloadPoints / max(1, $durationWeeks);
        $feasibilityWarning = null;
        if ($durationWeeks < 4 && count($scheduledTasks) > 12) {
            $feasibilityWarning = "High-Density Warning: {$totalWorkloadPoints} effort points compressed into only {$durationWeeks} weeks (~" . number_format($density, 1) . " pts/week). Significant risk of milestone delay.";
        } elseif ($density > 6.0) {
            $feasibilityWarning = "Workload Alert: Average complexity is dense (~" . number_format($density, 1) . " pts/week). Ensure group members have sufficient weekly capacity.";
        }

        return [
            'duration_weeks' => $durationWeeks,
            'preset_used' => isset($presets[$durationWeeks]),
            'preset_label' => $presets[$durationWeeks]['label'] ?? "Custom {$durationWeeks}-Week Dynamic Schedule",
            'tasks' => $scheduledTasks,
            'deferred_tasks' => $deferredTasks,
            'weekly_deliverables' => $weeklyDeliverables,
            'total_workload_points' => $totalWorkloadPoints,
            'density' => round($density, 1),
            'feasibility_warning' => $feasibilityWarning,
        ];
    }

    /**
     * Deterministic rule-based schedule generator (maintains backwards compatibility with module inputs).
     */
    public static function generateSchedule(int $durationWeeks, array $modules): array
    {
        if ($durationWeeks < 1 || $durationWeeks > 52) {
            throw new RuntimeException("Project duration must be between 1 and 52 weeks.");
        }

        // Check if custom modules specify an explicit custom DAG with sub-tasks or dependencies
        $hasCustomDag = false;
        foreach ($modules as $m) {
            if (!empty($m['tasks']) || !empty($m['dependencies'])) {
                $hasCustomDag = true;
                break;
            }
        }

        // If no custom DAG was provided, or modules are wizard Core Modules / standard templates, use master 24-task schedule
        if (!$hasCustomDag || empty($modules)) {
            $templateData = self::generateTemplateSchedule($durationWeeks, $modules);
            return [
                'duration_weeks' => $durationWeeks,
                'modules_count' => count($modules),
                'tasks' => $templateData['tasks'],
                'deferred_tasks' => $templateData['deferred_tasks'],
                'module_weeks' => [],
                'feasibility_warning' => $templateData['feasibility_warning'] ?? null,
            ];
        }

        $moduleMap = [];
        $moduleNames = [];
        foreach ($modules as $idx => $m) {
            $name = trim($m['name'] ?? "Module " . ($idx + 1));
            $moduleMap[$name] = [
                'index' => $idx,
                'name' => $name,
                'description' => $m['description'] ?? '',
                'complexity' => $m['complexity'] ?? 'medium',
                'dependencies' => (array)($m['dependencies'] ?? []),
                'tasks' => (array)($m['tasks'] ?? []),
            ];
            $moduleNames[] = $name;
        }

        $adj = [];
        $inDegree = [];
        foreach ($moduleNames as $name) {
            $adj[$name] = [];
            $inDegree[$name] = 0;
        }

        foreach ($moduleMap as $name => $mod) {
            foreach ($mod['dependencies'] as $dep) {
                if (isset($moduleMap[$dep])) {
                    $adj[$dep][] = $name;
                    $inDegree[$name]++;
                }
            }
        }

        $queue = [];
        foreach ($moduleNames as $name) {
            if ($inDegree[$name] === 0) $queue[] = $name;
        }

        $sortedModules = [];
        while (!empty($queue)) {
            $curr = array_shift($queue);
            $sortedModules[] = $curr;
            foreach ($adj[$curr] as $neighbor) {
                $inDegree[$neighbor]--;
                if ($inDegree[$neighbor] === 0) $queue[] = $neighbor;
            }
        }

        if (count($sortedModules) !== count($moduleNames)) {
            throw new RuntimeException("Circular dependency conflict detected among project modules. Please ensure modules do not circularly depend on each other.");
        }

        // Calculate critical path depth of custom modules
        $criticalPath = [];
        foreach ($sortedModules as $modName) {
            $maxPred = 0;
            foreach ($moduleMap[$modName]['dependencies'] as $dep) {
                if (isset($criticalPath[$dep])) {
                    $maxPred = max($maxPred, $criticalPath[$dep]);
                }
            }
            $criticalPath[$modName] = $maxPred + 1;
        }
        $criticalPathDepth = empty($criticalPath) ? 1 : max($criticalPath);
        if ($criticalPathDepth > $durationWeeks) {
            throw new RuntimeException("Feasibility Warning: The critical path of modules ({$criticalPathDepth} weeks) exceeds the chosen project duration of {$durationWeeks} weeks.");
        }

        $availableWeeks = range(1, $durationWeeks);
        $numAvailable = count($availableWeeks);
        $scheduledTasks = [];
        $moduleTargetWeeks = [];

        $complexityWeights = ['low' => 1, 'medium' => 2, 'high' => 3];
        $totalWeight = 0;
        foreach ($sortedModules as $modName) {
            $totalWeight += $complexityWeights[$moduleMap[$modName]['complexity']] ?? 2;
        }

        $runningWeight = 0;
        foreach ($sortedModules as $modName) {
            $mod = $moduleMap[$modName];
            $weight = $complexityWeights[$mod['complexity']] ?? 2;

            $minWeek = 1;
            foreach ($mod['dependencies'] as $dep) {
                if (isset($moduleTargetWeeks[$dep])) {
                    $minWeek = max($minWeek, $moduleTargetWeeks[$dep] + 1);
                }
            }
            if ($minWeek > $durationWeeks) $minWeek = $durationWeeks;

            $targetIndex = (int)floor(($runningWeight / max(1, $totalWeight)) * $numAvailable);
            $assignedWeek = $availableWeeks[min($numAvailable - 1, $targetIndex)];

            if ($assignedWeek < $minWeek) $assignedWeek = $minWeek;
            if ($assignedWeek > $durationWeeks) $assignedWeek = $durationWeeks;

            $moduleTargetWeeks[$modName] = $assignedWeek;
            $runningWeight += $weight;

            $tasks = $mod['tasks'];
            if (empty($tasks)) {
                $tasks = [
                    [
                        'title' => "Implement {$modName}",
                        'description' => "Complete core deliverables, business logic, and testing for {$modName}.",
                        'deliverable' => "Verified codebase and documentation for {$modName}",
                        'priority' => ($mod['complexity'] === 'high') ? 'high' : 'medium',
                        'skills' => [],
                    ]
                ];
            }

            foreach ($tasks as $t) {
                $scheduledTasks[] = [
                    'module_name' => $modName,
                    'week_number' => $assignedWeek,
                    'title' => $t['title'],
                    'description' => $t['description'],
                    'expected_deliverable' => $t['deliverable'] ?? ($t['expected_deliverable'] ?? 'Deliverable specification'),
                    'priority' => $t['priority'] ?? 'medium',
                    'skills' => $t['skills'] ?? [],
                ];
            }
        }

        usort($scheduledTasks, function ($a, $b) {
            return $a['week_number'] <=> $b['week_number'];
        });

        return [
            'duration_weeks' => $durationWeeks,
            'modules_count' => count($sortedModules),
            'tasks' => $scheduledTasks,
            'module_weeks' => $moduleTargetWeeks,
        ];
    }

    /**
     * Create or revise a weekly project plan for an FYP group.
     */
    public static function createOrUpdatePlan(
        int $groupId,
        int $supervisorId,
        int $durationWeeks,
        string $startDate,
        array $modules = [],
        array $customTasks = [],
        ?string $notes = null
    ): array {
        $group = self::verifyGroupPlanningEligibility($groupId, $supervisorId);

        if (empty($modules)) {
            $modules = self::getDefaultModuleTemplates();
        }

        $timeline = self::calculateWeeklyTimeline($startDate, $durationWeeks);

        if (empty($customTasks)) {
            $generated = self::generateSchedule($durationWeeks, $modules);
            $tasksToSchedule = $generated['tasks'];
        } else {
            $tasksToSchedule = $customTasks;
        }

        // Check for previous plan
        $existingPlan = Database::fetchOne(
            "SELECT * FROM `project_plans` WHERE `group_id` = ? AND `status` != 'archived' ORDER BY `version_no` DESC LIMIT 1",
            [$groupId]
        );

        $versionNo = 1;
        if ($existingPlan) {
            // If the existing plan is already in draft, reuse version; if approved, increment
            if ($existingPlan['status'] === 'approved') {
                $versionNo = (int)$existingPlan['version_no'] + 1;
            } else {
                $versionNo = (int)$existingPlan['version_no'];
            }
        }

        Database::beginTransaction();
        try {
            // Archive any previous draft for this group
            if ($existingPlan && $existingPlan['status'] === 'draft') {
                Database::execute("UPDATE `project_plans` SET `status` = 'archived' WHERE `id` = ?", [(int)$existingPlan['id']]);
            }

            $planSql = "INSERT INTO `project_plans`
                (`group_id`, `supervisor_id`, `version_no`, `title`, `duration_weeks`, `start_date`, `status`, `notes`)
                VALUES (?, ?, ?, ?, ?, ?, 'draft', ?)";
            Database::execute($planSql, [
                $groupId,
                $supervisorId,
                $versionNo,
                $group['project_title'] ?? "FYP Development Plan ({$group['group_code']})",
                $durationWeeks,
                $startDate,
                $notes
            ]);
            $planId = (int)Database::lastInsertId();

            // Insert modules
            $createdModuleMap = [];
            foreach ($modules as $idx => $m) {
                $modName = trim($m['name'] ?? "Module " . ($idx + 1));
                Database::execute(
                    "INSERT INTO `project_modules` (`plan_id`, `name`, `description`, `estimated_complexity`, `target_week`, `order_num`)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [
                        $planId,
                        $modName,
                        $m['description'] ?? '',
                        $m['complexity'] ?? 'medium',
                        $m['target_week'] ?? null,
                        $idx + 1
                    ]
                );
                $createdModuleMap[$modName] = (int)Database::lastInsertId();
            }

            // Single-member auto preselect
            $activeMembers = Database::fetchAll(
                "SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $isSingleMember = (count($activeMembers) === 1);
            $soloStudentId = $isSingleMember ? (int)$activeMembers[0]['student_id'] : null;

            // Insert planned tasks
            foreach ($tasksToSchedule as $task) {
                $modName = $task['module_name'] ?? null;
                $modId = ($modName && isset($createdModuleMap[$modName])) ? $createdModuleMap[$modName] : null;

                $isThesis = (!empty($task['is_final_thesis']) || ($task['task_code'] ?? '') === 'T24' || strcasecmp(trim($task['title']), 'Final Documentation Submission') === 0);
                $weekNo = $isThesis ? $durationWeeks : (int)($task['week_number'] ?? 1);
                if ($weekNo < 1) $weekNo = 1;
                if ($weekNo > $durationWeeks) $weekNo = $durationWeeks;

                $taskTitle = $isThesis ? 'Final Documentation Submission' : trim($task['title']);
                $taskType = $isThesis ? 'final_thesis' : 'development';
                $isFinalThesisFlag = $isThesis ? 1 : 0;

                $assignedStudentId = !empty($task['assigned_student_id']) ? (int)$task['assigned_student_id'] : $soloStudentId;

                Database::execute(
                    "INSERT INTO `project_planned_tasks`
                     (`plan_id`, `module_id`, `week_number`, `title`, `description`, `expected_deliverable`, `priority`, `assigned_student_id`, `is_final_thesis`, `task_type`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $planId,
                        $modId,
                        $weekNo,
                        $taskTitle,
                        trim($task['description'] ?? ''),
                        trim($task['expected_deliverable'] ?? ($task['deliverable'] ?? 'Deliverable completion')),
                        $task['priority'] ?? 'medium',
                        $assignedStudentId,
                        $isFinalThesisFlag,
                        $taskType
                    ]
                );
                $plannedTaskId = (int)Database::lastInsertId();

                // Required skills
                $skillsInput = $task['skills'] ?? ($task['required_skills'] ?? []);
                if (!empty($skillsInput) && is_array($skillsInput)) {
                    foreach ($skillsInput as $skillIdOrKey => $skillVal) {
                        $skillId = 0;
                        $minProf = 'beginner';

                        if (is_numeric($skillIdOrKey) && is_string($skillVal) && in_array($skillVal, ['beginner', 'intermediate', 'advanced'], true)) {
                            $skillId = (int)$skillIdOrKey;
                            $minProf = $skillVal;
                        } elseif (is_numeric($skillVal)) {
                            $skillId = (int)$skillVal;
                        } elseif (is_string($skillVal)) {
                            $cleanSkill = trim($skillVal);
                            $found = Database::fetchOne("SELECT `id` FROM `skills` WHERE `name` LIKE ? LIMIT 1", ['%' . $cleanSkill . '%']);
                            if ($found) $skillId = (int)$found['id'];
                        }

                        if ($skillId > 0) {
                            Database::execute(
                                "INSERT IGNORE INTO `planned_task_required_skills` (`planned_task_id`, `skill_id`, `min_proficiency`)
                                 VALUES (?, ?, ?)",
                                [$plannedTaskId, $skillId, $minProf]
                            );
                        }
                    }
                }
            }

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PROJECT_PLAN_DRAFTED', 'project_plans', ?, ?, ?)",
                [
                    $supervisorId,
                    $planId,
                    json_encode([
                        'group_id' => $groupId,
                        'version_no' => $versionNo,
                        'duration_weeks' => $durationWeeks,
                        'start_date' => $startDate,
                        'tasks_count' => count($tasksToSchedule)
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'plan_id' => $planId,
                'version_no' => $versionNo,
                'tasks_count' => count($tasksToSchedule),
                'message' => "Project weekly plan (v{$versionNo}) generated and saved as draft."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Retrieve complete plan details with modules, timeline, planned tasks, and rescheduling metadata.
     */
    public static function getPlanDetails(int $planId, ?int $supervisorId = null): ?array
    {
        $plan = Database::fetchOne(
            "SELECT pp.*, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`, fg.`group_code`, fg.`supervisor_id`,
                    fg.`leader_student_id`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`section`, fc.`academic_session`,
                    fc.`primary_supervisor_id`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                    parent.`version_no` AS `parent_version_no`
             FROM `project_plans` pp
             JOIN `fyp_groups` fg ON pp.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` sup ON COALESCE(pp.`supervisor_id`, fg.`supervisor_id`, fc.`primary_supervisor_id`) = sup.`id`
             LEFT JOIN `project_plans` parent ON pp.`parent_plan_id` = parent.`id`
             WHERE pp.`id` = ?",
            [$planId]
        );

        if (!$plan) {
            return null;
        }

        if ($supervisorId !== null) {
            $isPrimary = ((int)$plan['supervisor_id'] === $supervisorId || (int)($plan['primary_supervisor_id'] ?? 0) === $supervisorId);
            $isClassSupervisor = (bool)Database::fetchOne(
                "SELECT 1 FROM `class_supervisors` cs 
                 JOIN `fyp_groups` fg ON cs.`class_id` = fg.`class_id`
                 WHERE fg.`id` = ? AND cs.`supervisor_id` = ? AND cs.`status` = 'active'",
                [(int)$plan['group_id'], $supervisorId]
            );
            if (!$isPrimary && !$isClassSupervisor) {
                throw new RuntimeException("Forbidden: You are not authorized to access this project plan.");
            }
        }

        $timeline = self::calculateWeeklyTimeline($plan['start_date'] ?? null, (int)$plan['duration_weeks']);

        $modules = Database::fetchAll(
            "SELECT * FROM `project_modules` WHERE `plan_id` = ? ORDER BY `order_num` ASC",
            [$planId]
        );

        $tasks = Database::fetchAll(
            "SELECT ppt.*, pm.`name` AS `module_name`,
                    u.`name` AS `assigned_student_name`, u.`email` AS `assigned_student_email`,
                    sp.`roll_no` AS `assigned_student_roll_no`,
                    wt.`state` AS `weekly_task_state`, wt.`due_at` AS `weekly_task_due_at`,
                    wt.`progress_percent`, wt.`draft_note`
             FROM `project_planned_tasks` ppt
             LEFT JOIN `project_modules` pm ON ppt.`module_id` = pm.`id`
             LEFT JOIN `users` u ON ppt.`assigned_student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `weekly_tasks` wt ON ppt.`weekly_task_id` = wt.`id`
             WHERE ppt.`plan_id` = ?
             ORDER BY ppt.`week_number` ASC, COALESCE(ppt.`order_num`, 1) ASC, ppt.`id` ASC",
            [$planId]
        );

        foreach ($tasks as &$t) {
            $t['required_skills'] = Database::fetchAll(
                "SELECT s.`id`, s.`name`, s.`category`, ptrs.`min_proficiency`
                 FROM `planned_task_required_skills` ptrs
                 JOIN `skills` s ON ptrs.`skill_id` = s.`id`
                 WHERE ptrs.`planned_task_id` = ?",
                [(int)$t['id']]
            );
        }

        // Rescheduling history if present
        $reschedulingHistory = Database::fetchAll(
            "SELECT prh.*, u.`name` AS `supervisor_name`
             FROM `project_rescheduling_history` prh
             JOIN `users` u ON prh.`supervisor_id` = u.`id`
             WHERE prh.`new_plan_id` = ? OR prh.`previous_plan_id` = ?
             ORDER BY prh.`created_at` DESC",
            [$planId, $planId]
        );

        return [
            'plan' => $plan,
            'timeline' => $timeline,
            'modules' => $modules,
            'tasks' => $tasks,
            'rescheduling_history' => $reschedulingHistory,
        ];
    }

    /**
     * Retrieve the active or draft plan for an FYP group.
     */
    public static function getGroupPlan(int $groupId): ?array
    {
        $plan = Database::fetchOne(
            "SELECT `id` FROM `project_plans` 
             WHERE `group_id` = ? AND `status` IN ('approved', 'pending_review', 'revision_required', 'draft') 
             ORDER BY CASE 
                WHEN `status` = 'approved' THEN 1 
                WHEN `status` = 'pending_review' THEN 2 
                WHEN `status` = 'revision_required' THEN 3 
                ELSE 4 
             END, `version_no` DESC 
             LIMIT 1",
            [$groupId]
        );

        if (!$plan) {
            return null;
        }

        return self::getPlanDetails((int)$plan['id']);
    }

    /**
     * Supervisor edits or adds a planned task within a draft plan.
     */
    public static function updatePlannedTask(int $taskId, int $supervisorId, array $data): array
    {
        $task = Database::fetchOne(
            "SELECT ppt.*, pp.`supervisor_id`, pp.`status` AS `plan_status`, pp.`start_date`, pp.`duration_weeks`
             FROM `project_planned_tasks` ppt
             JOIN `project_plans` pp ON ppt.`plan_id` = pp.`id`
             WHERE ppt.`id` = ?",
            [$taskId]
        );

        if (!$task) {
            throw new RuntimeException("Planned task not found.");
        }

        if ((int)$task['supervisor_id'] !== $supervisorId) {
            throw new RuntimeException("Forbidden: You are not authorized to edit tasks in this plan.");
        }

        $title = trim($data['title'] ?? $task['title']);
        $desc = trim($data['description'] ?? $task['description']);
        $deliv = trim($data['expected_deliverable'] ?? $task['expected_deliverable']);
        $weekNo = (int)($data['week_number'] ?? $task['week_number']);
        $priority = $data['priority'] ?? $task['priority'];
        $assignedId = isset($data['assigned_student_id']) ? (int)$data['assigned_student_id'] : $task['assigned_student_id'];

        Database::execute(
            "UPDATE `project_planned_tasks`
             SET `title` = ?, `description` = ?, `expected_deliverable` = ?, `week_number` = ?, `priority` = ?, `assigned_student_id` = ?
             WHERE `id` = ?",
            [$title, $desc, $deliv, $weekNo, $priority, $assignedId ?: null, $taskId]
        );

        // If this planned task is already instantiated as an active weekly task, sync it immediately
        if (!empty($task['weekly_task_id'])) {
            $timeline = self::calculateWeeklyTimeline($task['start_date'], (int)$task['duration_weeks']);
            $weekTimeline = $timeline[$weekNo] ?? ($timeline[1] ?? null);
            if ($weekTimeline) {
                Database::execute(
                    "UPDATE `weekly_tasks`
                     SET `title` = ?, `description` = ?, `expected_deliverable` = ?, `week_number` = ?, `priority` = ?,
                         `assignee_student_id` = ?, `due_at` = ?, `week_start_date` = ?
                     WHERE `id` = ?",
                    [
                        $title,
                        $desc,
                        $deliv,
                        $weekNo,
                        $priority,
                        $assignedId ?: null,
                        $weekTimeline['due_at_utc'],
                        $weekTimeline['start_date_pkt'],
                        (int)$task['weekly_task_id']
                    ]
                );
            }
        }

        return ['success' => true, 'message' => "Planned task updated successfully."];
    }

    /**
     * Officially approve and publish the initial weekly project plan.
     * Transitions draft plan to 'approved' and instantiates weekly_tasks with timeline deadlines.
     */
    public static function approvePlan(int $planId, int $supervisorId): array
    {
        $planDetails = self::getPlanDetails($planId, $supervisorId);
        if (!$planDetails) {
            throw new RuntimeException("Project plan not found.");
        }
        $plan = $planDetails['plan'];
        $timeline = $planDetails['timeline'];
        $tasks = $planDetails['tasks'];

        if (empty($tasks)) {
            throw new RuntimeException("Cannot approve a project plan with zero tasks.");
        }

        $groupId = (int)$plan['group_id'];

        // 1. Primary Supervisor authorization check
        $isPrimary = ((int)$plan['supervisor_id'] === $supervisorId || (int)($plan['primary_supervisor_id'] ?? 0) === $supervisorId);
        if (!$isPrimary) {
            throw new RuntimeException("Forbidden: Only the Primary Supervisor is authorized to approve the weekly project plan.");
        }

        // 2. PART 6 ACTIVATION RULE: Project Proposal must be approved first!
        $proposal = Database::fetchOne(
            "SELECT `id`, `status` FROM `proposals` WHERE `group_id` = ?",
            [$groupId]
        );
        if (!$proposal || $proposal['status'] !== 'approved') {
            throw new RuntimeException("Cannot approve weekly plan: The Project Proposal must be officially approved by the supervisor first.");
        }

        Database::beginTransaction();
        try {
            // 3. Mark plan as approved with reviewer audit
            Database::execute(
                "UPDATE `project_plans` 
                 SET `status` = 'approved', `approved_at` = UTC_TIMESTAMP(), `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `supervisor_feedback` = NULL
                 WHERE `id` = ?",
                [$supervisorId, $planId]
            );

            // 4. Instantiate or synchronize into weekly_tasks
            foreach ($tasks as $pt) {
                $isThesis = (!empty($pt['is_final_thesis']) || strcasecmp(trim($pt['title']), 'Final Documentation Submission') === 0);
                $weekNo = $isThesis ? (int)$plan['duration_weeks'] : (int)$pt['week_number'];
                $weekTimeline = $timeline[$weekNo] ?? $timeline[count($timeline)];
                $studentId = !empty($pt['assigned_student_id']) ? (int)$pt['assigned_student_id'] : null;
                $taskType = $isThesis ? 'final_thesis' : 'development';
                $isThesisFlag = $isThesis ? 1 : 0;

                if (!empty($pt['weekly_task_id'])) {
                    Database::execute(
                        "UPDATE `weekly_tasks`
                         SET `title` = ?, `description` = ?, `expected_deliverable` = ?, `priority` = ?,
                             `due_at` = ?, `week_start_date` = ?, `is_final_thesis` = ?, `task_type` = ?
                         WHERE `id` = ?",
                        [
                            $pt['title'],
                            $pt['description'],
                            $pt['expected_deliverable'],
                            $pt['priority'],
                            $weekTimeline['due_at_utc'],
                            $weekTimeline['start_date_pkt'],
                            $isThesisFlag,
                            $taskType,
                            (int)$pt['weekly_task_id']
                        ]
                    );
                    $wtId = (int)$pt['weekly_task_id'];
                } else {
                    if (!$studentId) {
                        $leader = Database::fetchOne("SELECT `leader_student_id` FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
                        $studentId = (int)($leader['leader_student_id'] ?? 0);
                    }

                    $insertSql = "INSERT INTO `weekly_tasks`
                        (`group_id`, `plan_id`, `supervisor_id`, `assignee_student_id`, `title`, `description`, `expected_deliverable`,
                         `week_number`, `week_start_date`, `due_at`, `state`, `priority`, `is_final_thesis`, `task_type`)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)";
                    Database::execute($insertSql, [
                        $groupId,
                        $planId,
                        $supervisorId,
                        $studentId > 0 ? $studentId : null,
                        $pt['title'],
                        $pt['description'],
                        $pt['expected_deliverable'],
                        $weekNo,
                        $weekTimeline['start_date_pkt'],
                        $weekTimeline['due_at_utc'],
                        $pt['priority'],
                        $isThesisFlag,
                        $taskType
                    ]);
                    $wtId = (int)Database::lastInsertId();

                    Database::execute(
                        "UPDATE `project_planned_tasks` SET `weekly_task_id` = ?, `assigned_student_id` = ? WHERE `id` = ?",
                        [$wtId, $studentId > 0 ? $studentId : null, (int)$pt['id']]
                    );
                }

                if ($isThesis) {
                    \App\Services\ThesisService::ensureSubmissionRecordExists($groupId, $wtId);
                }

                // Record recommendation snapshot for assigned student
                if ($studentId > 0) {
                    Database::execute(
                        "INSERT INTO `recommendation_snapshots` (`task_id`, `student_id`, `score`, `components_json`, `calculated_at`)
                         VALUES (?, ?, 100.00, ?, UTC_TIMESTAMP())",
                        [
                            $wtId,
                            $studentId,
                            json_encode([
                                'reason' => 'Supervisor confirmed assignment upon plan approval',
                                'supervisor_id' => $supervisorId,
                                'plan_id' => $planId,
                                'task_id' => $wtId,
                            ])
                        ]
                    );
                }

                // Copy required skills
                if (!empty($pt['required_skills'])) {
                    foreach ($pt['required_skills'] as $rSkill) {
                        Database::execute(
                            "INSERT IGNORE INTO `task_required_skills` (`task_id`, `skill_id`, `min_proficiency`)
                             VALUES (?, ?, ?)",
                            [$wtId, (int)$rSkill['id'], $rSkill['min_proficiency']]
                        );
                    }
                }
            }

            // 5. Notify all group members in-app
            $members = Database::fetchAll("SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1", [$groupId]);
            foreach ($members as $m) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'plan_approved', 'Weekly Project Plan Approved', ?)",
                    [
                        (int)$m['student_id'],
                        "Your supervisor ({$plan['supervisor_name']}) has approved the {$plan['duration_weeks']}-week project plan for {$plan['group_name']}."
                    ]
                );
            }

            // 6. Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PROJECT_PLAN_APPROVED', 'project_plans', ?, ?, ?)",
                [
                    $supervisorId,
                    $planId,
                    json_encode([
                        'group_id' => $groupId,
                        'version_no' => (int)$plan['version_no'],
                        'tasks_activated' => count($tasks),
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // 7. Enqueue email notification strictly to Group Leader
            try {
                PlanningNotificationService::notifyPlanApproved($planId, $supervisorId);
            } catch (\Throwable $e) {
                \App\Core\Logger::error("[Planning Approval Email Error] " . $e->getMessage());
            }

            return [
                'success' => true,
                'plan_id' => $planId,
                'tasks_activated' => count($tasks),
                'message' => "Project weekly plan (v{$plan['version_no']}) approved and published successfully. {$plan['duration_weeks']} weeks of tasks are now active."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Primary Supervisor rejects / requests revision on a proposed weekly project plan.
     * Enforces mandatory non-empty written feedback explaining requested changes.
     */
    public static function rejectPlan(int $planId, int $supervisorId, string $feedbackText): array
    {
        $planDetails = self::getPlanDetails($planId, $supervisorId);
        if (!$planDetails) {
            throw new RuntimeException("Project plan not found.");
        }
        $plan = $planDetails['plan'];
        $groupId = (int)$plan['group_id'];

        // Primary Supervisor authorization check
        $isPrimary = ((int)$plan['supervisor_id'] === $supervisorId || (int)($plan['primary_supervisor_id'] ?? 0) === $supervisorId);
        if (!$isPrimary) {
            throw new RuntimeException("Forbidden: Only the Primary Supervisor is authorized to reject or request revisions on the weekly project plan.");
        }

        $feedbackText = trim($feedbackText);
        if (empty($feedbackText) || strlen($feedbackText) < 5) {
            throw new RuntimeException("Reason for rejection / requested changes is mandatory (minimum 5 characters).");
        }

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `project_plans` 
                 SET `status` = 'revision_required', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `supervisor_feedback` = ?
                 WHERE `id` = ?",
                [$supervisorId, $feedbackText, $planId]
            );

            // In-app notification strictly to Group Leader
            $leaderId = (int)($plan['leader_student_id'] ?? 0);
            if ($leaderId > 0) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'plan_revision_required', 'Weekly Project Plan Revision Requested', ?)",
                    [
                        $leaderId,
                        "Your Primary Supervisor ({$plan['supervisor_name']}) has requested revisions on your proposed weekly plan: \"{$plan['title']}\"."
                    ]
                );
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PROJECT_PLAN_REVISION_REQUESTED', 'project_plans', ?, ?, ?)",
                [
                    $supervisorId,
                    $planId,
                    json_encode([
                        'group_id' => $groupId,
                        'version_no' => (int)$plan['version_no'],
                        'feedback_length' => strlen($feedbackText)
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            try {
                PlanningNotificationService::notifyPlanRejected($planId, $feedbackText, $supervisorId);
            } catch (\Throwable $e) {
                \App\Core\Logger::error("[Planning Rejection Email Error] " . $e->getMessage());
            }

            return [
                'success' => true,
                'plan_id' => $planId,
                'status' => 'revision_required',
                'message' => 'Weekly plan returned to Group Leader for revision with written feedback.'
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Save student-proposed weekly project plan (called during proposal submission, draft saving, or plan revision).
     */
    public static function saveProposedWeeklyPlan(
        int $groupId,
        int $leaderStudentId,
        int $durationWeeks,
        mixed $weeksData,
        bool $isDraft = false,
        ?int $proposalId = null,
        ?int $proposalVersionId = null
    ): array {
        // 1. Fetch group & verify leader permissions
        $sql = "SELECT fg.*, fc.`name` AS `class_name`, fc.`class_code`, fc.`primary_supervisor_id`
                FROM `fyp_groups` fg
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                WHERE fg.`id` = ? LIMIT 1";
        $group = Database::fetchOne($sql, [$groupId]);
        if (!$group) {
            throw new RuntimeException("FYP Group not found.");
        }

        if ((int)$group['leader_student_id'] !== $leaderStudentId) {
            throw new RuntimeException("Forbidden: Only the appointed Group Leader can propose or revise the weekly project plan.");
        }

        $durationWeeks = (int)$durationWeeks;
        if ($durationWeeks < 1 || $durationWeeks > 52) {
            throw new RuntimeException("Total project duration must be an integer between 1 and 52 weeks.");
        }

        // 2. Normalize $weeksData
        if (is_string($weeksData)) {
            $decoded = json_decode($weeksData, true);
            if (is_array($decoded)) {
                $weeksData = $decoded['weeks'] ?? $decoded;
            } else {
                $weeksData = [];
            }
        } elseif (isset($weeksData['weeks']) && is_array($weeksData['weeks'])) {
            $weeksData = $weeksData['weeks'];
        }

        // Organize input tasks by week number
        $parsedWeeks = [];
        $totalDevTasks = 0;

        foreach ($weeksData as $wKey => $wVal) {
            $wNum = is_numeric($wKey) ? (int)$wKey : (int)($wVal['week_number'] ?? 0);
            if ($wNum < 1 || $wNum > $durationWeeks) {
                continue;
            }

            $rawTasks = $wVal['tasks'] ?? (is_array($wVal) ? $wVal : []);
            if (!is_array($rawTasks)) {
                $rawTasks = [];
            }

            $weekTasks = [];
            foreach ($rawTasks as $t) {
                if (!is_array($t)) continue;
                $tTitle = trim($t['title'] ?? '');
                $tDesc = trim($t['description'] ?? '');
                $tDeliverable = trim($t['expected_deliverable'] ?? ($t['deliverable'] ?? ''));
                $isThesis = !empty($t['is_final_thesis']) || ($wNum === $durationWeeks && strcasecmp($tTitle, 'Final Documentation Submission') === 0);

                if (!$isThesis) {
                    if (empty($tTitle) && empty($tDesc) && empty($tDeliverable)) {
                        continue;
                    }
                    if (!$isDraft) {
                        if (empty($tTitle)) {
                            throw new RuntimeException("Task Title is required for all development tasks in Week {$wNum}.");
                        }
                        if (empty($tDesc)) {
                            throw new RuntimeException("Task Description is required for task '{$tTitle}' in Week {$wNum}.");
                        }
                        if (empty($tDeliverable)) {
                            throw new RuntimeException("Expected Deliverable is required for task '{$tTitle}' in Week {$wNum}.");
                        }
                    }
                    $totalDevTasks++;
                }

                $weekTasks[] = [
                    'title' => $tTitle,
                    'description' => $tDesc,
                    'expected_deliverable' => $tDeliverable,
                    'priority' => in_array($t['priority'] ?? '', ['low', 'medium', 'high'], true) ? $t['priority'] : 'medium',
                    'is_final_thesis' => $isThesis ? 1 : 0,
                    'task_type' => $isThesis ? 'final_thesis' : 'development',
                ];
            }
            $parsedWeeks[$wNum] = $weekTasks;
        }

        // Validate development tasks
        if (!$isDraft && $durationWeeks >= 2 && $totalDevTasks === 0) {
            throw new RuntimeException("Please define at least one development task in your weekly plan.");
        }

        // Ensure Final Documentation Submission is in the final week (Week $durationWeeks)
        $thesisTask = [
            'title' => 'Final Documentation Submission',
            'description' => 'Complete, format, and upload the final FYP documentation file for supervisor evaluation, plagiarism check, and degree completion clearance.',
            'expected_deliverable' => 'Complete Final Documentation Document (PDF) & Evaluation Clearance',
            'priority' => 'high',
            'is_final_thesis' => 1,
            'task_type' => 'final_thesis',
        ];

        if (!isset($parsedWeeks[$durationWeeks])) {
            $parsedWeeks[$durationWeeks] = [];
        }
        $hasThesisInFinal = false;
        foreach ($parsedWeeks[$durationWeeks] as &$existingT) {
            if (!empty($existingT['is_final_thesis']) || strcasecmp($existingT['title'], 'Final Documentation Submission') === 0) {
                $existingT['is_final_thesis'] = 1;
                $existingT['task_type'] = 'final_thesis';
                $existingT['title'] = 'Final Documentation Submission';
                $hasThesisInFinal = true;
                break;
            }
        }
        if (!$hasThesisInFinal) {
            $parsedWeeks[$durationWeeks][] = $thesisTask;
        }

        // Ensure no earlier week has a documentation task
        for ($w = 1; $w < $durationWeeks; $w++) {
            if (isset($parsedWeeks[$w])) {
                $cleaned = [];
                foreach ($parsedWeeks[$w] as $cw) {
                    if (empty($cw['is_final_thesis']) && strcasecmp($cw['title'], 'Final Documentation Submission') !== 0) {
                        $cleaned[] = $cw;
                    }
                }
                $parsedWeeks[$w] = $cleaned;
            }
        }

        // Build compiled structure for JSON storage
        $compiledWeeks = [];
        for ($w = 1; $w <= $durationWeeks; $w++) {
            $wTasks = $parsedWeeks[$w] ?? [];
            $compiledWeeks[] = [
                'week_number' => $w,
                'tasks' => $wTasks,
            ];
        }

        $structuredTimeline = [
            'duration_weeks' => $durationWeeks,
            'weeks' => $compiledWeeks,
        ];
        $timelineJson = json_encode($structuredTimeline, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $supervisorId = !empty($group['supervisor_id']) ? (int)$group['supervisor_id'] : (!empty($group['primary_supervisor_id']) ? (int)$group['primary_supervisor_id'] : null);

        // Find existing plan
        $existingPlan = Database::fetchOne(
            "SELECT * FROM `project_plans` WHERE `group_id` = ? AND `status` != 'archived' ORDER BY `version_no` DESC LIMIT 1",
            [$groupId]
        );

        $planStatus = $isDraft ? 'draft' : 'pending_review';
        $versionNo = 1;

        if ($existingPlan) {
            if ($existingPlan['status'] === 'approved') {
                $versionNo = (int)$existingPlan['version_no'] + 1;
            } else {
                $versionNo = (int)$existingPlan['version_no'];
            }
        }

        Database::beginTransaction();
        try {
            $planId = null;

            if ($existingPlan && in_array($existingPlan['status'], ['draft', 'pending_review', 'revision_required'], true)) {
                // Update existing active unapproved plan
                $planId = (int)$existingPlan['id'];
                Database::execute(
                    "UPDATE `project_plans` SET
                        `duration_weeks` = ?,
                        `status` = ?,
                        `proposal_id` = COALESCE(?, `proposal_id`),
                        `proposal_version_id` = COALESCE(?, `proposal_version_id`),
                        `supervisor_id` = COALESCE(?, `supervisor_id`),
                        `created_by_student_id` = ?,
                        `submitted_at` = CASE WHEN ? = 'pending_review' THEN UTC_TIMESTAMP() ELSE `submitted_at` END,
                        `supervisor_feedback` = CASE WHEN ? = 'pending_review' THEN NULL ELSE `supervisor_feedback` END,
                        `updated_at` = CURRENT_TIMESTAMP
                     WHERE `id` = ?",
                    [
                        $durationWeeks,
                        $planStatus,
                        $proposalId,
                        $proposalVersionId,
                        $supervisorId,
                        $leaderStudentId,
                        $planStatus,
                        $planStatus,
                        $planId
                    ]
                );

                // Remove unlinked planned tasks
                Database::execute(
                    "DELETE FROM `project_planned_tasks` WHERE `plan_id` = ? AND `weekly_task_id` IS NULL",
                    [$planId]
                );
            } else {
                // Archive any old plan if a new version is created
                if ($existingPlan && $existingPlan['status'] === 'approved') {
                    Database::execute(
                        "UPDATE `project_plans` SET `status` = 'archived' WHERE `id` = ?",
                        [(int)$existingPlan['id']]
                    );
                }

                $projectTitle = $group['title'] ?? ("FYP Project Plan (" . $group['group_code'] . ")");
                Database::execute(
                    "INSERT INTO `project_plans`
                     (`group_id`, `proposal_id`, `proposal_version_id`, `supervisor_id`, `created_by_student_id`, `version_no`, `title`, `duration_weeks`, `status`, `submitted_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CASE WHEN ? = 'pending_review' THEN UTC_TIMESTAMP() ELSE NULL END)",
                    [
                        $groupId,
                        $proposalId,
                        $proposalVersionId,
                        $supervisorId,
                        $leaderStudentId,
                        $versionNo,
                        $projectTitle,
                        $durationWeeks,
                        $planStatus,
                        $planStatus
                    ]
                );
                $planId = (int)Database::lastInsertId();
            }

            // Insert planned tasks
            $totalInsertedTasks = 0;
            foreach ($compiledWeeks as $cWeek) {
                $wNo = (int)$cWeek['week_number'];
                $orderNum = 1;
                foreach ($cWeek['tasks'] as $tItem) {
                    Database::execute(
                        "INSERT INTO `project_planned_tasks`
                         (`plan_id`, `week_number`, `order_num`, `title`, `description`, `expected_deliverable`, `priority`, `is_final_thesis`, `task_type`)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [
                            $planId,
                            $wNo,
                            $orderNum++,
                            $tItem['title'],
                            $tItem['description'],
                            $tItem['expected_deliverable'],
                            $tItem['priority'] ?? 'medium',
                            $tItem['is_final_thesis'] ?? 0,
                            $tItem['task_type'] ?? 'development'
                        ]
                    );
                    $totalInsertedTasks++;
                }
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, ?, 'project_plans', ?, ?, ?)",
                [
                    $leaderStudentId,
                    $isDraft ? 'PROJECT_PLAN_DRAFTED' : 'PROJECT_PLAN_SUBMITTED',
                    $planId,
                    json_encode([
                        'group_id' => $groupId,
                        'duration_weeks' => $durationWeeks,
                        'tasks_count' => $totalInsertedTasks,
                        'is_draft' => $isDraft
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // Enqueue submission notification to faculty supervisors
            if (!$isDraft) {
                try {
                    $isResub = ($existingPlan && ($existingPlan['status'] === 'revision_required' || $versionNo > 1));
                    PlanningNotificationService::notifyPlanSubmitted($planId, $isResub);
                } catch (\Throwable $e) {
                    \App\Core\Logger::error("[Planning Submission Email Error] " . $e->getMessage());
                }
            }

            return [
                'success' => true,
                'plan_id' => $planId,
                'version_no' => $versionNo,
                'duration_weeks' => $durationWeeks,
                'tasks_count' => $totalInsertedTasks,
                'timeline_json' => $timelineJson,
                'message' => $isDraft
                    ? "Weekly project plan draft saved successfully."
                    : "Weekly project plan submitted successfully for supervisor review."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Decode and format structured timeline for display.
     */
    public static function formatTimelineForDisplay(?string $timeline): array
    {
        if (empty($timeline)) {
            return ['is_structured' => false, 'text' => ''];
        }

        $decoded = json_decode($timeline, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && isset($decoded['duration_weeks'])) {
            return [
                'is_structured' => true,
                'duration_weeks' => (int)$decoded['duration_weeks'],
                'weeks' => $decoded['weeks'] ?? [],
            ];
        }

        return [
            'is_structured' => false,
            'text' => $timeline,
        ];
    }

    /**
     * Format structured timeline JSON into clean plain-text summary (for PDF / legacy exports).
     */
    public static function formatTimelineToText(?string $timeline): string
    {
        $display = self::formatTimelineForDisplay($timeline);
        if (!$display['is_structured']) {
            return (string)($display['text'] ?? '');
        }

        $lines = ["Total Project Duration: {$display['duration_weeks']} Weeks\n"];
        foreach ($display['weeks'] as $w) {
            $wNo = (int)($w['week_number'] ?? 1);
            $lines[] = "--- WEEK {$wNo} ---";
            $tasks = $w['tasks'] ?? [];
            if (empty($tasks)) {
                $lines[] = "No specific development tasks scheduled.";
            } else {
                foreach ($tasks as $idx => $t) {
                    $prefix = count($tasks) > 1 ? ("Task " . ($idx + 1) . ": ") : "";
                    $isThesis = !empty($t['is_final_thesis']) ? " [MANDATORY FINAL DOCUMENTATION]" : "";
                    $lines[] = "{$prefix}{$t['title']}{$isThesis}";
                    if (!empty($t['description'])) {
                        $lines[] = "Description: {$t['description']}";
                    }
                    if (!empty($t['expected_deliverable'])) {
                        $lines[] = "Expected Deliverable: {$t['expected_deliverable']}";
                    }
                }
            }
            $lines[] = "";
        }

        return trim(implode("\n", $lines));
    }

    // ==============================================================================
    // PART 4: DYNAMIC WEEKLY TASK RESCHEDULING ENGINE
    // ==============================================================================

    /**
     * Retrieve complete rescheduling context for an active approved project plan.
     * Accurately categorizes completed, submitted, in-progress, pending, and overdue tasks.
     */
    public static function getReschedulingContext(int $planId, int $supervisorId): array
    {
        $planDetails = self::getPlanDetails($planId, $supervisorId);
        if (!$planDetails) {
            throw new RuntimeException("Project plan not found or unauthorized.");
        }

        $plan = $planDetails['plan'];
        if ($plan['status'] !== 'approved') {
            throw new RuntimeException("Only approved and active project plans can be rescheduled.");
        }

        $groupId = (int)$plan['group_id'];
        $durationWeeks = (int)$plan['duration_weeks'];
        $startDate = $plan['start_date'];

        $currentWeek = self::getCurrentProjectWeek($startDate, $durationWeeks);

        // Fetch all weekly_tasks for this group
        $weeklyTasks = Database::fetchAll(
            "SELECT wt.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no` AS `student_roll_no`,
                    sub.`submitted_at`, sub.`status` AS `submission_status`,
                    rev.`decision` AS `review_decision`, rev.`feedback_text`
             FROM `weekly_tasks` wt
             LEFT JOIN `users` u ON wt.`assignee_student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `task_submissions` sub ON sub.`id` = (
                 SELECT MAX(`id`) FROM `task_submissions` WHERE `task_id` = wt.`id`
             )
             LEFT JOIN `task_reviews` rev ON rev.`id` = (
                 SELECT MAX(`id`) FROM `task_reviews` WHERE `task_id` = wt.`id`
             )
             WHERE wt.`group_id` = ?
             ORDER BY wt.`week_number` ASC, wt.`id` ASC",
            [$groupId]
        );

        $completedTasks = [];
        $submittedTasks = [];
        $inProgressTasks = [];
        $pendingTasks = [];
        $changesRequestedTasks = [];
        $overdueTasks = [];

        $nowUtc = gmdate('Y-m-d H:i:s');
        $remainingWorkloadPoints = 0;
        $complexityWeights = ['low' => 1, 'medium' => 2, 'high' => 3];

        foreach ($weeklyTasks as $task) {
            $state = $task['state'];
            $priority = $task['priority'] ?? 'medium';
            $weight = $complexityWeights[$priority] ?? 2;

            if ($state === 'approved') {
                $completedTasks[] = $task;
            } elseif ($state === 'submitted') {
                $submittedTasks[] = $task;
            } else {
                $remainingWorkloadPoints += $weight;

                if ($state === 'in_progress') {
                    $inProgressTasks[] = $task;
                } elseif ($state === 'changes_requested') {
                    $changesRequestedTasks[] = $task;
                } else {
                    $pendingTasks[] = $task;
                }

                if ($task['due_at'] < $nowUtc) {
                    $overdueTasks[] = $task;
                }
            }
        }

        $timeline = $planDetails['timeline'];
        $originalEndDate = $timeline[$durationWeeks]['end_date_pkt'] ?? $plan['start_date'];
        $remainingWeeks = max(1, $durationWeeks - $currentWeek + 1);

        $members = Database::fetchAll(
            "SELECT gm.`student_id`, u.`name`, u.`email`, sp.`roll_no`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1",
            [$groupId]
        );

        return [
            'plan' => $plan,
            'current_week' => $currentWeek,
            'total_duration_weeks' => $durationWeeks,
            'original_start_date' => $startDate,
            'original_end_date' => $originalEndDate,
            'remaining_weeks' => $remainingWeeks,
            'timeline' => $timeline,
            'all_tasks' => $weeklyTasks,
            'completed_tasks' => $completedTasks,
            'submitted_tasks' => $submittedTasks,
            'in_progress_tasks' => $inProgressTasks,
            'pending_tasks' => $pendingTasks,
            'changes_requested_tasks' => $changesRequestedTasks,
            'overdue_tasks' => $overdueTasks,
            'remaining_tasks_count' => count($inProgressTasks) + count($pendingTasks) + count($changesRequestedTasks),
            'remaining_workload_points' => $remainingWorkloadPoints,
            'members' => $members,
        ];
    }

    /**
     * Generate Revised Project Plan Draft with Dynamic Workload Redistribution.
     * Preserves completed and submitted tasks, redistributing unfinished work across new remaining weeks.
     */
    public static function generateRevisedDraftPlan(
        int $planId,
        int $supervisorId,
        int $newRemainingWeeks,
        ?string $newFinalDate,
        string $reason
    ): array {
        $context = self::getReschedulingContext($planId, $supervisorId);
        $plan = $context['plan'];
        $currentWeek = $context['current_week'];
        $startDate = $context['original_start_date'];
        $groupId = (int)$plan['group_id'];

        $reason = trim($reason);
        if (empty($reason) || strlen($reason) < 5) {
            throw new RuntimeException("A clear reason for deadline change / rescheduling is mandatory (minimum 5 characters).");
        }

        // If a new final date was picked, calculate remaining weeks to that Tuesday-Monday cutoff
        if (!empty($newFinalDate)) {
            $tzPkt = new DateTimeZone('Asia/Karachi');
            $finalDt = new DateTime($newFinalDate, $tzPkt);
            $currWeekStart = clone new DateTime($startDate, $tzPkt);
            $currWeekStart->modify('+' . (($currentWeek - 1) * 7) . ' days');

            if ($finalDt < $currWeekStart) {
                throw new RuntimeException("New completion date must be later than the start of current project week ({$currWeekStart->format('M d, Y')}).");
            }

            $diffDays = (int)$currWeekStart->diff($finalDt)->format('%r%a');
            $calculatedWeeks = (int)ceil($diffDays / 7);
            if ($calculatedWeeks >= 1) {
                $newRemainingWeeks = min(52, $calculatedWeeks);
            }
        }

        if ($newRemainingWeeks < 1 || $newRemainingWeeks > 52) {
            throw new RuntimeException("Remaining weeks must be between 1 and 52.");
        }

        // New total duration is completed weeks before current week + new remaining weeks
        $newTotalDurationWeeks = ($currentWeek - 1) + $newRemainingWeeks;
        $newTimeline = self::calculateWeeklyTimeline($startDate, $newTotalDurationWeeks);

        // Separate tasks: Completed & Submitted vs Unfinished
        $completedTasks = $context['completed_tasks'];
        $submittedTasks = $context['submitted_tasks'];
        $unfinishedTasks = array_merge($context['in_progress_tasks'], $context['pending_tasks'], $context['changes_requested_tasks']);

        $complexityWeights = ['low' => 1, 'medium' => 2, 'high' => 3];
        $totalUnfinishedPoints = 0;
        foreach ($unfinishedTasks as $ut) {
            $totalUnfinishedPoints += $complexityWeights[$ut['priority'] ?? 'medium'] ?? 2;
        }

        // Feasibility check
        $density = $totalUnfinishedPoints / max(1, $newRemainingWeeks);
        $feasibilityWarning = null;
        if ($newRemainingWeeks === 1 && count($unfinishedTasks) > 2) {
            $feasibilityWarning = "Feasibility Alert: " . count($unfinishedTasks) . " unfinished deliverables ({$totalUnfinishedPoints} effort pts) compressed into just 1 remaining week. Substantial risk of incomplete work.";
        } elseif ($density > 6.0) {
            $feasibilityWarning = "High Density Warning: Average remaining workload is ~" . number_format($density, 1) . " pts/week across {$newRemainingWeeks} remaining weeks.";
        }

        // Available new week buckets for unfinished tasks: currentWeek through (currentWeek + newRemainingWeeks - 1)
        $newWeekSlots = range($currentWeek, $currentWeek + $newRemainingWeeks - 1);
        $numSlots = count($newWeekSlots);

        // Distribute unfinished tasks across the new week slots
        $runningWeight = 0;
        $rescheduledTaskMap = [];
        $comparison = [];

        // 1. Process Completed Tasks (Unchanged)
        foreach ($completedTasks as $ct) {
            $comparison[] = [
                'task_id' => (int)$ct['id'],
                'title' => $ct['title'],
                'deliverable' => $ct['expected_deliverable'],
                'student_name' => $ct['student_name'] ?? 'Unassigned',
                'state' => 'approved',
                'original_week' => (int)$ct['week_number'],
                'revised_week' => (int)$ct['week_number'],
                'original_due_at' => $ct['due_at'],
                'revised_due_at' => $ct['due_at'],
                'change_type' => 'preserved_completed',
                'change_label' => 'Approved (Unchanged)',
                'badge_class' => 'bg-success text-white',
            ];
        }

        // 2. Process Submitted Tasks Awaiting Review (Preserved)
        foreach ($submittedTasks as $st) {
            $isThesis = (!empty($st['is_final_thesis']) || strcasecmp(trim($st['title']), 'Final Documentation Submission') === 0);
            $revisedWeek = $isThesis ? $newTotalDurationWeeks : (int)$st['week_number'];
            $revisedDueAt = $isThesis ? ($newTimeline[$newTotalDurationWeeks]['due_at_utc'] ?? $st['due_at']) : $st['due_at'];
            $changeLabel = $isThesis ? "Final Documentation Submitted (Aligned to Final Week {$newTotalDurationWeeks})" : 'Submitted Awaiting Review (Preserved)';

            $comparison[] = [
                'task_id' => (int)$st['id'],
                'title' => $st['title'],
                'deliverable' => $st['expected_deliverable'],
                'student_name' => $st['student_name'] ?? 'Unassigned',
                'state' => 'submitted',
                'original_week' => (int)$st['week_number'],
                'revised_week' => $revisedWeek,
                'original_due_at' => $st['due_at'],
                'revised_due_at' => $revisedDueAt,
                'change_type' => 'preserved_submitted',
                'change_label' => $changeLabel,
                'badge_class' => 'bg-info text-dark',
            ];

            if ($isThesis) {
                $rescheduledTaskMap[(int)$st['id']] = [
                    'new_week' => $newTotalDurationWeeks,
                    'new_due_at_utc' => $revisedDueAt,
                    'new_start_date_pkt' => $newTimeline[$newTotalDurationWeeks]['start_date_pkt'] ?? $newTimeline[1]['start_date_pkt'],
                ];
            }
        }

        // 3. Process Unfinished Tasks (Redistributed with Final Documentation pinned to final week)
        foreach ($unfinishedTasks as $idx => $ut) {
            $isThesis = (!empty($ut['is_final_thesis']) || strcasecmp(trim($ut['title']), 'Final Documentation Submission') === 0);

            if ($isThesis) {
                $assignedWeek = $newTotalDurationWeeks;
                $revisedTimeline = $newTimeline[$assignedWeek] ?? $newTimeline[count($newTimeline)];
                $revisedDueAt = $revisedTimeline['due_at_utc'];
                $isMoved = ((int)$ut['week_number'] !== $assignedWeek);
                $changeType = $isMoved ? 'rescheduled' : 'adjusted';
                $changeLabel = $isMoved ? "Final Documentation Relocated: Week {$ut['week_number']} &rarr; Week {$assignedWeek}" : "Thesis Deadline Aligned to Final Week";
                $badgeClass = 'bg-danger text-white';
            } else {
                $weight = $complexityWeights[$ut['priority'] ?? 'medium'] ?? 2;
                $maxDevWeek = ($newRemainingWeeks > 1) ? ($newTotalDurationWeeks - 1) : $newTotalDurationWeeks;
                $devSlots = range($currentWeek, $maxDevWeek);
                $numDevSlots = count($devSlots);
                $slotIndex = (int)floor(($runningWeight / max(1, $totalUnfinishedPoints)) * $numDevSlots);
                $assignedWeek = $devSlots[min($numDevSlots - 1, $slotIndex)];
                $runningWeight += $weight;

                $revisedTimeline = $newTimeline[$assignedWeek] ?? $newTimeline[count($newTimeline)];
                $revisedDueAt = $revisedTimeline['due_at_utc'];

                $isMoved = ((int)$ut['week_number'] !== $assignedWeek);
                $changeType = $isMoved ? 'rescheduled' : 'adjusted';
                $changeLabel = $isMoved ? "Rescheduled: Week {$ut['week_number']} &rarr; Week {$assignedWeek}" : "Deadline Adjusted to New Schedule";
                $badgeClass = $isMoved ? 'bg-primary text-white' : 'bg-warning text-dark';
            }

            $comparison[] = [
                'task_id' => (int)$ut['id'],
                'title' => $ut['title'],
                'deliverable' => $ut['expected_deliverable'],
                'student_name' => $ut['student_name'] ?? 'Unassigned',
                'state' => $ut['state'],
                'original_week' => (int)$ut['week_number'],
                'revised_week' => $assignedWeek,
                'original_due_at' => $ut['due_at'],
                'revised_due_at' => $revisedDueAt,
                'change_type' => $changeType,
                'change_label' => $changeLabel,
                'badge_class' => $badgeClass,
            ];

            $rescheduledTaskMap[(int)$ut['id']] = [
                'new_week' => $assignedWeek,
                'new_due_at_utc' => $revisedDueAt,
                'new_start_date_pkt' => $revisedTimeline['start_date_pkt'],
            ];
        }

        // Sort comparison by revised week
        usort($comparison, function ($a, $b) {
            return $a['revised_week'] <=> $b['revised_week'];
        });

        // Versioning: Check if an existing draft revised plan exists for this group to avoid duplicate drafts
        $existingDraft = Database::fetchOne(
            "SELECT `id`, `version_no` FROM `project_plans` 
             WHERE `group_id` = ? AND `parent_plan_id` = ? AND `status` = 'draft' LIMIT 1",
            [$groupId, $planId]
        );

        $nextVersionNo = (int)$plan['version_no'] + 1;

        Database::beginTransaction();
        try {
            if ($existingDraft) {
                $draftPlanId = (int)$existingDraft['id'];
                Database::execute(
                    "UPDATE `project_plans` 
                     SET `duration_weeks` = ?, `reschedule_reason` = ?, `is_rescheduled` = 1
                     WHERE `id` = ?",
                    [$newTotalDurationWeeks, $reason, $draftPlanId]
                );
                // Clear old planned tasks in draft
                Database::execute("DELETE FROM `project_planned_tasks` WHERE `plan_id` = ?", [$draftPlanId]);
            } else {
                Database::execute(
                    "INSERT INTO `project_plans`
                     (`group_id`, `supervisor_id`, `version_no`, `parent_plan_id`, `title`, `duration_weeks`, `start_date`, `status`, `notes`, `reschedule_reason`, `is_rescheduled`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?, 1)",
                    [
                        $groupId,
                        $supervisorId,
                        $nextVersionNo,
                        $planId,
                        $plan['title'],
                        $newTotalDurationWeeks,
                        $startDate,
                        $plan['notes'],
                        $reason
                    ]
                );
                $draftPlanId = (int)Database::lastInsertId();
            }

            // Populate project_planned_tasks for the revised draft plan
            foreach ($comparison as $compItem) {
                Database::execute(
                    "INSERT INTO `project_planned_tasks`
                     (`plan_id`, `week_number`, `title`, `description`, `expected_deliverable`, `priority`, `assigned_student_id`, `weekly_task_id`)
                     VALUES (?, ?, ?, '', ?, 'medium', NULL, ?)",
                    [
                        $draftPlanId,
                        $compItem['revised_week'],
                        $compItem['title'],
                        $compItem['deliverable'],
                        $compItem['task_id']
                    ]
                );
            }

            Database::commit();

            return [
                'success' => true,
                'draft_plan_id' => $draftPlanId,
                'version_no' => $nextVersionNo,
                'current_week' => $currentWeek,
                'new_remaining_weeks' => $newRemainingWeeks,
                'new_total_duration_weeks' => $newTotalDurationWeeks,
                'new_completion_date' => $newTimeline[$newTotalDurationWeeks]['end_date_pkt'],
                'reason' => $reason,
                'comparison' => $comparison,
                'feasibility_warning' => $feasibilityWarning,
                'completed_count' => count($completedTasks),
                'submitted_count' => count($submittedTasks),
                'rescheduled_count' => count($unfinishedTasks),
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Officially Approve and Activate Revised Project Plan.
     * Safely updates weekly_tasks without creating duplicates, stores audit history, and notifies students.
     */
    public static function approveRevisedPlan(int $revisedPlanId, int $supervisorId): array
    {
        $planDetails = self::getPlanDetails($revisedPlanId, $supervisorId);
        if (!$planDetails) {
            throw new RuntimeException("Revised plan draft not found.");
        }

        $plan = $planDetails['plan'];
        if ($plan['status'] !== 'draft' || empty($plan['is_rescheduled'])) {
            throw new RuntimeException("Only draft rescheduled plans can be activated via this workflow.");
        }

        $parentPlanId = (int)$plan['parent_plan_id'];
        $groupId = (int)$plan['group_id'];
        $timeline = $planDetails['timeline'];
        $tasks = $planDetails['tasks'];

        $parentPlan = Database::fetchOne("SELECT * FROM `project_plans` WHERE `id` = ?", [$parentPlanId]);
        if (!$parentPlan) {
            throw new RuntimeException("Previous project plan not found.");
        }

        $parentTimeline = self::calculateWeeklyTimeline($parentPlan['start_date'], (int)$parentPlan['duration_weeks']);
        $oldCompletionDate = $parentTimeline[(int)$parentPlan['duration_weeks']]['end_date_pkt'] ?? $parentPlan['start_date'];
        $newCompletionDate = $timeline[(int)$plan['duration_weeks']]['end_date_pkt'] ?? $plan['start_date'];

        $currentWeek = self::getCurrentProjectWeek($plan['start_date'], (int)$parentPlan['duration_weeks']);
        $remainingWeeks = max(1, (int)$plan['duration_weeks'] - $currentWeek + 1);

        Database::beginTransaction();
        try {
            // 1. Archive previous plan
            Database::execute("UPDATE `project_plans` SET `status` = 'archived' WHERE `id` = ?", [$parentPlanId]);

            // 2. Mark revised plan as approved
            Database::execute(
                "UPDATE `project_plans` SET `status` = 'approved', `approved_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$revisedPlanId]
            );

            $tasksRescheduledCount = 0;
            $completedPreservedCount = 0;
            $submittedPreservedCount = 0;

            // 3. Synchronize weekly_tasks safely
            foreach ($tasks as $pt) {
                $wtId = !empty($pt['weekly_task_id']) ? (int)$pt['weekly_task_id'] : null;
                if (!$wtId) continue;

                $wt = Database::fetchOne("SELECT * FROM `weekly_tasks` WHERE `id` = ?", [$wtId]);
                if (!$wt) continue;

                $weekNo = (int)$pt['week_number'];
                $weekTimeline = $timeline[$weekNo] ?? $timeline[count($timeline)];

                if ($wt['state'] === 'approved') {
                    $completedPreservedCount++;
                    // Only update plan_id pointer, preserve original week and completion date
                    Database::execute("UPDATE `weekly_tasks` SET `plan_id` = ? WHERE `id` = ?", [$revisedPlanId, $wtId]);
                } elseif ($wt['state'] === 'submitted') {
                    $submittedPreservedCount++;
                    $isThesis = (!empty($wt['is_final_thesis']) || strcasecmp(trim($wt['title']), 'Final Documentation Submission') === 0);
                    if ($isThesis) {
                        // Keep submission preserved, but update week number and due date to match new final week
                        Database::execute(
                            "UPDATE `weekly_tasks` 
                             SET `plan_id` = ?, `week_number` = ?, `week_start_date` = ?, `due_at` = ?
                             WHERE `id` = ?",
                            [$revisedPlanId, $weekNo, $weekTimeline['start_date_pkt'], $weekTimeline['due_at_utc'], $wtId]
                        );
                    } else {
                        // Preserve original submission timestamp, link to new plan
                        Database::execute("UPDATE `weekly_tasks` SET `plan_id` = ? WHERE `id` = ?", [$revisedPlanId, $wtId]);
                    }
                } else {
                    // Unfinished task (pending, in_progress, changes_requested)
                    $tasksRescheduledCount++;
                    Database::execute(
                        "UPDATE `weekly_tasks`
                         SET `plan_id` = ?, `week_number` = ?, `week_start_date` = ?, `due_at` = ?
                         WHERE `id` = ?",
                        [
                            $revisedPlanId,
                            $weekNo,
                            $weekTimeline['start_date_pkt'],
                            $weekTimeline['due_at_utc'],
                            $wtId
                        ]
                    );
                }
            }

            // 4. Record rescheduling history
            Database::execute(
                "INSERT INTO `project_rescheduling_history`
                 (`group_id`, `previous_plan_id`, `new_plan_id`, `supervisor_id`, `rescheduled_at_week`,
                  `remaining_weeks`, `old_completion_date`, `new_completion_date`, `reason`,
                  `tasks_rescheduled_count`, `completed_tasks_preserved_count`, `submitted_tasks_preserved_count`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $groupId,
                    $parentPlanId,
                    $revisedPlanId,
                    $supervisorId,
                    $currentWeek,
                    $remainingWeeks,
                    $oldCompletionDate,
                    $newCompletionDate,
                    $plan['reschedule_reason'] ?? 'Project timeline adjusted by supervisor',
                    $tasksRescheduledCount,
                    $completedPreservedCount,
                    $submittedPreservedCount
                ]
            );

            // 5. Dispatch in-app notifications to all group members
            $members = Database::fetchAll(
                "SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $supervisor = Database::fetchOne("SELECT `name` FROM `users` WHERE `id` = ?", [$supervisorId]);
            $supName = $supervisor['name'] ?? 'Supervisor';

            foreach ($members as $m) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'plan_rescheduled', 'Project Plan Rescheduled & Updated', ?)",
                    [
                        (int)$m['student_id'],
                        "Your supervisor ({$supName}) has approved a revised schedule for {$plan['group_name']}. Reason: {$plan['reschedule_reason']}. {$tasksRescheduledCount} remaining tasks were redistributed across {$remainingWeeks} remaining weeks with updated deadlines."
                    ]
                );
            }

            // 6. Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PROJECT_PLAN_RESCHEDULED', 'project_plans', ?, ?, ?)",
                [
                    $supervisorId,
                    $revisedPlanId,
                    json_encode([
                        'group_id' => $groupId,
                        'parent_plan_id' => $parentPlanId,
                        'version_no' => (int)$plan['version_no'],
                        'tasks_rescheduled' => $tasksRescheduledCount,
                        'completed_preserved' => $completedPreservedCount,
                        'new_completion_date' => $newCompletionDate
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'plan_id' => $revisedPlanId,
                'version_no' => (int)$plan['version_no'],
                'tasks_rescheduled' => $tasksRescheduledCount,
                'message' => "Project schedule revised successfully (Plan v{$plan['version_no']}). {$tasksRescheduledCount} remaining tasks were redistributed with new weekly deadlines. All student progress and completed tasks were preserved."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }
}
