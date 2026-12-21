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
use Laravel\Dusk\Chrome\ChromeProcess;
use Laravel\Dusk\TestCase as BaseTestCase;
use Symfony\Component\Process\Process;

abstract class DuskTestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Seeding handled by TestIncidentSeeder, no need to check here
        // $this->ensureSeededDatabase();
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
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        static::prepare();
    }

    public static function prepare(): void
    {
        if (! static::runningInSail() && (! static::$chromeProcess || ! static::$chromeProcess->isRunning())) {
            static::startChromeDriver(['--port=9515']);
        }

        Browser::$waitSeconds = 15;
        Browser::$supportsRemoteLogs = [];

        static::registerLoginMacro('loginAsAdmin', 'admin@forestguard.test', 'admin.dashboard');
        static::registerLoginMacro('loginAsRanger', 'ranger1@forestguard.test', 'ranger.home');
        static::registerLoginMacro('loginAsCitizen', 'citizen1@forestguard.test', 'citizen.home');
        static::registerSlowMacro();
        static::registerVisualMacros();
    }

    private static function registerLoginMacro(string $macroName, string $email, string $targetRoute): void
    {
        Browser::macro($macroName, function () use ($email, $targetRoute) {
            /** @var Browser $this */
            $this->logout();
            $this->driver->manage()->deleteAllCookies();

            return $this->visit('/login')
                ->waitFor('input#email')
                ->type('email', $email)
                ->type('password', UserSeeder::DEV_PASSWORD)
                ->press('Masuk')
                ->waitForRoute($targetRoute);
        });
    }

    private static function registerSlowMacro(): void
    {
        Browser::macro('slow', function (?int $ms = null) {
            /** @var Browser $this */
            $enabled = env('DUSK_SLOW_MODE') ?? $_ENV['DUSK_SLOW_MODE'] ?? $_SERVER['DUSK_SLOW_MODE'] ?? true;
            if ($enabled === 'true' || $enabled === true || $enabled === '1' || $enabled === 1) {
                $delay = $ms ?? (int) (env('DUSK_SLOW_MS') ?? $_ENV['DUSK_SLOW_MS'] ?? $_SERVER['DUSK_SLOW_MS'] ?? 2000);
                $this->pause($delay);
            }

            return $this;
        });
    }

    private static function registerVisualMacros(): void
    {
        static::registerStepNoticeMacro();
        static::registerHighlightMacro();
    }

    private static function registerStepNoticeMacro(): void
    {
        $bannerHtml = self::getBannerElementScript();
        
        Browser::macro('stepNotice', function (string $text, ?int $ms = 2500) use ($bannerHtml) {
            /** @var Browser $this */
            $escaped = json_encode($text);
            $this->script("{$bannerHtml}
                banner.innerHTML = '<span style=\"width:10px;height:10px;background:#22c55e;border-radius:50%;display:inline-block;box-shadow:0 0 10px #22c55e;\"></span> ' + {$escaped};
            ");
            $this->pause($ms);

            return $this;
        });
    }

    private static function registerHighlightMacro(): void
    {
        Browser::macro('highlight', function (string $selector, ?int $ms = 1500) {
            /** @var Browser $this */
            $escaped = json_encode($selector);
            $this->script("
                const el = document.querySelector({$escaped});
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    const originalOutline = el.style.outline;
                    const originalBoxShadow = el.style.boxShadow;
                    el.style.outline = '4px solid #10b981';
                    el.style.boxShadow = '0 0 25px rgba(16, 185, 129, 0.7)';
                    el.style.transition = 'all 0.4s ease';
                    setTimeout(() => {
                        el.style.outline = originalOutline;
                        el.style.boxShadow = originalBoxShadow;
                    }, {$ms});
                }
            ");
            $this->pause($ms);

            return $this;
        });
    }

    private static function getBannerElementScript(): string
    {
        return "
            let banner = document.getElementById('dusk-step-banner');
            if (!banner) {
                banner = document.createElement('div');
                banner.id = 'dusk-step-banner';
                banner.style.position = 'fixed';
                banner.style.bottom = '28px';
                banner.style.left = '50%';
                banner.style.transform = 'translateX(-50%)';
                banner.style.backgroundColor = '#0f172a';
                banner.style.color = '#38bdf8';
                banner.style.padding = '12px 24px';
                banner.style.borderRadius = '9999px';
                banner.style.boxShadow = '0 10px 30px rgba(0,0,0,0.6)';
                banner.style.fontFamily = 'system-ui, -apple-system, sans-serif';
                banner.style.fontSize = '14px';
                banner.style.fontWeight = '600';
                banner.style.zIndex = '9999999';
                banner.style.border = '2px solid #0284c7';
                banner.style.display = 'flex';
                banner.style.alignItems = 'center';
                banner.style.gap = '10px';
                banner.style.transition = 'all 0.3s ease';
                document.body.appendChild(banner);
            }
        ";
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
        // Explicitly use the testing connection
        $connection = config('database.default');
        
        if (! Schema::connection($connection)->hasTable('users')) {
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
     * Build the process to run the Chromedriver without process timeout.
     *
     * @return Process
     */
    protected static function buildChromeProcess(array $arguments = [])
    {
        $process = (new ChromeProcess(static::$chromeDriver))->toProcess($arguments);
        $process->setTimeout(null);
        $process->setIdleTimeout(null);

        return $process;
    }

    /**
     * Determine whether the browser window should start maximized.
     */
    protected function shouldStartMaximized(): bool
    {
        return $this->hasHeadlessDisabled();
    }

    /**
     * Disable headless mode when DUSK_HEADLESS_DISABLED=true so CI stays headless.
     */
    protected function hasHeadlessDisabled(): bool
    {
        return filter_var(env('DUSK_HEADLESS_DISABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = $this->buildChromeOptions();
        $capabilities = $this->buildCapabilities($options);
        $driver = $this->createDriverInstance($capabilities);

        if (filter_var(env('DUSK_SLOW_MODE', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->enableSlowModeExecutor($driver);
        }

        return $driver;
    }

    private function buildChromeOptions(): ChromeOptions
    {
        $options = (new ChromeOptions)->addArguments(collect([
            '--no-sandbox',
            '--disable-dev-shm-usage',
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        $options->setExperimentalOption('prefs', [
            'profile.default_content_setting_values.geolocation' => 1,
        ]);

        return $options;
    }

    private function buildCapabilities(ChromeOptions $options): DesiredCapabilities
    {
        $capabilities = DesiredCapabilities::chrome()->setCapability(
            ChromeOptions::CAPABILITY,
            $options
        );
        $capabilities->setCapability('goog:loggingPrefs', ['browser' => 'ALL']);

        return $capabilities;
    }

    private function createDriverInstance(DesiredCapabilities $capabilities): RemoteWebDriver
    {
        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            $capabilities
        );
    }

    private function enableSlowModeExecutor(RemoteWebDriver $driver): void
    {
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
}