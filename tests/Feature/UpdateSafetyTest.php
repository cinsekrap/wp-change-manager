<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The in-app updater copies the new files and then runs migrations inside the
 * same request, which is still running the previous version's classes. Loading
 * the commands for `migrate` must not depend on anything only the new version
 * has: in 2.5.0 a command's signature read a constant the old UpdateService
 * lacked, and the Error stopped the migrations from running.
 */
class UpdateSafetyTest extends TestCase
{
    public function test_command_properties_reference_no_class_constants(): void
    {
        $offenders = [];

        foreach (glob(app_path('Console/Commands/*.php')) as $file) {
            $source = file_get_contents($file);
            if (preg_match_all('/protected \$(?:signature|description|aliases|name)\s*=[^;]*::[^;]*;/s', $source, $m)) {
                $offenders[] = basename($file);
            }
        }

        $this->assertSame([], $offenders, 'These commands build a property from a class constant, which an update in progress may not have: '.implode(', ', $offenders));
    }

    public function test_every_update_step_catches_errors_not_just_exceptions(): void
    {
        $source = file_get_contents(app_path('Services/UpdateService.php'));

        $this->assertStringNotContainsString('catch (\Exception', $source);
    }
}
