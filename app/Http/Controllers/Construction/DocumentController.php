<?php

namespace App\Http\Controllers\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\ConstructionDocument;
use App\Models\Member;
use App\Models\ProjectTeamMember;
use App\Services\Construction\ConstructionAuthorizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    use ResolvesConstructionActor;

    /**
     * View Construction Document
     *
     * Streams an authenticated inline preview of a project document or attachment.
     *
     * @tags Documents & Files
     * @param ConstructionDocument $document
     * @param Request $request
     * @return BinaryFileResponse
     */
    public function view(ConstructionDocument $document, Request $request): BinaryFileResponse
    {
        $this->ensureDocumentAccess($document, $request);

        $fullPath = $this->resolveDocumentPath($document);
        $mime = $document->mime_type ?: 'application/octet-stream';
        $filename = $this->sanitizeFilename($document->original_name ?: $document->file_name ?: 'document');

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    /**
     * Download Construction Document
     *
     * Downloads an authenticated copy of a project document with original filename.
     *
     * @tags Documents & Files
     * @param ConstructionDocument $document
     * @param Request $request
     * @return StreamedResponse
     */
    public function download(ConstructionDocument $document, Request $request): StreamedResponse
    {
        $this->ensureDocumentAccess($document, $request);

        $disk = $document->disk ?: 'public';
        abort_unless(Storage::disk($disk)->exists($document->path), 404, 'Document not found.');

        $filename = $this->sanitizeFilename($document->original_name ?: $document->file_name ?: 'document');

        return Storage::disk($disk)->download($document->path, $filename);
    }

    private function ensureDocumentAccess(ConstructionDocument $document, Request $request): void
    {
        $authz = app(ConstructionAuthorizationService::class);
        $superAdmin = Auth::guard('superadmin')->user();
        if ($superAdmin) {
            if (!$authz->isProjectOwner($superAdmin) && $document->company_id && $superAdmin->company_id) {
                abort_unless((int) $superAdmin->company_id === (int) $document->company_id, 403, 'Unauthorized.');
            }
            return;
        }

        $actor = $request->user() ?: $this->constructionActor();
        abort_unless($actor, 403, 'Unauthorized.');

        abort_unless($document->project_id, 403, 'Document is not linked to a project.');

        if ($actor instanceof Member) {
            $actorCompanyId = $authz->resolveCompanyId($actor);
            if ($document->company_id && $actorCompanyId && (int) $document->company_id !== $actorCompanyId) {
                abort(403, 'Unauthorized.');
            }

            if (
                $authz->isProjectOwner($actor)
                || $actor->isAdmin()
                || $authz->hasAnyPermission($actor, [
                    'document.view',
                    'drawing_approval.view',
                    'drafting.view',
                    'project.view',
                ], (int) $document->project_id)
            ) {
                return;
            }

            $hasProjectAccess = ProjectTeamMember::query()
                ->where('project_id', $document->project_id)
                ->where('member_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

            abort_unless($hasProjectAccess, 403, 'You are not assigned to this project.');
            return;
        }

        abort(403, 'Unauthorized.');
    }

    private function resolveDocumentPath(ConstructionDocument $document): string
    {
        $disk = $document->disk ?: 'public';
        abort_unless(Storage::disk($disk)->exists($document->path), 404, 'Document not found.');

        return Storage::disk($disk)->path($document->path);
    }

    private function sanitizeFilename(string $filename): string
    {
        return str_replace(['"', "\n", "\r"], '', $filename);
    }
}

