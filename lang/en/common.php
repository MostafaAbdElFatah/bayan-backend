<?php

declare(strict_types=1);

return [

    'saved' => 'Changes saved successfully.',
    'deleted' => 'Resource deleted successfully.',
    'not_found' => 'The requested resource was not found.',
    'conflict' => 'The request could not be completed due to a state conflict.',
    'too_many_requests' => 'Too many requests. Please try again later.',
    'server_error' => 'An unexpected error occurred. Please try again later.',

    'default_language_protected' => 'The default platform language cannot be deactivated or deleted.',
    'language_in_use' => 'This language is referenced by existing content and cannot be deleted; deactivate it instead.',
    'category_has_children' => 'A category with child categories cannot be deleted until its children are reassigned or removed.',
    'language_saved' => 'Language configuration saved successfully.',
    'language_deleted' => 'Language deleted successfully.',
    'category_saved' => 'Category saved successfully.',
    'category_deleted' => 'Category deleted successfully.',
    'tag_saved' => 'Tag saved successfully.',
    'tag_deleted' => 'Tag deleted successfully.',
    'related_question_linked' => 'Related question link saved successfully.',
    'related_question_unlinked' => 'Related question link removed successfully.',
    'user_status_updated' => 'User account status updated successfully.',
    'user_authorization_updated' => 'User roles and permissions updated successfully.',
    'role_saved' => 'Custom role saved successfully.',
    'role_deleted' => 'Custom role deleted successfully.',
    'stale_base_version' => 'The proposed version is based on an outdated approved version.',
    'target_deleted' => 'The target entity for this version proposal has been deleted and can no longer be modified.',
    'version_not_pending' => 'Only pending version proposals can be approved, rejected, or merge-resolved.',
    'version_proposed' => 'Your revision proposal has been queued for editorial review.',
    'version_approved' => 'The version proposal has been approved and promoted to the live record.',
    'version_rejected' => 'The version proposal has been rejected with editorial feedback.',
    'version_merged' => 'The conflict was resolved into a new approved merged version.',
    'version_comment_added' => 'Your editorial review comment has been recorded.',

    'notifications' => [
        'queued_subject' => 'Pending review: :type #:id (v:version)',
        'queued_intro' => 'A new :type submission (v:version) by :author is waiting for review.',
        'queued_action_prompt' => 'Please open the moderation queue to inspect and review this submission.',
        'reviewed_subject' => 'Submission :decision: :type #:id (v:version)',
        'reviewed_intro' => 'Your :type submission (v:version) was :decision by :reviewer.',
        'reviewer_note_typed' => 'Reviewer note (:type):',
        'reviewer_note' => 'Reviewer note:',
    ],

];
