<?php

namespace App\Services\UserImports;

use App\DTOs\ExcelImportHeaderMapDTO;
use App\DTOs\UserImportResolutionDTO;
use App\DTOs\UserImportResultDTO;
use App\Enums\LibraryRole;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\UserImportRowFailureException;
use App\Models\User;
use App\Models\UserImport;
use App\Models\UserImportRow;
use App\Services\DatabaseExceptionService;
use App\Support\BarCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use Throwable;

class UserImportUserResolver
{
    public function __construct(
        private readonly UserImportHeaderMapper $headers,
        private readonly UserImportRowPayloadMapper $rows,
        private readonly UserImportCredentialsService $credentials,
        private readonly DatabaseExceptionService $databaseErrors,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function input(UserImportRow $row): array
    {
        return $this->normalize(
            Arr::only(
                array_replace($row->raw_payload, $row->input_overrides ?? []),
                $this->headers->fields(),
            ),
            $row->row_number,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function resolve(UserImportRow $row, array $input): UserImportResolutionDTO
    {
        $fields = $this->headers->fields();
        $payload = array_replace(array_fill_keys($fields, null), ['tags' => []], $input);
        $inputSources = [];

        foreach ($payload as $field => $value) {
            $inputSources[$field] = array_key_exists($field, $row->input_overrides ?? [])
                ? 'preview_edit' : (filled($value) ? 'excel' : 'default');
        }

        $existing = $this->findExisting($payload);
        $sources = [];

        if ($existing !== null) {
            $payload = array_replace($payload, [
                'first_name' => $existing->first_name,
                'last_name' => $existing->last_name,
                'username' => $existing->username,
                'email' => $existing->email,
                'jmbg' => $existing->jmbg,
                'address' => $existing->address,
                'city' => $existing->city,
                'post_code' => $existing->post_code,
            ]);

            foreach ([
                'first_name',
                'last_name',
                'username',
                'email',
                'jmbg',
                'address',
                'city',
                'post_code',
            ] as $field) {
                $sources[$field] = 'existing_user';
            }

            $sources['class'] = $inputSources['class'];
            $sources['tags'] = $inputSources['tags'];
        } else {
            $sources = $inputSources;
        }

        return new UserImportResolutionDTO($payload, $sources, $input, $inputSources, $existing);
    }

    public function persist(UserImport $import, UserImportResolutionDTO $resolution): UserImportResultDTO
    {
        if ($resolution->existingUser !== null) {
            $user = $resolution->existingUser;
            $barcodeSource = 'existing';

            if (! filled($user->bar_code)) {
                try {
                    $user->bar_code = BarCode::generate();
                    $user->save();
                } catch (Throwable) {
                    throw new UserImportRowFailureException(UserImportFailureEnum::BarcodeGenerationFailed);
                }

                $barcodeSource = 'generated';
            }

            return new UserImportResultDTO(
                $user,
                false,
                $this->attachMembership($user, (int) $import->library_id),
                $barcodeSource,
            );
        }

        $payload = $resolution->payload;

        try {
            $barcode = BarCode::generate();
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::BarcodeGenerationFailed);
        }

        try {
            $user = User::create([
                'name' => trim(($payload['first_name'] ?? '').' '.($payload['last_name'] ?? '')),
                'first_name' => $payload['first_name'],
                'last_name' => $payload['last_name'],
                'username' => $payload['username'],
                'email' => filled($payload['email']) ? $payload['email'] : null,
                'jmbg' => $payload['jmbg'],
                'address' => $payload['address'],
                'city' => $payload['city'],
                'post_code' => $payload['post_code'],
                'password' => $this->credentials->password(),
                'bar_code' => $barcode,
            ]);
        } catch (QueryException $exception) {
            $failure = $this->uniqueFailure($exception);

            throw new UserImportRowFailureException($failure ?? UserImportFailureEnum::UserCreationFailed);
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::UserCreationFailed);
        }

        return new UserImportResultDTO(
            $user,
            true,
            $this->attachMembership($user, (int) $import->library_id),
            'generated',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function findExisting(array $payload): ?User
    {
        $groups = [];

        if (filled($payload['email'] ?? null)) {
            $groups['email'] = User::withTrashed()
                ->whereRaw('lower(email) = ?', [Str::lower((string) $payload['email'])])
                ->get();
        }

        if (filled($payload['username'] ?? null)) {
            $groups['username'] = User::withTrashed()
                ->whereRaw('lower(username) = ?', [Str::lower((string) $payload['username'])])
                ->get();
        }

        if (filled($payload['jmbg'] ?? null)) {
            $groups['jmbg'] = User::withTrashed()
                ->where('jmbg', (string) $payload['jmbg'])
                ->get();
        }

        foreach ($groups as $group) {
            if ($group->count() > 1) {
                throw new UserImportRowFailureException(UserImportFailureEnum::AmbiguousIdentity);
            }
        }

        $users = collect();

        foreach ($groups as $group) {
            $users = $users->merge($group);
        }

        $users = $users->unique('id')->values();

        if ($users->count() > 1) {
            throw new UserImportRowFailureException(UserImportFailureEnum::IdentityConflict);
        }

        $user = $users->first();

        if ($user?->trashed()) {
            throw new UserImportRowFailureException(UserImportFailureEnum::AccountInactive);
        }

        return $user;
    }

    private function attachMembership(User $user, int $libraryId): string
    {
        try {
            $membership = $user->librariesWithTrashed()->whereKey($libraryId)->first();

            if ($membership === null) {
                $user->libraries()->attach($libraryId, ['role' => LibraryRole::User->value]);

                return 'created';
            }

            if ($membership->pivot?->trashed()) {
                $membership->pivot->restore();
                $membership->pivot->update(['role' => LibraryRole::User->value]);

                return 'restored';
            }

            return 'existing';
        } catch (Throwable) {
            throw new UserImportRowFailureException(UserImportFailureEnum::MembershipFailed);
        }
    }

    private function uniqueFailure(QueryException $exception): ?UserImportFailureEnum
    {
        if (! $this->databaseErrors->isUniqueViolation($exception)) {
            return null;
        }

        $message = $exception->errorInfo[2] ?? '';

        return match (true) {
            str_contains($message, 'users_email_unique') => UserImportFailureEnum::DuplicateEmail,
            str_contains($message, 'users_username_unique') => UserImportFailureEnum::DuplicateUsername,
            str_contains($message, 'users_bar_code_unique') => UserImportFailureEnum::BarcodeGenerationFailed,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalize(array $payload, int $rowNumber): array
    {
        $cells = [];

        foreach ($payload as $field => $value) {
            if (is_array($value)) {
                if ($field !== 'tags' || ! array_is_list($value)
                    || count(array_filter($value, is_string(...))) !== count($value)) {
                    throw new UserImportRowFailureException(UserImportFailureEnum::InvalidFieldValue, $field);
                }

                $value = implode(', ', $value);
            }

            $cells[] = Cell::fromValue($value);
        }

        $fields = array_keys($payload);
        $result = $this->rows->map(
            $cells,
            $rowNumber,
            new ExcelImportHeaderMapDTO('input', $rowNumber, $fields, array_flip($fields)),
        );

        if ($result?->failureCode !== null) {
            throw new UserImportRowFailureException($result->failureCode, $result->failureField);
        }

        return $result?->payload ?? [];
    }
}
