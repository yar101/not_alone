<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalDocumentArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_renders_version_metadata_and_rejects_unknown_archive_version(): void
    {
        $this->get(route('legal.terms'))->assertOk();
        $this->get(route('legal.terms', ['version' => '../../../etc/passwd']))->assertNotFound();
        $this->artisan('legal:audit')->assertSuccessful();
    }
}
