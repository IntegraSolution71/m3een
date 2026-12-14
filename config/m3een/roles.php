<?php

/*
| Default roles, from the roles and permissions matrix in the approved
| architecture document (v0.1).
|
| Each academy permission maps to a scope:
|   all       anywhere in the academy
|   branch    only in the branches or departments the role is assigned to
|   own       only their own courses or classes
|   assigned  only courses they are assigned to
|   self      their own record
|   children  linked children only
|
| Academy roles are copied into each new academy (roles + role_permissions)
| so an academy can later customise them. Platform roles stay in code.
|
| "Publish courses: Own, if the academy allows" for teachers is not granted
| by default; the academy setting that allows it (P3) adds the grant.
*/

$teach = fn (string $scope) => [
    'courses.edit' => $scope,
    'media.upload' => $scope,
    'attendance.manage' => $scope,
    'assessments.manage' => $scope,
    'grading.manage' => $scope,
    'live.manage' => $scope,
    'announcements.manage' => $scope,
];

return [
    'academy' => [
        'owner' => [
            'name' => ['en' => 'Owner', 'ar' => 'المالك'],
            'for' => ['individual', 'institution'],
            'permissions' => [
                'settings.manage' => 'all',
                'domains.manage' => 'all',
                'subscription.manage' => 'all',
                'gateways.manage' => 'all',
                'staff.manage' => 'all',
                'branches.manage' => 'all',
                ...$teach('all'),
                'courses.publish' => 'all',
                'students.manage' => 'all',
                'guardians.manage' => 'all',
                'orders.manage' => 'all',
                'receipts.review' => 'all',
                'refunds.approve' => 'all',
                'marketing.manage' => 'all',
                'reports.view' => 'all',
                'exports.run' => 'all',
                'audit.view' => 'all',
                'support_access.approve' => 'all',
                'roles.manage' => 'all',
                'support.tickets' => 'all',
            ],
        ],

        'academy_admin' => [
            'name' => ['en' => 'Academy admin', 'ar' => 'مدير الأكاديمية'],
            'for' => ['institution'],
            'permissions' => [
                'support.tickets' => 'all',
                'settings.manage' => 'all',
                'domains.view' => 'all',
                'subscription.view' => 'all',
                'staff.manage' => 'all',
                'branches.manage' => 'all',
                ...$teach('all'),
                'courses.publish' => 'all',
                'students.manage' => 'all',
                'guardians.manage' => 'all',
                'orders.view' => 'all',
                'receipts.review' => 'all',
                'refunds.request' => 'all',
                'marketing.manage' => 'all',
                'reports.view' => 'all',
                'exports.run' => 'all',
                'audit.view' => 'all',
            ],
        ],

        'branch_manager' => [
            'name' => ['en' => 'Branch manager', 'ar' => 'مدير الفرع'],
            'for' => ['institution'],
            'permissions' => [
                'support.tickets' => 'own',
                'staff.manage' => 'branch',
                'branches.manage' => 'branch',
                ...$teach('branch'),
                'courses.publish' => 'branch',
                'students.manage' => 'branch',
                'guardians.manage' => 'branch',
                'orders.view' => 'branch',
                'receipts.review' => 'branch',
                'refunds.request' => 'branch',
                'marketing.manage' => 'branch',
                'reports.view' => 'branch',
            ],
        ],

        'teacher' => [
            'name' => ['en' => 'Teacher', 'ar' => 'المعلم'],
            'for' => ['institution'],
            'permissions' => [
                'support.tickets' => 'own',
                ...$teach('own'),
                'students.view' => 'own',
                'reports.view' => 'own',
            ],
        ],

        'teaching_assistant' => [
            'name' => ['en' => 'Teaching assistant', 'ar' => 'مساعد المعلم'],
            'for' => ['individual', 'institution'],
            'permissions' => [
                'support.tickets' => 'own',
                ...$teach('assigned'),
                'students.view' => 'assigned',
            ],
        ],

        'accountant' => [
            'name' => ['en' => 'Accountant', 'ar' => 'المحاسب'],
            'for' => ['institution'],
            'permissions' => [
                'support.tickets' => 'own',
                'subscription.view' => 'all',
                'gateways.view' => 'all',
                'students.view' => 'all',
                'orders.manage' => 'all',
                'receipts.review' => 'all',
                'refunds.approve' => 'all',
                'reports.financial' => 'all',
                'exports.financial' => 'all',
            ],
        ],

        'support_staff' => [
            'name' => ['en' => 'Support staff', 'ar' => 'موظف الدعم'],
            'for' => ['institution'],
            'permissions' => [
                'support.tickets' => 'own',
                'students.manage' => 'all',
                'guardians.manage' => 'all',
                'attendance.view' => 'all',
                'live.view' => 'all',
                'orders.view' => 'all',
                'receipts.review' => 'all',
                'refunds.request' => 'all',
                'announcements.manage' => 'all',
            ],
        ],

        'student' => [
            'name' => ['en' => 'Student', 'ar' => 'الطالب'],
            'for' => ['individual', 'institution'],
            'permissions' => [
                'students.view' => 'self',
                'attendance.view' => 'self',
                'assessments.take' => 'self',
                'results.view' => 'self',
                'live.join' => 'self',
                'orders.view' => 'self',
                'refunds.request' => 'self',
                'announcements.receive' => 'self',
                'reports.view' => 'self',
                'exports.run' => 'self',
            ],
        ],

        'parent' => [
            'name' => ['en' => 'Parent', 'ar' => 'ولي الأمر'],
            'for' => ['individual', 'institution'],
            'permissions' => [
                'students.view' => 'children',
                'guardians.request' => 'self',
                'attendance.view' => 'children',
                'results.view' => 'children',
                'orders.view' => 'self',
                'refunds.request' => 'self',
                'announcements.receive' => 'self',
                'reports.view' => 'children',
            ],
        ],
    ],

    'platform' => [
        'super_admin' => [
            'name' => ['en' => 'Super Admin', 'ar' => 'المدير العام'],
            'permissions' => [
                'platform.tenants.manage', 'platform.plans.manage', 'platform.overrides.manage',
                'platform.billing.view', 'platform.payments.monitor', 'platform.domains.manage',
                'platform.usage.view', 'platform.tickets.manage', 'platform.audit.manage',
                'platform.configure', 'platform.academy_data.access',
            ],
        ],
        'finance' => [
            'name' => ['en' => 'Finance', 'ar' => 'المالية'],
            'permissions' => [
                'platform.plans.view', 'platform.overrides.propose', 'platform.billing.manage',
                'platform.payments.monitor', 'platform.usage.view', 'platform.academy_data.access',
            ],
        ],
        'support' => [
            'name' => ['en' => 'Support', 'ar' => 'الدعم'],
            'permissions' => [
                'platform.payments.view', 'platform.domains.manage', 'platform.usage.view',
                'platform.tickets.manage', 'platform.audit.view', 'platform.academy_data.access',
            ],
        ],
    ],
];
