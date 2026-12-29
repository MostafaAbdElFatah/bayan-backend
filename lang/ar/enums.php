<?php

declare(strict_types=1);

return [

    'content_status' => [
        'pending' => 'قيد المراجعة',
        'approved' => 'معتمد',
        'rejected' => 'مرفوض',
    ],

    'version_status' => [
        'pending' => 'قيد المراجعة',
        'approved' => 'معتمد',
        'rejected' => 'مرفوض',
    ],

    'text_direction' => [
        'rtl' => 'من اليمين إلى اليسار',
        'ltr' => 'من اليسار إلى اليمين',
    ],

    'version_comment_type' => [
        'general' => 'ملاحظة عامة',
        'change_request' => 'طلب تعديل',
        'rejection' => 'سبب الرفض',
    ],

    'category_type' => [
        'question' => 'تصنيف أسئلة',
        'answer' => 'تصنيف إجابات',
    ],

    'methodology_type' => [
        'descriptive' => 'المنهج الوصفي',
        'experimental' => 'المنهج التجريبي',
        'analytical' => 'المنهج التحليلي',
        'comparative' => 'المنهج المقارن',
        'historical' => 'المنهج التاريخي',
        'inductive' => 'المنهج الاستقرائي',
        'deductive' => 'المنهج الاستنباطي',
    ],

    'role_name' => [
        'super_admin' => 'مدير أعلى',
        'admin' => 'مدير',
        'reviewer' => 'مراجع',
        'translator' => 'مترجم',
        'user' => 'مستخدم',
    ],

    'permission_name' => [
        'questions_submit' => 'إرسال الأسئلة',
        'questions_publish' => 'نشر الأسئلة',
        'questions_moderate' => 'مراجعة الأسئلة',
        'comments_create' => 'إضافة التعليقات',
        'comments_moderate' => 'مراجعة التعليقات',
        'answers_submit' => 'إرسال الإجابات',
        'answers_publish' => 'نشر الإجابات',
        'answers_moderate' => 'مراجعة الإجابات',
        'versions_propose' => 'اقتراح الإصدارات',
        'versions_review_content' => 'مراجعة إصدارات المحتوى',
        'versions_review_translations' => 'مراجعة إصدارات الترجمات',
        'translations_submit' => 'إرسال الترجمات',
        'translations_review' => 'مراجعة الترجمات',
        'languages_manage' => 'إدارة اللغات',
        'categories_manage' => 'إدارة التصنيفات',
        'tags_manage' => 'إدارة الوسوم',
        'related_questions_manage' => 'إدارة الأسئلة المرتبطة',
        'users_manage' => 'إدارة المستخدمين',
        'roles_manage' => 'إدارة الأدوار',
    ],

    'rate_limiter_type' => [
        'public_read' => 'قراءة عامة',
        'authenticated_write' => 'كتابة للمستخدمين المسجلين',
        'auth' => 'المصادقة',
    ],

];
