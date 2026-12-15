<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DomainUploadAttach;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,txt,csv,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx,ppt,pptx,zip'],
        ]);

        $file = $payload['file'];
        $userId = (int) $request->user()->id;
        $extension = strtolower($file->getClientOriginalExtension());
        $storedName = Str::uuid()->toString() . ($extension !== '' ? '.' . $extension : '');
        $relativePath = $file->storeAs('api-uploads/' . $userId, $storedName, 'local');

        if ($relativePath === false) {
            return ApiResponse::error('File could not be stored', null, 500);
        }

        $originalName = $this->safeDownloadName($file->getClientOriginalName());
        try {
            $record = DomainUploadAttach::query()->create([
                'userid' => $userId,
                'md5filename' => md5($relativePath),
                'filedownloadname' => $originalName,
                'realfilename' => $relativePath,
                'extention' => $extension,
            ]);
        } catch (\Throwable $exception) {
            // Do not leave an unregistered private file behind if metadata persistence fails.
            Storage::disk('local')->delete($relativePath);
            report($exception);

            return ApiResponse::error('File metadata could not be saved', null, 500);
        }

        return ApiResponse::success([
            'id' => $record->id,
            'download_name' => $record->filedownloadname,
            'extension' => $record->extention,
            'size' => $file->getSize(),
        ], 'File uploaded', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $files = DomainUploadAttach::query()
            ->where('userid', (int) $request->user()->id)
            ->orderByDesc('id')
            ->paginate(min(100, max(1, $request->integer('per_page', 20))));

        $files->getCollection()->transform(fn (DomainUploadAttach $file) => [
            'id' => $file->id,
            'download_name' => $file->filedownloadname,
            'extension' => $file->extention,
        ]);

        return ApiResponse::success($files, 'Files fetched');
    }

    public function download(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $file = DomainUploadAttach::query()->find($id);
        if (!$file) {
            return ApiResponse::error('File not found', null, 404);
        }
        if ((int) $file->userid !== (int) $request->user()->id && !$request->user()->isAdmin()) {
            return ApiResponse::error('Forbidden', null, 403);
        }
        if (!Storage::disk('local')->exists($file->realfilename)) {
            return ApiResponse::error('File content not found', null, 404);
        }

        return Storage::disk('local')->download(
            $file->realfilename,
            $this->safeDownloadName((string) $file->filedownloadname)
        );
    }


    /**
     * Normalize untrusted client filenames for metadata and Content-Disposition.
     * Treat both POSIX and Windows separators as path boundaries and remove
     * control bytes before a filename reaches a response header.
     */
    private function safeDownloadName(string $name): string
    {
        $name = basename(str_replace('\\\\', '/', $name));
        $name = preg_replace('/[\\x00-\\x1F\\x7F]/', '', $name) ?? '';

        return trim($name) !== '' ? trim($name) : 'download';
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $file = DomainUploadAttach::query()->find($id);
        if (!$file) {
            return ApiResponse::error('File not found', null, 404);
        }
        if ((int) $file->userid !== (int) $request->user()->id && !$request->user()->isAdmin()) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        Storage::disk('local')->delete($file->realfilename);
        $file->delete();

        return ApiResponse::success(['id' => $id], 'File deleted');
    }
}
