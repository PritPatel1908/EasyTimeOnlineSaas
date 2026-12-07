<?php

namespace App\Http\Controllers;

use App\Support\CsvImportTemplate;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /**
     * Load all rows for the browser table while preserving paginator APIs used by views.
     */
    protected function paginateClientSide(EloquentBuilder|QueryBuilder $query): LengthAwarePaginator
    {
        $items = $query->get();
        $total = $items->count();

        return new LengthAwarePaginator($items, $total, max(1, $total), 1);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function cloneForCreate(Request $request, string $modelClass): ?Model
    {
        if (! $request->query->has('clone')) {
            return null;
        }

        $sourceId = $request->validate([
            'clone' => ['required', 'integer', 'min:1'],
        ])['clone'];

        return $modelClass::query()->findOrFail($sourceId);
    }

    protected function validateImportCsv(UploadedFile $file, array $expectedColumns, string $expectedFilename): void
    {
        if ($file->getClientOriginalName() !== $expectedFilename) {
            throw ValidationException::withMessages([
                'file' => ['Select the original ' . $expectedFilename . ' template for this module.'],
            ]);
        }

        $errors = CsvImportTemplate::validateHeaders($file->getRealPath(), $expectedColumns);

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'file' => ['The selected CSV file does not match the required import template. Use the correct module CSV template with columns: ' . implode(', ', $expectedColumns) . '.'],
            ]);
        }
    }
}
