<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class AdminFileUploadChunkingTest extends TestCase
{
    public function test_admin_uploader_uses_php_safe_chunks_in_both_asset_trees(): void
    {
        $source = file_get_contents(base_path('../assets/vendor/admin/js/script.js'));
        $runtime = file_get_contents(public_path('assets/vendor/admin/js/script.js'));

        $this->assertSame($source, $runtime);
        $this->assertStringContainsString('chunkSize: 1048576', $source);
        $this->assertStringNotContainsString('chunkSize: 52428800', $source);
    }

    public function test_admin_upload_controller_acknowledges_intermediate_chunks(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Admin/Scripts/FileController.php'));

        $this->assertStringContainsString("'type' => 'chunk'", $controller);
        $this->assertStringContainsString("'progress' => \$save->handler()->getPercentageDone()", $controller);
        $this->assertStringNotContainsString(
            "if (!\$save->isFinished()) {\n                    return \$this->error",
            str_replace("\r\n", "\n", $controller)
        );
    }
}
