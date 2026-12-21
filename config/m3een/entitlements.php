<?php

/*
| What a plan can limit or switch on. The values live in the database
| (plan_entitlements, add-ons, per-academy overrides) and are edited in the
| admin console; this file only names the keys.
|
| type limit:   a number; NULL in the database means unlimited.
| type feature: 1 (on) or 0 (off).
| unit:         how the number is shown (count, gb).
| period:       month when the limit resets every calendar month.
*/
return [
    'max_active_students' => ['type' => 'limit', 'unit' => 'count', 'en' => 'Active students', 'ar' => 'الطلاب النشطون'],
    'max_published_courses' => ['type' => 'limit', 'unit' => 'count', 'en' => 'Published courses', 'ar' => 'الدورات المنشورة'],
    'max_teachers' => ['type' => 'limit', 'unit' => 'count', 'en' => 'Teachers', 'ar' => 'المعلمون'],
    'max_staff' => ['type' => 'limit', 'unit' => 'count', 'en' => 'Other staff seats', 'ar' => 'مقاعد الموظفين الآخرين'],
    'storage_gb' => ['type' => 'limit', 'unit' => 'gb', 'en' => 'Storage', 'ar' => 'مساحة التخزين'],
    'bandwidth_gb' => ['type' => 'limit', 'unit' => 'gb', 'period' => 'month', 'en' => 'Streaming bandwidth per month', 'ar' => 'استهلاك البث شهريًا'],
    'live_sessions_per_month' => ['type' => 'limit', 'unit' => 'count', 'period' => 'month', 'en' => 'Live sessions per month', 'ar' => 'الحصص المباشرة شهريًا'],
    'custom_domains' => ['type' => 'limit', 'unit' => 'count', 'en' => 'Custom domains', 'ar' => 'النطاقات الخاصة'],
    'advanced_reports' => ['type' => 'feature', 'en' => 'Advanced reports and exports', 'ar' => 'التقارير المتقدمة والتصدير'],
    'marketing_tools' => ['type' => 'feature', 'en' => 'Marketing tools', 'ar' => 'أدوات التسويق'],
    'api_access' => ['type' => 'feature', 'en' => 'API access', 'ar' => 'الوصول عبر واجهة البرمجة'],
    'ai_features' => ['type' => 'feature', 'en' => 'AI features', 'ar' => 'ميزات الذكاء الاصطناعي'],
    // 1 credit = US$0.01 of AI model cost.
    'ai_credits_per_month' => ['type' => 'limit', 'unit' => 'count', 'period' => 'month', 'en' => 'AI credits per month', 'ar' => 'رصيد الذكاء الاصطناعي شهريًا'],
    'hide_powered_by' => ['type' => 'feature', 'en' => 'Hide "Powered by M3een"', 'ar' => 'إخفاء "بدعم من مَعين"'],
];
