<?php

namespace App\Enums;

use App\Enums\Traits\EnumToArray;
use Override;

enum UserImportFailureEnum: string
{
    use EnumToArray;

    case MissingFirstName = 'missing_first_name';
    case MissingLastName = 'missing_last_name';
    case MissingUsername = 'missing_username';
    case InvalidEmail = 'invalid_email';
    case InvalidUsername = 'invalid_username';
    case InvalidJmbg = 'invalid_jmbg';
    case DuplicateEmail = 'duplicate_email';
    case DuplicateUsername = 'duplicate_username';
    case DuplicateJmbg = 'duplicate_jmbg';
    case AccountInactive = 'account_inactive';
    case AmbiguousIdentity = 'ambiguous_identity';
    case IdentityConflict = 'identity_conflict';
    case InvalidClassGrade = 'invalid_class_grade';
    case MissingSchoolYear = 'missing_school_year';
    case MissingActor = 'missing_actor';
    case ClassInactive = 'class_inactive';
    case UserCreationFailed = 'user_creation_failed';
    case MembershipFailed = 'membership_failed';
    case BarcodeGenerationFailed = 'barcode_generation_failed';
    case ClassCreationFailed = 'class_creation_failed';
    case ClassEnrollmentFailed = 'class_enrollment_failed';
    case TagCreationFailed = 'tag_creation_failed';
    case InvalidFieldValue = 'invalid_field_value';
    case FileUnreadable = 'file_unreadable';
    case MissingColumns = 'missing_columns';
    case DuplicateHeaders = 'duplicate_headers';
    case NoRows = 'no_rows';
    case TooManyRows = 'too_many_rows';
    case JobFailed = 'job_failed';
    case UnexpectedError = 'unexpected_error';

    #[Override]
    public function getLabel(): string
    {
        return match ($this) {
            self::MissingFirstName => __('user_imports.failures.missing_first_name'),
            self::MissingLastName => __('user_imports.failures.missing_last_name'),
            self::MissingUsername => __('user_imports.failures.missing_username'),
            self::InvalidEmail => __('user_imports.failures.invalid_email'),
            self::InvalidUsername => __('user_imports.failures.invalid_username'),
            self::InvalidJmbg => __('user_imports.failures.invalid_jmbg'),
            self::DuplicateEmail => __('user_imports.failures.duplicate_email'),
            self::DuplicateUsername => __('user_imports.failures.duplicate_username'),
            self::DuplicateJmbg => __('user_imports.failures.duplicate_jmbg'),
            self::AccountInactive => __('user_imports.failures.account_inactive'),
            self::AmbiguousIdentity => __('user_imports.failures.ambiguous_identity'),
            self::IdentityConflict => __('user_imports.failures.identity_conflict'),
            self::InvalidClassGrade => __('user_imports.failures.invalid_class_grade'),
            self::MissingSchoolYear => __('user_imports.failures.missing_school_year'),
            self::MissingActor => __('user_imports.failures.missing_actor'),
            self::ClassInactive => __('user_imports.failures.class_inactive'),
            self::UserCreationFailed => __('user_imports.failures.user_creation_failed'),
            self::MembershipFailed => __('user_imports.failures.membership_failed'),
            self::BarcodeGenerationFailed => __('user_imports.failures.barcode_generation_failed'),
            self::ClassCreationFailed => __('user_imports.failures.class_creation_failed'),
            self::ClassEnrollmentFailed => __('user_imports.failures.class_enrollment_failed'),
            self::TagCreationFailed => __('user_imports.failures.tag_creation_failed'),
            self::InvalidFieldValue => __('user_imports.failures.invalid_field_value'),
            self::FileUnreadable => __('user_imports.failures.file_unreadable'),
            self::MissingColumns => __('user_imports.failures.missing_columns'),
            self::DuplicateHeaders => __('user_imports.failures.duplicate_headers'),
            self::NoRows => __('user_imports.failures.no_rows'),
            self::TooManyRows => __('user_imports.failures.too_many_rows'),
            self::JobFailed => __('user_imports.failures.job_failed'),
            self::UnexpectedError => __('user_imports.failures.unexpected_error'),
        };
    }
}
