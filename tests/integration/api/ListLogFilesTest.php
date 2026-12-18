<?php

/*
 * This file is part of ianm/log-viewer.
 *
 * Copyright (c) 2022 IanM.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace IanM\LogViewer\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ListLogFilesTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-log-viewer');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'moderator', 'password' => '$2y$10$LO59tiT7uggl6Oe23o/O6.utnF6ipngYjvMvaxo1TciKqBttDNKim', 'email' => 'moderator@machine.local', 'is_email_confirmed' => 1, 'last_seen_at' => Carbon::now()->subSecond()],
            ],
            'group_user' => [
                ['group_id' => 4, 'user_id' => 3],
            ],
            'group_permission' => [
                ['group_id' => 4, 'permission' => 'manageLogfiles'],
            ]
        ]);

        // Delete any existing log files before starting
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        // check the folder exists, if not, create it
        if (! is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }
        $finder = new \Symfony\Component\Finder\Finder();
        $finder->files()->in($logDir);
        foreach ($finder as $file) {
            unlink($file->getRealPath());
        }
    }

    /** Encode a relative path as base64url — must match LogFileResource::getId(). */
    private function encodeId(string $relativePath): string
    {
        return rtrim(strtr(base64_encode($relativePath), '+/', '-_'), '=');
    }

    #[Test]
    public function authorized_user_can_list_logfiles()
    {
        $this->app()->getContainer()->make('log')->info('hello, testing');

        $response = $this->send(
            $this->request('GET', '/api/logs', [
                'authenticatedAs' => 3
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');
        $this->assertIsArray($json['data']);
        $this->assertEquals(1, count($data));
        $this->assertEquals('logs', Arr::get($data[0], 'type'));
    }

    #[Test]
    public function normal_user_cannot_list_logfiles()
    {
        $response = $this->send(
            $this->request('GET', '/api/logs', [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function guest_user_cannot_list_logfiles()
    {
        $response = $this->send(
            $this->request('GET', '/api/logs')
        );

        $this->assertEquals(401, $response->getStatusCode());
    }

    #[Test]
    public function authorized_user_can_get_logfile()
    {
        $this->app()->getContainer()->make('log')->info('my !!!content');

        $response = $this->send(
            $this->request('GET', '/api/logs', [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');
        // Use the base64url ID from the response, not the filename.
        $logFileId = Arr::get($data[0], 'id');

        $response = $this->send(
            $this->request('GET', "/api/logs/$logFileId", [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());
        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');

        $this->assertIsArray($json['data']);
        $this->assertEquals('logs', Arr::get($data, 'type'));
        $this->assertStringContainsString('my !!!content', $data['attributes']['content']);
    }

    #[Test]
    public function unauthorized_user_cannot_get_logfile()
    {
        $this->app()->getContainer()->make('log')->info('my !!!content');

        $response = $this->send(
            $this->request('GET', '/api/logs', [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');
        $logFileId = Arr::get($data[0], 'id');

        $response = $this->send(
            $this->request('GET', "/api/logs/$logFileId", [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function unauthorized_user_cannot_get_logfile_not_existing()
    {
        $response = $this->send(
            $this->request('GET', '/api/logs/'.$this->encodeId('idontexist.log'), [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function authorized_user_can_get_logfile_with_malformed_utf8()
    {
        // Create a log file with malformed UTF-8 characters
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $testLogFile = $logDir.'/test-malformed-utf8.log';

        // Write content with invalid UTF-8 byte sequences
        // \xFF is invalid in UTF-8, as are other sequences like \x80-\xBF without proper leading bytes
        $malformedContent = "Valid UTF-8 line\n";
        $malformedContent .= "Line with invalid UTF-8: \xFF\xFE\x80\x81\n";
        $malformedContent .= "Another valid line\n";
        $malformedContent .= "Mixed content: Hello \xC0\xAF World\n";

        file_put_contents($testLogFile, $malformedContent);

        $encodedId = $this->encodeId('test-malformed-utf8.log');
        $response = $this->send(
            $this->request('GET', "/api/logs/$encodedId", [
                'authenticatedAs' => 3,
            ])
        );

        // Should successfully return 200, not 500 with JSON encoding error
        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');

        // Verify we got the content back
        $this->assertIsArray($json['data']);
        $this->assertEquals('logs', Arr::get($data, 'type'));

        $content = $data['attributes']['content'];

        // The content should contain the valid parts
        $this->assertStringContainsString('Valid UTF-8 line', $content);
        $this->assertStringContainsString('Another valid line', $content);

        // The malformed UTF-8 sequences should be replaced with replacement characters
        // and the response should be valid JSON (which we've already verified by decoding it)
        $this->assertNotEmpty($content);

        // Clean up
        unlink($testLogFile);
    }

    #[Test]
    public function authorized_user_can_download_logfile()
    {
        $this->app()->getContainer()->make('log')->info('Download test content');

        $response = $this->send(
            $this->request('GET', '/api/logs', [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');
        $logFileId = Arr::get($data[0], 'id');
        $logFileName = Arr::get($data[0], 'attributes.fileName');

        // Test download endpoint using the base64url ID
        $response = $this->send(
            $this->request('GET', '/api/logs/download/'.$logFileId, [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('application/octet-stream', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment', $response->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString($logFileName, $response->getHeaderLine('Content-Disposition'));

        // Verify content is downloadable
        $body = $response->getBody()->getContents();
        $this->assertStringContainsString('Download test content', $body);
    }

    #[Test]
    public function unauthorized_user_cannot_download_logfile()
    {
        $this->app()->getContainer()->make('log')->info('Test content');

        $response = $this->send(
            $this->request('GET', '/api/logs', [
                'authenticatedAs' => 3,
            ])
        );

        $json = json_decode($response->getBody()->getContents(), true);
        $data = Arr::get($json, 'data');
        $logFileId = Arr::get($data[0], 'id');

        // Try to download as unauthorized user
        $response = $this->send(
            $this->request('GET', '/api/logs/download/'.$logFileId, [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
    }

    #[Test]
    public function download_nonexistent_file_returns_404()
    {
        $response = $this->send(
            $this->request('GET', '/api/logs/download/'.$this->encodeId('nonexistent.log'), [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(404, $response->getStatusCode());
    }

    #[Test]
    public function authorized_user_can_delete_logfile()
    {
        // Create a test log file
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $testLogFile = $logDir.'/test-delete.log';
        file_put_contents($testLogFile, 'This file will be deleted');

        $this->assertTrue(file_exists($testLogFile));

        $response = $this->send(
            $this->request('DELETE', '/api/logs/'.$this->encodeId('test-delete.log'), [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(204, $response->getStatusCode());
        $this->assertFalse(file_exists($testLogFile));
    }

    #[Test]
    public function unauthorized_user_cannot_delete_logfile()
    {
        // Create a test log file
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $testLogFile = $logDir.'/test-delete-unauthorized.log';
        file_put_contents($testLogFile, 'This file should not be deleted');

        // Try to delete as unauthorized user
        $response = $this->send(
            $this->request('DELETE', '/api/logs/'.$this->encodeId('test-delete-unauthorized.log'), [
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(403, $response->getStatusCode());
        $this->assertTrue(file_exists($testLogFile));

        // Clean up
        unlink($testLogFile);
    }

    #[Test]
    public function delete_nonexistent_file_returns_404()
    {
        $response = $this->send(
            $this->request('DELETE', '/api/logs/'.$this->encodeId('nonexistent.log'), [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(404, $response->getStatusCode());
    }

    #[Test]
    public function cannot_delete_file_outside_log_directory()
    {
        // Try path traversal attack via base64url-encoded traversal string
        $response = $this->send(
            $this->request('DELETE', '/api/logs/'.$this->encodeId('../../../etc/passwd'), [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(404, $response->getStatusCode());
    }

    #[Test]
    public function cannot_download_file_outside_log_directory()
    {
        // Try path traversal attack via base64url-encoded traversal string
        $response = $this->send(
            $this->request('GET', '/api/logs/download/'.$this->encodeId('../../../etc/passwd'), [
                'authenticatedAs' => 3,
            ])
        );

        $this->assertEquals(404, $response->getStatusCode());
    }

    #[Test]
    public function authorized_user_can_list_logfiles_in_subdirectory()
    {
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $subDir = $logDir.'/composer';
        if (! is_dir($subDir)) {
            mkdir($subDir, 0777, true);
        }
        file_put_contents($subDir.'/output-2024-11-16.log', 'composer log content');

        $response = $this->send(
            $this->request('GET', '/api/logs', ['authenticatedAs' => 3])
        );

        $this->assertEquals(200, $response->getStatusCode());

        $json = json_decode($response->getBody()->getContents(), true);
        $relativePaths = array_column(array_column($json['data'], 'attributes'), 'relativePath');
        $this->assertContains('composer/output-2024-11-16.log', $relativePaths);

        // Clean up
        unlink($subDir.'/output-2024-11-16.log');
        rmdir($subDir);
    }

    #[Test]
    public function authorized_user_can_view_logfile_in_subdirectory()
    {
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $subDir = $logDir.'/composer';
        if (! is_dir($subDir)) {
            mkdir($subDir, 0777, true);
        }
        file_put_contents($subDir.'/output-2024-11-16.log', 'subdirectory log content');

        $encodedId = $this->encodeId('composer/output-2024-11-16.log');
        $response = $this->send(
            $this->request('GET', "/api/logs/$encodedId", ['authenticatedAs' => 3])
        );

        $this->assertEquals(200, $response->getStatusCode());
        $json = json_decode($response->getBody()->getContents(), true);
        $this->assertStringContainsString('subdirectory log content', $json['data']['attributes']['content']);
        $this->assertEquals('composer/output-2024-11-16.log', $json['data']['attributes']['relativePath']);

        // Clean up
        unlink($subDir.'/output-2024-11-16.log');
        rmdir($subDir);
    }

    #[Test]
    public function authorized_user_can_download_logfile_in_subdirectory()
    {
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $subDir = $logDir.'/composer';
        if (! is_dir($subDir)) {
            mkdir($subDir, 0777, true);
        }
        file_put_contents($subDir.'/output-2024-11-16.log', 'subdirectory download content');

        $encodedId = $this->encodeId('composer/output-2024-11-16.log');
        $response = $this->send(
            $this->request('GET', '/api/logs/download/'.$encodedId, ['authenticatedAs' => 3])
        );

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('attachment', $response->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('output-2024-11-16.log', $response->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('subdirectory download content', $response->getBody()->getContents());

        // Clean up
        unlink($subDir.'/output-2024-11-16.log');
        rmdir($subDir);
    }

    #[Test]
    public function authorized_user_can_delete_logfile_in_subdirectory()
    {
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $logDir = $paths->storage.'/logs';
        $subDir = $logDir.'/composer';
        if (! is_dir($subDir)) {
            mkdir($subDir, 0777, true);
        }
        $testFile = $subDir.'/output-2024-11-16.log';
        file_put_contents($testFile, 'will be deleted');

        $encodedId = $this->encodeId('composer/output-2024-11-16.log');
        $response = $this->send(
            $this->request('DELETE', '/api/logs/'.$encodedId, ['authenticatedAs' => 3])
        );

        $this->assertEquals(204, $response->getStatusCode());
        $this->assertFalse(file_exists($testFile));

        // Clean up directory
        if (is_dir($subDir)) {
            rmdir($subDir);
        }
    }

    public static function nonAsciiFileNames(): array
    {
        return [
            'latin-1' => ['ünïcode-é.log'],
            'cjk' => ['日志.log'],
            'emoji' => ['emoji-🔥.log'],
        ];
    }

    private function listedId(string $relativePath): ?string
    {
        $response = $this->send(
            $this->request('GET', '/api/logs', ['authenticatedAs' => 3])
        );

        $this->assertEquals(200, $response->getStatusCode());
        $json = json_decode($response->getBody()->getContents(), true);

        foreach ($json['data'] as $item) {
            if ($item['attributes']['relativePath'] === $relativePath) {
                return $item['id'];
            }
        }

        return null;
    }

    #[Test]
    #[DataProvider('nonAsciiFileNames')]
    public function listed_id_opens_downloads_and_deletes_non_ascii_logfile(string $fileName)
    {
        $paths = $this->app()->getContainer()->make('flarum.paths');
        $subDir = $paths->storage.'/logs/composer';
        if (! is_dir($subDir)) {
            mkdir($subDir, 0777, true);
        }
        $testFile = $subDir.'/'.$fileName;
        file_put_contents($testFile, 'non-ascii log content');

        $relativePath = 'composer/'.$fileName;
        $id = $this->listedId($relativePath);

        $this->assertNotNull($id);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $id);

        $response = $this->send(
            $this->request('GET', "/api/logs/$id", ['authenticatedAs' => 3])
        );
        $this->assertEquals(200, $response->getStatusCode());
        $json = json_decode($response->getBody()->getContents(), true);
        $this->assertEquals($relativePath, $json['data']['attributes']['relativePath']);
        $this->assertStringContainsString('non-ascii log content', $json['data']['attributes']['content']);

        $response = $this->send(
            $this->request('GET', "/api/logs/download/$id", ['authenticatedAs' => 3])
        );
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertStringContainsString('non-ascii log content', $response->getBody()->getContents());

        $response = $this->send(
            $this->request('DELETE', "/api/logs/$id", ['authenticatedAs' => 3])
        );
        $this->assertEquals(204, $response->getStatusCode());
        $this->assertFileDoesNotExist($testFile);

        rmdir($subDir);
    }
}
