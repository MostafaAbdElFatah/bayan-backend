<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum PermissionName: string
{
    use HasLocalizedEnum;

    case QuestionsSubmit = 'questions.submit';
    case QuestionsPublish = 'questions.publish';
    case QuestionsModerate = 'questions.moderate';

    case CommentsCreate = 'comments.create';
    case CommentsModerate = 'comments.moderate';

    case AnswersSubmit = 'answers.submit';
    case AnswersPublish = 'answers.publish';
    case AnswersModerate = 'answers.moderate';

    case VersionsPropose = 'versions.propose';
    case VersionsReviewContent = 'versions.review.content';
    case VersionsReviewTranslations = 'versions.review.translations';

    case TranslationsSubmit = 'translations.submit';
    case TranslationsReview = 'translations.review';

    case LanguagesManage = 'languages.manage';
    case CategoriesManage = 'categories.manage';
    case TagsManage = 'tags.manage';
    case RelatedQuestionsManage = 'related-questions.manage';
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
}
