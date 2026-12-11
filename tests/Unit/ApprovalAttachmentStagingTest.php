<?php

namespace Tests\Unit;

use App\Http\Controllers\ApprovalController;
use App\Http\Middleware\ApprovalWorkflowMiddleware;
use App\Services\CompanyApprovalPolicyService;
use App\Services\CompanyNotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use ReflectionMethod;
use Tests\TestCase;

final class ApprovalAttachmentStagingTest extends TestCase
{
    public function test_offboarding_cleanup_removes_only_valid_staged_attachment_files(): void
    {
        $root = storage_path('app/private/approval-staging');
        if (!is_dir($root)) mkdir($root, 0700, true);
        $filename = '123e4567-e89b-12d3-a456-426614174000.enc';
        $path = $root . DIRECTORY_SEPARATOR . $filename;
        file_put_contents($path, 'encrypted-test');
        $invalid = $root . DIRECTORY_SEPARATOR . 'not-a-uuid.enc';
        file_put_contents($invalid, 'keep-me');

        try {
            $service = app(\App\Services\CompanyUserArchiveService::class);
            $cleanup = new ReflectionMethod($service, 'deleteCancelledApprovalAttachments');
            $cleanup->invoke($service, [[
                'attachments' => [
                    '__anerp_staged_file' => $filename,
                    'original_name' => 'evidence.txt',
                    'mime_type' => 'text/plain',
                    'size' => 10,
                ],
            ]]);

            self::assertFileDoesNotExist($path);
            self::assertFileExists($invalid);
        } finally {
            if (is_file($path)) @unlink($path);
            if (is_file($invalid)) @unlink($invalid);
        }
    }

    public function test_approval_attachments_are_encrypted_and_rehydrated_without_exposing_plaintext_storage(): void
    {
        $middleware = new ApprovalWorkflowMiddleware(
            app(CompanyApprovalPolicyService::class),
            app(CompanyNotificationService::class)
        );
        $stage = new ReflectionMethod($middleware, 'stageUploadedFiles');
        $stagedPaths = [];
        $temporaryPaths = [];

        try {
            [$metadata, $stagedPaths] = $stage->invoke($middleware, [
                'evidence' => UploadedFile::fake()->createWithContent('evidence.txt', 'approval evidence payload'),
            ]);

            self::assertArrayHasKey('evidence', $metadata);
            self::assertStringEndsWith('.enc', $metadata['evidence']['__anerp_staged_file']);
            self::assertSame('evidence.txt', $metadata['evidence']['original_name']);
            self::assertCount(1, $stagedPaths);
            self::assertStringNotContainsString(
                'approval evidence payload',
                (string) file_get_contents($stagedPaths[0])
            );
            self::assertSame(
                'approval evidence payload',
                Crypt::decryptString((string) file_get_contents($stagedPaths[0]))
            );

            $controller = app(ApprovalController::class);
            $restore = new ReflectionMethod($controller, 'restoreStagedFiles');
            $arguments = [$metadata, &$temporaryPaths];
            $restored = $restore->invokeArgs($controller, $arguments);

            self::assertInstanceOf(UploadedFile::class, $restored['evidence']);
            self::assertSame(
                'approval evidence payload',
                file_get_contents($restored['evidence']->getRealPath())
            );
            self::assertSame('evidence.txt', $restored['evidence']->getClientOriginalName());
        } finally {
            foreach (array_merge($stagedPaths, $temporaryPaths) as $path) {
                if (is_string($path) && is_file($path) && !is_link($path)) {
                    @unlink($path);
                }
            }
        }
    }
}
