<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server\Files;

use Mockery\MockInterface;
use Pterodactyl\Models\Permission;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Jobs\RunFileOperationJob;
use GuzzleHttp\Exception\TransferException;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class CompressFilesTest extends ClientApiIntegrationTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // Run queued jobs inline so the operation finishes within the request.
        config()->set('queue.default', 'sync');
    }

    public function testEndpointRequiresAuthorization(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_CONTROL_CONSOLE]);

        $this->postJson($this->link($server, '/files/compress'))->assertUnauthorized();

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/compress'))
            ->assertForbidden();
    }

    public function testCompressRunsAsAnOperation(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_ARCHIVE, Permission::ACTION_FILE_READ]);

        $this->mock(DaemonFileRepository::class, function (MockInterface $mock) {
            $mock->expects('setServer->compressFiles')->with('/', ['test.txt'])->andReturn([
                'name' => 'test.tar.gz',
                'mime' => 'application/gzip',
            ]);
        });

        $this->actingAs($user)
            ->postJson($endpoint = $this->link($server, '/files/compress'), [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta', ['source_field' => 'files', 'rule' => 'required']);

        $response = $this->postJson($endpoint, ['root' => '/', 'files' => ['test.txt']])
            ->assertAccepted()
            ->assertJsonPath('object', 'file_operation')
            ->assertJsonPath('attributes.type', 'compress')
            ->assertJsonPath('attributes.status', 'completed')
            ->assertJsonPath('attributes.file.attributes.name', 'test.tar.gz');

        $this->getJson($this->link($server, '/files/operations/' . $response->json('attributes.id')))
            ->assertOk()
            ->assertJsonPath('attributes.status', 'completed')
            ->assertJsonPath('attributes.file.attributes.mimetype', 'application/gzip');
    }

    public function testCompressIsQueuedAndReportedAsRunning(): void
    {
        Queue::fake();
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_ARCHIVE, Permission::ACTION_FILE_READ]);

        $id = $this->actingAs($user)
            ->postJson($this->link($server, '/files/compress'), ['root' => '/', 'files' => ['world']])
            ->assertAccepted()
            ->assertJsonPath('attributes.status', 'running')
            ->json('attributes.id');

        Queue::assertPushed(RunFileOperationJob::class, fn (RunFileOperationJob $job) => $job->operationId === $id && $job->files === ['world']);
        $this->getJson($this->link($server, "/files/operations/$id"))->assertOk()->assertJsonPath('attributes.status', 'running');
    }

    public function testFailedOperationReportsTheError(): void
    {
        // Extracting needs the create permission (upstream rule).
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE, Permission::ACTION_FILE_READ]);

        $this->mock(DaemonFileRepository::class, function (MockInterface $mock) {
            $mock->expects('setServer->decompressFile')->andThrow(new DaemonConnectionException(new TransferException('boom')));
        });

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/decompress'), ['root' => '/', 'file' => 'world.zip'])
            ->assertAccepted()
            ->assertJsonPath('attributes.type', 'decompress')
            ->assertJsonPath('attributes.status', 'failed')
            ->assertJsonPath('attributes.error', fn ($e) => is_string($e) && $e !== '');
    }

    public function testOperationsAreScopedToTheirServer(): void
    {
        Queue::fake();
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_ARCHIVE, Permission::ACTION_FILE_READ]);
        [$other, $otherServer] = $this->generateTestAccount();

        $id = $this->actingAs($user)
            ->postJson($this->link($server, '/files/compress'), ['root' => '/', 'files' => ['a']])
            ->json('attributes.id');

        $this->actingAs($other)->getJson($this->link($otherServer, "/files/operations/$id"))->assertNotFound();
    }
}
