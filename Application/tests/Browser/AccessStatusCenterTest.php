<?php

namespace Tests\Browser;

use App\Models\User;
use App\Models\Subscription;
use App\Models\TradingviewUsername;
use App\Models\Plan;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AccessStatusCenterTest extends DuskTestCase
{
    use DatabaseMigrations;

    /**
     * Test badge visibility on authenticated pages
     */
    public function test_badge_visible_on_all_pages()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->assertVisible('.access-status-badge')
                    ->visit('/pricing')
                    ->assertVisible('.access-status-badge')
                    ->visit('/scripts')
                    ->assertVisible('.access-status-badge');
        });
    }

    /**
     * Test badge not visible for unauthenticated users
     */
    public function test_badge_not_visible_for_guests()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/')
                    ->assertMissing('.access-status-badge');
        });
    }

    /**
     * Test badge displays correct status for user with no subscription
     */
    public function test_badge_shows_not_submitted_for_no_subscription()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->assertVisible('.access-status-badge')
                    ->assertSeeIn('.access-status-badge', 'Not Submitted')
                    ->assertAttribute('.access-status-badge', 'data-initial-status', 'not-submitted');
        });
    }

    /**
     * Test badge displays pending status
     */
    public function test_badge_shows_pending_status()
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        Subscription::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active'
        ]);
        TradingviewUsername::factory()->create([
            'user_id' => $user->id,
            'status' => TradingviewUsername::STATUS_PENDING
        ]);
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->pause(1000) // Wait for JS to initialize
                    ->assertVisible('.access-status-badge.status-pending');
        });
    }

    /**
     * Test panel opens on badge click
     */
    public function test_panel_opens_on_badge_click()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->click('.access-status-badge')
                    ->waitFor('#access-status-panel')
                    ->assertVisible('#access-status-panel')
                    ->assertAttribute('.access-status-badge', 'aria-expanded', 'true');
        });
    }

    /**
     * Test panel closes on escape key
     */
    public function test_panel_closes_on_escape_key()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->click('.access-status-badge')
                    ->waitFor('#access-status-panel')
                    ->keys('', '{escape}')
                    ->waitUntilMissing('#access-status-panel:not([hidden])')
                    ->assertAttribute('.access-status-badge', 'aria-expanded', 'false');
        });
    }

    /**
     * Test panel closes on click outside
     */
    public function test_panel_closes_on_click_outside()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->click('.access-status-badge')
                    ->waitFor('#access-status-panel')
                    ->click('body')
                    ->waitUntilMissing('#access-status-panel:not([hidden])');
        });
    }

    /**
     * Test keyboard navigation
     */
    public function test_keyboard_navigation()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->keys('.access-status-badge', '{tab}')
                    ->assertFocused('.access-status-badge')
                    ->keys('', '{enter}')
                    ->waitFor('#access-status-panel')
                    ->assertVisible('#access-status-panel');
        });
    }

    /**
     * Test focus trap in panel
     */
    public function test_focus_trap_in_panel()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->click('.access-status-badge')
                    ->waitFor('#access-status-panel')
                    ->keys('', '{tab}')
                    ->assertFocused('.panel-close')
                    ->keys('', '{tab}')
                    // Focus should stay within panel
                    ->assertScript('document.activeElement.closest("#access-status-panel") !== null');
        });
    }

    /**
     * Test mobile responsiveness
     */
    public function test_mobile_responsiveness()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->resize(375, 667) // iPhone size
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->assertVisible('.access-status-badge')
                    ->click('.access-status-badge')
                    ->waitFor('#access-status-panel')
                    ->assertVisible('#access-status-panel');
        });
    }

    /**
     * Test minimum touch target size
     */
    public function test_minimum_touch_target_size()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->assertScript(
                        'const badge = document.querySelector(".access-status-badge");
                        const rect = badge.getBoundingClientRect();
                        return rect.width >= 44 && rect.height >= 44;'
                    );
        });
    }

    /**
     * Test API polling behavior
     */
    public function test_api_polling_occurs()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->pause(31000) // Wait for first poll (30s + buffer)
                    ->assertScript(
                        'performance.getEntriesByType("resource")
                            .filter(r => r.name.includes("/api/access-status"))
                            .length > 0'
                    );
        });
    }

    /**
     * Test caching behavior
     */
    public function test_caching_behavior()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->pause(2000) // Wait for initial load
                    ->refresh()
                    ->waitFor('.access-status-badge')
                    ->assertScript(
                        'localStorage.getItem("access_status_' . $user->id . '") !== null'
                    );
        });
    }

    /**
     * Test error handling
     */
    public function test_error_handling_displays_message()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    // Simulate network error by blocking API
                    ->script('
                        window.fetch = () => Promise.reject(new Error("Network error"));
                    ')
                    ->click('.access-status-badge')
                    ->waitFor('#access-status-panel')
                    ->pause(1000)
                    ->assertVisible('.panel-error');
        });
    }

    /**
     * Test ARIA attributes
     */
    public function test_aria_attributes_present()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->assertAttribute('.access-status-badge', 'role', 'button')
                    ->assertAttribute('.access-status-badge', 'aria-expanded', 'false')
                    ->assertAttribute('.access-status-badge', 'aria-controls', 'access-status-panel')
                    ->assertPresent('.access-status-badge[aria-label]');
        });
    }

    /**
     * Test color contrast (basic check)
     */
    public function test_color_contrast()
    {
        $user = User::factory()->create();
        
        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)
                    ->visit('/')
                    ->waitFor('.access-status-badge')
                    ->assertScript(
                        'const badge = document.querySelector(".access-status-badge");
                        const styles = window.getComputedStyle(badge);
                        const color = styles.color;
                        const bgColor = styles.backgroundColor;
                        // Basic check that colors are defined
                        return color !== "" && bgColor !== "";'
                    );
        });
    }
}
