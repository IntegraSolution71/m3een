<?php

/*
| Permission catalog, synced into the permissions table by
| PermissionCatalogSeeder. Keys follow the roles and permissions matrix in
| the approved architecture document (v0.1). "academy" permissions are
| granted by academy roles; "platform" permissions by Bedaya staff roles.
*/

return [
    // Academy: settings, domains, billing
    'settings.manage' => ['academy', 'branding', 'Academy settings and branding', 'إعدادات الأكاديمية والهوية'],
    'domains.manage' => ['academy', 'branding', 'Manage custom domain and email identity', 'إدارة النطاق الخاص وهوية البريد'],
    'domains.view' => ['academy', 'branding', 'View custom domain and email identity', 'عرض النطاق الخاص وهوية البريد'],
    'subscription.manage' => ['academy', 'billing', 'Manage the M3een subscription and invoices', 'إدارة اشتراك مَعين والفواتير'],
    'subscription.view' => ['academy', 'billing', 'View the M3een subscription and invoices', 'عرض اشتراك مَعين والفواتير'],
    'gateways.manage' => ['academy', 'payments', 'Manage payment gateway accounts', 'إدارة حسابات بوابات الدفع'],
    'gateways.view' => ['academy', 'payments', 'View payment gateway accounts', 'عرض حسابات بوابات الدفع'],

    // Academy: people and structure
    'staff.manage' => ['academy', 'identity', 'Manage staff and role assignments', 'إدارة الموظفين وتعيين الأدوار'],
    'branches.manage' => ['academy', 'organization', 'Manage branches and departments', 'إدارة الفروع والأقسام'],
    'roles.manage' => ['academy', 'identity', 'Create roles and change what each role may do', 'إنشاء الأدوار وتعديل صلاحياتها'],
    'students.manage' => ['academy', 'students', 'Manage students and enrollments', 'إدارة الطلاب والتسجيلات'],
    'students.view' => ['academy', 'students', 'View students and enrollments', 'عرض الطلاب والتسجيلات'],
    'guardians.manage' => ['academy', 'students', 'Manage parent and child links', 'إدارة روابط أولياء الأمور'],
    'guardians.request' => ['academy', 'students', 'Request a parent and child link', 'طلب ربط ولي أمر بطالب'],

    // Academy: teaching
    'courses.edit' => ['academy', 'courses', 'Create and edit courses', 'إنشاء الدورات وتعديلها'],
    'courses.publish' => ['academy', 'courses', 'Publish courses and set prices', 'نشر الدورات وتحديد الأسعار'],
    'media.upload' => ['academy', 'courses', 'Upload video and files', 'رفع الفيديو والملفات'],
    'attendance.manage' => ['academy', 'classes', 'Manage class schedules and attendance', 'إدارة الجداول والحضور'],
    'attendance.view' => ['academy', 'classes', 'View class schedules and attendance', 'عرض الجداول والحضور'],
    'assessments.manage' => ['academy', 'assessments', 'Manage question banks and exams', 'إدارة بنوك الأسئلة والاختبارات'],
    'assessments.take' => ['academy', 'assessments', 'Take exams', 'أداء الاختبارات'],
    'grading.manage' => ['academy', 'assessments', 'Grade work and publish results', 'التصحيح ونشر النتائج'],
    'results.view' => ['academy', 'assessments', 'View results', 'عرض النتائج'],
    'live.manage' => ['academy', 'live', 'Manage live sessions', 'إدارة الحصص المباشرة'],
    'live.view' => ['academy', 'live', 'View live sessions', 'عرض الحصص المباشرة'],
    'live.join' => ['academy', 'live', 'Join live sessions when enrolled', 'حضور الحصص المباشرة عند التسجيل'],

    // Academy: money
    'orders.manage' => ['academy', 'commerce', 'Manage orders and transactions', 'إدارة الطلبات والمعاملات'],
    'orders.view' => ['academy', 'commerce', 'View orders and transactions', 'عرض الطلبات والمعاملات'],
    'receipts.review' => ['academy', 'payments', 'Review manual payment receipts', 'مراجعة إيصالات الدفع اليدوي'],
    'refunds.approve' => ['academy', 'payments', 'Approve and issue refunds', 'اعتماد المبالغ المستردة وصرفها'],
    'refunds.request' => ['academy', 'payments', 'Request a refund', 'طلب استرداد مبلغ'],

    // Academy: communication, reports, oversight
    'marketing.manage' => ['academy', 'marketing', 'Manage coupons and marketing', 'إدارة القسائم والتسويق'],
    'announcements.manage' => ['academy', 'notifications', 'Send announcements and messages', 'إرسال الإعلانات والرسائل'],
    'announcements.receive' => ['academy', 'notifications', 'Receive announcements and messages', 'استقبال الإعلانات والرسائل'],
    'reports.view' => ['academy', 'reporting', 'View reports', 'عرض التقارير'],
    'reports.financial' => ['academy', 'reporting', 'View financial reports', 'عرض التقارير المالية'],
    'exports.run' => ['academy', 'reporting', 'Export data', 'تصدير البيانات'],
    'exports.financial' => ['academy', 'reporting', 'Export financial data', 'تصدير البيانات المالية'],
    'audit.view' => ['academy', 'audit', 'View the audit log', 'عرض سجل التدقيق'],
    'support.tickets' => ['academy', 'support', 'Contact M3een support (own tickets, or all with scope all)', 'التواصل مع دعم مَعين'],
    'support_access.approve' => ['academy', 'audit', 'Approve Bedaya support access', 'الموافقة على وصول دعم مَعين'],

    // Platform (Bedaya staff)
    'platform.tenants.manage' => ['platform', 'platform', 'Create, suspend and reactivate academies', 'إنشاء الأكاديميات وتعليقها وإعادة تفعيلها'],
    'platform.plans.manage' => ['platform', 'billing', 'Manage plans, prices, add-ons and feature flags', 'إدارة الباقات والأسعار والإضافات والخصائص'],
    'platform.plans.view' => ['platform', 'billing', 'View plans, prices, add-ons and feature flags', 'عرض الباقات والأسعار والإضافات والخصائص'],
    'platform.overrides.manage' => ['platform', 'billing', 'Approve per-academy overrides and enterprise terms', 'اعتماد الاستثناءات وشروط المؤسسات'],
    'platform.overrides.propose' => ['platform', 'billing', 'Propose per-academy overrides (needs Super Admin approval)', 'اقتراح استثناءات (تحتاج موافقة المدير العام)'],
    'platform.billing.manage' => ['platform', 'billing', 'Manage Bedaya invoices, revenue and SaaS refunds', 'إدارة فواتير وإيرادات مَعين ومستردات الاشتراك'],
    'platform.billing.view' => ['platform', 'billing', 'View Bedaya invoices, revenue and SaaS refunds', 'عرض فواتير وإيرادات مَعين'],
    'platform.payments.monitor' => ['platform', 'payments', 'Monitor payments (totals only)', 'مراقبة المدفوعات (الإجماليات فقط)'],
    'platform.payments.view' => ['platform', 'payments', 'View payment monitoring (totals only)', 'عرض مراقبة المدفوعات (الإجماليات فقط)'],
    'platform.domains.manage' => ['platform', 'platform', 'Manage custom domains and certificates', 'إدارة النطاقات والشهادات'],
    'platform.usage.view' => ['platform', 'platform', 'View usage and storage monitoring', 'عرض الاستهلاك والتخزين'],
    'platform.tickets.manage' => ['platform', 'support', 'Handle support tickets', 'معالجة تذاكر الدعم'],
    'platform.audit.manage' => ['platform', 'audit', 'Audit logs and security alerts', 'سجلات التدقيق وتنبيهات الأمان'],
    'platform.audit.view' => ['platform', 'audit', 'View audit logs and security alerts', 'عرض سجلات التدقيق وتنبيهات الأمان'],
    'platform.configure' => ['platform', 'platform', 'Platform configuration', 'إعدادات المنصة'],
    'platform.academy_data.access' => ['platform', 'audit', 'Open an academy\'s data (only with an active support grant)', 'فتح بيانات أكاديمية (بتصريح دعم فعّال فقط)'],
];
