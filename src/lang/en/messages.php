<?php

declare(strict_types=1);

return [
    'auth' => [
        'activation_required' => 'Account is not activated. Enter the one-time code.',
        'account_blocked' => 'Account is blocked.',
        'password_change_required' => 'You must change your password.',
        'invalid_credentials' => 'Invalid IIN or password.',
        'user_not_found' => 'User not found.',
        'invalid_activation_code' => 'The code is invalid or has expired.',
        'invalid_invitation' => 'The link is invalid or has expired.',
        'already_activated' => 'The account is already activated.',
        'invalid_current_password' => 'The current password is incorrect.',
        'password_changed' => 'Password changed.',
        'logout' => 'Logged out.',
        'role_not_assigned' => 'This role is not assigned to the user.',
    ],
    'common' => [
        'file_missing' => 'No file received.',
        'file_save_failed' => 'Failed to save the file.',
        'invalid_iin' => 'IIN must contain 12 digits.',
    ],
    'validation' => [
        'file' => [
            'too_large' => 'The file is larger than 10 MB.',
        ],
        'import' => [
            'file_required' => 'Choose a file.',
            'file_extensions' => 'Only xls, xlsx and csv are supported.',
        ],
        'order' => [
            'period_invalid' => 'Invalid practice period.',
            'period_reversed' => 'The period end date is before its start date.',
            'document_extensions' => 'Order document: pdf, doc or docx.',
        ],
        'submission' => [
            'until_required' => 'Enter a date.',
            'until_past' => 'The date cannot be in the past.',
            'too_long' => 'Extension cannot be longer than 30 days.',
        ],
        'return' => [
            'comment_required' => 'Describe what needs to be fixed.',
            'comment_min' => 'Comment: at least 5 characters.',
            'until_required' => 'Enter a return deadline.',
            'until_past' => 'The deadline cannot be in the past.',
            'too_long' => 'The deadline cannot be longer than 30 days.',
        ],
        'reviewer' => [
            'not_allowed' => 'This user cannot be a reviewer.',
        ],
        'assignment' => [
            'tutor_role' => 'The tutor must have the teacher role.',
        ],
        'role' => [
            'name_reserved' => 'This name is already used by a system role.',
            'name_format' => 'Name: letters, digits, space, hyphen or underscore.',
            'name_taken' => 'A role with this name already exists.',
            'matrix_required' => 'The matrix was not provided.',
            'permission_unknown' => 'Unknown permission.',
        ],
        'user' => [
            'iin_taken' => 'A user with this IIN already exists.',
            'email_taken' => 'This email is already taken.',
        ],
        'password' => [
            'identity' => 'The password must not match the IIN, email or full name.',
            'weak' => 'The password is too weak. Choose another one.',
        ],
    ],
    'roles' => [
        'system_rename_forbidden' => 'A system role cannot be renamed: its name is used in the code.',
        'system_delete_forbidden' => 'A system role cannot be deleted.',
        'in_use' => 'This role has users. Assign another role to them first.',
        'self_lockout' => 'You cannot remove your own permission to manage roles.',
        'unknown' => 'Role not found: :name',
        'no_manager' => 'No user with permission to manage roles would remain.',
        'matrix_saved' => 'Permission matrix saved.',
        'permission_forbidden' => 'Permission :permission is not allowed for role :role.',
        'role_family_mixed' => 'Administrator, student, external reviewer and staff roles cannot be mixed.',
        'role_position_conflict' => 'A staff user may hold only one position: dean, department head, department staff or a custom role.',
        'role_last_required' => 'The user must keep at least one role.',
        'admin_immutable' => 'Administrator permissions are fixed and cannot be changed in the matrix.',
    ],
    'users' => [
        'active_practices' => 'The student has unfinished practices. Confirm the role change.',
        'already_blocked' => 'The user is already blocked.',
        'not_blocked' => 'The user is not blocked.',
        'invitation_used' => 'The code has already been used.',
    ],
    'reference' => [
        'faculty_in_use' => 'Cannot delete the faculty: delete or move its departments first.',
        'faculty_has_users' => 'Cannot delete the faculty: users are linked to it.',
        'department_in_use' => 'Cannot delete the department: delete or move its programs first.',
        'department_has_users' => 'Cannot delete the department: users are linked to it.',
        'program_in_use' => 'Cannot delete the program: delete or move its groups first.',
        'group_in_use' => 'Cannot delete the group: it has users.',
        'institution_in_use' => 'The institution is used in assignments.',
    ],
    'orders' => [
        'overlaps_confirmation' => 'There are date overlaps in other institutions. Confirm creation.',
        'dates_locked_after_submission' => 'After the first submission only an administrator may change the dates.',
        'in_use' => 'The order has assignments. Delete them first.',
    ],
    'assignments' => [
        'student_not_active' => 'The user is not an active student.',
        'duplicate' => 'The student is already assigned under this order.',
        'tutor_not_teacher' => 'The user is not a teacher.',
        'tutor_change_locked' => 'The tutor cannot be changed after the first submission or grade.',
    ],
    'diaries' => [
        'duplicate' => 'A diary for this assignment already exists.',
        'published_dates_locked' => 'Dates cannot be changed after the final grade is published.',
        'shorten_blocked' => 'The period cannot be shortened: submitted weeks lie beyond it.',
    ],
    'weeks' => [
        'check_draft_only' => 'Only a submitted week can be checked.',
        'return_state' => 'Only a submitted or checked week can be returned.',
        'already_submitted' => 'The week has already been submitted.',
        'report_required' => 'Attach a report before submitting the week.',
        'file_type' => 'File type is not allowed.',
    ],
    'reviewer' => [
        'tutor' => 'Supervisor',
        'external' => 'External reviewer',
    ],
    'grades' => [
        'reviewer_duplicate' => 'The user is already a reviewer.',
        'tutor_removal_forbidden' => 'The tutor cannot be removed from the diary. Change the assignment tutor instead.',
        'not_published' => 'The final grade has not been published yet.',
        'published_locked' => 'The final grade is published: reviewers and grades are locked.',
        'blocker' => [
            'published' => 'The final grade is already published.',
            'practice_not_ended' => 'The practice has not ended yet.',
            'weeks_unchecked' => 'Not all weeks are checked.',
            'no_reviewers' => 'There are no reviewers.',
        ],
        'grades_missing' => 'Not all reviewers have given a grade.',
        'average_failed' => 'Failed to calculate the final grade.',
        'self_invite' => 'You cannot add yourself as a reviewer.',
        'own_email' => 'You cannot use your own email address.',
        'external_role_invalid' => 'This user cannot be an external reviewer.',
    ],
    'invitations' => [
        'email_failed' => 'Failed to send the email. Check the address or ask staff for a code.',
    ],
    'imports' => [
        'missing_columns' => 'The file is missing required columns: :columns.',
        'already_committed' => 'This import has already been applied.',
        'iin_duplicate' => 'IIN is duplicated in the file (line :line).',
        'field_required' => ':field is required.',
        'email_invalid' => 'Invalid email.',
        'lookup_not_found' => ':field «:value» was not found in the reference data.',
        'sheet_empty' => 'The file is empty: no header row found.',
        'field' => [
            'iin' => 'IIN',
            'last_name' => 'Last name',
            'first_name' => 'First name',
        ],
        'lookup' => [
            'faculty' => 'Faculty',
            'department' => 'Department',
            'group' => 'Group',
        ],
    ],
];
