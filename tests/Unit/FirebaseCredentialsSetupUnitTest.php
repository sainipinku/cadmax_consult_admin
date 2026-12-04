<?php

namespace Tests\Unit;

use Kreait\Laravel\Firebase\FirebaseProjectManager;
use Tests\TestCase;

class FirebaseCredentialsSetupUnitTest extends TestCase
{
    private const EXPECTED_RELATIVE_PATH = 'storage/app/private/firebase/trackmyservey-firebase-adminsdk-fbsvc-66a0167641.json';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'disabled_for_unit_test',
            'database.connections' => [],
        ]);
    }

    public function test_secure_firebase_credentials_directory_exists_outside_public(): void
    {
        $firebaseDir = storage_path('app/private/firebase');

        $this->assertDirectoryExists($firebaseDir);
        $this->assertStringStartsWith(
            str_replace('\\', '/', storage_path('app/private')),
            str_replace('\\', '/', $firebaseDir)
        );
        $this->assertFalse(str_starts_with(
            str_replace('\\', '/', $firebaseDir),
            str_replace('\\', '/', public_path())
        ));
    }

    public function test_gitignore_files_protect_firebase_service_account_json(): void
    {
        $rootGitignore = file_get_contents(base_path('.gitignore'));
        $privateGitignore = file_get_contents(storage_path('app/private/.gitignore'));
        $firebaseGitignorePath = storage_path('app/private/firebase/.gitignore');

        $this->assertIsString($rootGitignore);
        $this->assertStringContainsString('/storage/app/private/firebase/*', $rootGitignore);
        $this->assertStringContainsString('!/storage/app/private/firebase/.gitignore', $rootGitignore);
        $this->assertStringContainsString('*firebase-adminsdk*.json', $rootGitignore);

        $this->assertIsString($privateGitignore);
        $this->assertStringContainsString('!firebase/', $privateGitignore);

        $this->assertFileExists($firebaseGitignorePath);
        $firebaseGitignore = file_get_contents($firebaseGitignorePath);
        $this->assertIsString($firebaseGitignore);
        $this->assertStringContainsString('*', $firebaseGitignore);
        $this->assertStringContainsString('!.gitignore', $firebaseGitignore);
    }

    public function test_env_example_documents_relative_firebase_credentials_path(): void
    {
        $envExample = file_get_contents(base_path('.env.example'));

        $this->assertIsString($envExample);
        $this->assertStringContainsString(
            'FIREBASE_CREDENTIALS=' . self::EXPECTED_RELATIVE_PATH,
            $envExample
        );
    }

    public function test_kreait_firebase_resolves_relative_storage_credentials_path(): void
    {
        $manager = new class($this->app, $this->app['config']) extends FirebaseProjectManager
        {
            public function exposeResolveJsonCredentials(string $credentials): string
            {
                return $this->resolveJsonCredentials($credentials);
            }
        };

        $resolved = $manager->exposeResolveJsonCredentials(self::EXPECTED_RELATIVE_PATH);

        $this->assertSame(base_path(self::EXPECTED_RELATIVE_PATH), $resolved);
    }
}
