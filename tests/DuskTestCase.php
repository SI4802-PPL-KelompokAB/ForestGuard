<?php

namespace Tests;

use App\Models\CaseStatus;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\DriverCommand;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\Remote\WebDriverCommand;
use Facebook\WebDriver\Remote\WebDriverResponse;
use Facebook\WebDriver\WebDriverCommandExecutor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;

abstract class DuskTestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureSeededDatabase();
    }

    /**
     * Leave script-driven pages before database migration callbacks run.
     * The health request drains earlier requests on the single-worker test server.
     */
    protected function tearDown(): void
    {
        try {
            foreach (static::$browsers as $browser) {
                $browser->blank();
            }

            if (count(static::$browsers) > 0) {
                Http::timeout(15)->get($this->baseUrl().'/up')->throw();
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            static::startChromeDriver(['--port=9515']);
        }

        Browser::$waitSeconds = 15;

        Browser::macro('loginAsAdmin', function () {
            /** @var Browser $this */
            $this->logout();
            $this->driver->manage()->deleteAllCookies();

            return $this->visit('/login')
                ->waitFor('input#email')
                ->type('email', 'admin@forestguard.test')
                ->type('password', UserSeeder::DEV_PASSWORD)
                ->press('Masuk')
                ->waitForRoute('admin.dashboard');
        });

        Browser::macro('loginAsRanger', function () {
            /** @var Browser $this */
            $this->logout();
            $this->driver->manage()->deleteAllCookies();

            return $this->visit('/login')
                ->waitFor('input#email')
                ->type('email', 'ranger1@forestguard.test')
                ->type('password', UserSeeder::DEV_PASSWORD)
                ->press('Masuk')
                ->waitForRoute('ranger.home');
        });

        Browser::macro('loginAsCitizen', function () {
            /** @var Browser $this */
            $this->logout();
            $this->driver->manage()->deleteAllCookies();

            return $this->visit('/login')
                ->waitFor('input#email')
                ->type('email', 'citizen1@forestguard.test')
                ->type('password', UserSeeder::DEV_PASSWORD)
                ->press('Masuk')
                ->waitForRoute('citizen.home');
        });

        Browser::macro('slow', function (?int $ms = null) {
            /** @var Browser $this */
            $enabled = env('DUSK_SLOW_MODE') ?? $_ENV['DUSK_SLOW_MODE'] ?? $_SERVER['DUSK_SLOW_MODE'] ?? false;
            if ($enabled === 'true' || $enabled === true || $enabled === '1' || $enabled === 1) {
                $delay = $ms ?? (int) (env('DUSK_SLOW_MS') ?? $_ENV['DUSK_SLOW_MS'] ?? $_SERVER['DUSK_SLOW_MS'] ?? 1000);
                $this->pause($delay);
            }

            return $this;
        });
    }

    public function slow(Browser $browser, ?int $ms = null): Browser
    {
        return $browser->slow($ms);
    }

    public function loginAsAdmin(Browser $browser): Browser
    {
        return $browser->loginAsAdmin();
    }

    public function loginAsRanger(Browser $browser): Browser
    {
        return $browser->loginAsRanger();
    }

    public function loginAsCitizen(Browser $browser): Browser
    {
        return $browser->loginAsCitizen();
    }

    /**
     * Override default DatabaseMigrations handling to prevent rollback from dropping tables
     * during Dusk test suites running against a shared web server and persistent database.
     *
     * @return void
     */
    public function runDatabaseMigrations()
    {
        $this->artisan('migrate');
    }

    /**
     * Ensure tables and baseline seed data exist without dropping or resetting existing data.
     * Safe for persistent databases (Supabase) and recovers CI state if prior tests rolled back.
     */
    protected function ensureSeededDatabase(): void
    {
        if (! Schema::hasTable('users')) {
            $this->artisan('migrate', ['--force' => true]);
        }

        $hasBaselineUsers = User::where('email', 'admin@forestguard.test')->exists();
        $hasStatuses = CaseStatus::where('name', 'Verified')->exists();

        if (! $hasBaselineUsers || ! $hasStatuses) {
            $this->seed([
                RoleSeeder::class,
                CaseStatusSeeder::class,
                IncidentTypeSeeder::class,
                RiskLevelSeeder::class,
                ForestAreaSeeder::class,
                UserSeeder::class,
            ]);
        }
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        $driver = RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );

        if (filter_var(env('DUSK_SLOW_MODE', false), FILTER_VALIDATE_BOOLEAN)) {
            $delayMilliseconds = max(0, min(10000, (int) env('DUSK_SLOW_MS', 5000)));

            $driver->setCommandExecutor(new class($driver->getCommandExecutor(), $delayMilliseconds) implements WebDriverCommandExecutor
            {
                public function __construct(
                    private WebDriverCommandExecutor $executor,
                    private int $delayMilliseconds,
                ) {}

                public function execute(WebDriverCommand $command): WebDriverResponse
                {
                    if (in_array($command->getName(), [
                        DriverCommand::GET,
                        DriverCommand::CLICK_ELEMENT,
                        DriverCommand::SEND_KEYS_TO_ELEMENT,
                        DriverCommand::SEND_KEYS_TO_ACTIVE_ELEMENT,
                        DriverCommand::SUBMIT_ELEMENT,
                        DriverCommand::CLICK,
                        DriverCommand::DOUBLE_CLICK,
                        DriverCommand::ACTIONS,
                    ], true)) {
                        usleep($this->delayMilliseconds * 1000);
                    }

                    return $this->executor->execute($command);
                }
            });
        }

        return $driver;
    }
}
