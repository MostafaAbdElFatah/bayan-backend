<?php

declare(strict_types=1);

return [

    'content_status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    'version_status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    'text_direction' => [
        'rtl' => 'Right-to-Left',
        'ltr' => 'Left-to-Right',
    ],

    'version_comment_type' => [
        'general' => 'General',
        'change_request' => 'Change Request',
        'rejection' => 'Rejection',
    ],

    'category_type' => [
        'question' => 'Question',
        'answer' => 'Answer',
    ],

    'methodology_type' => [
        'descriptive' => 'Descriptive',
        'experimental' => 'Experimental',
        'analytical' => 'Analytical',
        'comparative' => 'Comparative',
        'historical' => 'Historical',
        'inductive' => 'Inductive',
        'deductive' => 'Deductive',
    ],

    'role_name' => [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'reviewer' => 'Reviewer',
        'translator' => 'Translator',
        'user' => 'User',
    ],

    'permission_name' => [
        'questions_submit' => 'Submit Questions',
        'questions_publish' => 'Publish Questions',
        'questions_moderate' => 'Moderate Questions',
        'comments_create' => 'Create Comments',
        'comments_moderate' => 'Moderate Comments',
        'answers_submit' => 'Submit Answers',
        'answers_publish' => 'Publish Answers',
        'answers_moderate' => 'Moderate Answers',
        'versions_propose' => 'Propose Versions',
        'versions_review_content' => 'Review Content Versions',
        'versions_review_translations' => 'Review Translation Versions',
        'translations_submit' => 'Submit Translations',
        'translations_review' => 'Review Translations',
        'languages_manage' => 'Manage Languages',
        'categories_manage' => 'Manage Categories',
        'tags_manage' => 'Manage Tags',
        'related_questions_manage' => 'Manage Related Questions',
        'users_manage' => 'Manage Users',
        'roles_manage' => 'Manage Roles',
    ],

    'rate_limiter_type' => [
        'public_read' => 'Public Read',
        'authenticated_write' => 'Authenticated Write',
        'auth' => 'Authentication',
    ],

];
