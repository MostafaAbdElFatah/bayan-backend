<?php

declare(strict_types=1);

return [

    'saved' => 'تم حفظ التغييرات بنجاح.',
    'deleted' => 'تم حذف المورد بنجاح.',
    'not_found' => 'المورد المطلوب غير موجود.',
    'conflict' => 'تعذر إتمام الطلب بسبب تعارض في الحالة الحالية.',
    'too_many_requests' => 'طلبات كثيرة جداً. يرجى المحاولة مرة أخرى لاحقاً.',
    'server_error' => 'حدث خطأ غير متوقع. يرجى المحاولة مرة أخرى لاحقاً.',

    'default_language_protected' => 'لا يمكن تعطيل اللغة الافتراضية للمنصة أو حذفها.',
    'stale_base_version' => 'الإصدار المقترح مبني على نسخة معتمدة قديمة.',
    'version_proposed' => 'تم إرسال مقترح المراجعة إلى قائمة التدقيق التحريري.',

    'notifications' => [
        'queued_subject' => 'بانتظار المراجعة: :type #:id (الإصدار :version)',
        'queued_intro' => 'مساهمة جديدة من نوع :type (الإصدار :version) مقدمة من :author بانتظار المراجعة.',
        'queued_action_prompt' => 'يرجى فتح قائمة المراجعة لفحص هذه المساهمة ومراجعتها.',
        'reviewed_subject' => 'نتيجة مراجعة المساهمة (:decision): :type #:id (الإصدار :version)',
        'reviewed_intro' => 'تمت مراجعة مساهمتك من نوع :type (الإصدار :version) بالقرار (:decision) بواسطة :reviewer.',
        'reviewer_note_typed' => 'ملاحظة المراجع (:type):',
        'reviewer_note' => 'ملاحظة المراجع:',
    ],

];
