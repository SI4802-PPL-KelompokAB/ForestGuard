<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class Pbi20SynchronizationTest extends DuskTestCase
{
    public function test_ranger_can_open_sync_center_and_see_queue_controls(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.index')
                ->waitForText('Sync Center')
                ->assertSee('Pending')
                ->assertSee('Synced')
                ->assertSee('Failed')
                ->assertSee('Sinkronkan Sekarang');
        });
    }

    public function test_sync_center_is_responsive(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsCitizen()->visitRoute('sync.index');

            foreach ([[360, 800], [1280, 800]] as [$width, $height]) {
                $browser->resize($width, $height)
                    ->waitForText('Sync Center')
                    ->assertSee('Sinkronkan Sekarang');

                $overflow = $browser->script('return document.documentElement.scrollWidth > document.documentElement.clientWidth;')[0];
                $this->assertFalse($overflow, "Sync Center overflow pada lebar {$width}px");
            }
        });
    }
}
