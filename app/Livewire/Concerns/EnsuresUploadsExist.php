<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Livewire keeps a selected file in storage/app/private/livewire-tmp until the
 * form is saved. If that temp file is gone by then (cleaned up, unwritable
 * storage, disk quota, slow/interrupted upload...) validate() throws Flysystem's
 * UnableToRetrieveMetadata and the user gets a 500 page. Call this before
 * validate() so the user is asked to pick the file again instead.
 */
trait EnsuresUploadsExist
{
    protected function ensureUploadsExist(string ...$properties): void
    {
        $messages = [];

        foreach ($properties as $property) {
            $value = $this->{$property};

            if (! $value instanceof TemporaryUploadedFile) {
                continue;
            }

            try {
                $exists = $value->exists();
            } catch (\Throwable) {
                $exists = false;
            }

            if (! $exists) {
                Log::warning('Livewire temporary upload missing before save.', [
                    'component' => static::class,
                    'property' => $property,
                    'tmp_file' => $value->getFilename(),
                ]);

                $this->reset($property);
                $messages[$property] = 'بارکردنی فایلەکە تەواو نەبوو. تکایە دووبارە فایلەکە هەڵبژێرەوە.';
            }
        }

        if ($messages) {
            throw ValidationException::withMessages($messages);
        }
    }
}
