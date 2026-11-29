<?php

namespace App\Services\UserImports;

use Illuminate\Support\Str;

/**
 * Generiše pristupne podatke za korisnike koji se uvoze.
 *
 * Lozinka se koristi samo u trenutku kreiranja naloga i ne čuva se u
 * import redu. Administrator je kasnije može resetovati ili poslati novu.
 * Email se ne generiše; ako nije unet, nalog ostaje bez email-a dok ga
 * administrator ne dopuni.
 */
final class UserImportCredentialsService
{
    public function password(): string
    {
        return Str::password(max(12, (int) config('user_imports.password_length', 32)));
    }
}
