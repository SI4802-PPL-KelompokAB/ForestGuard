# Testing Quick Start Guide

**Quick reference untuk menjalankan automated tests ForestGuard**

---

## 🚀 Quick Start (3 Steps)

### Step 1: Setup Database
```bash
php artisan migrate:fresh --seed --env=testing
```

### Step 2: Start Dev Server
```bash
php artisan serve --port=8001 --env=testing
```

### Step 3: Run Tests
```bash
php artisan dusk --filter="Pbi14|Pbi16|Pbi29"
```

**Expected Result:**
```
✅ 14 tests passed
✅ 43 assertions passed
✅ Duration: ~175 seconds
```

---

## 📋 Test Commands

### Run All Tests
```bash
php artisan dusk --filter="Pbi14|Pbi16|Pbi29"
```

### Run by PBI
```bash
# PBI-14: Incident Assignment (5 tests)
php artisan dusk --filter="Pbi14"

# PBI-16: Case Resolution (4 tests)
php artisan dusk --filter="Pbi16"

# PBI-29: Dashboard (5 tests)
php artisan dusk --filter="Pbi29"
```

### Run Single Test
```bash
php artisan dusk --filter="Pbi14IncidentAssignmentTest::test_tc14_01"
```

---

## 🔧 Troubleshooting

### Error: "Failed to connect to localhost:9515"
**Solution:** ChromeDriver not running
```bash
# It will auto-start, just retry the test
```

### Error: "SQLSTATE[HY000]: General error"
**Solution:** Database not seeded
```bash
php artisan migrate:fresh --seed --env=testing
```

### Error: "Connection refused" (HTTP)
**Solution:** Dev server not running
```bash
php artisan serve --port=8001 --env=testing
```

### Error: "Incident not found" (404)
**Solution:** Wrong database or not seeded
```bash
# Check database
php artisan tinker --env=testing --execute "echo App\Models\Incident::whereBetween('id', [100, 130])->count();"
# Should output: 10

# If 0, re-seed:
php artisan migrate:fresh --seed --env=testing
```

---

## 📊 Expected Test Data

**Test Incidents (Pre-seeded):**

| ID Range | PBI | Status | Purpose |
|----------|-----|--------|---------|
| 100-104 | PBI-14 | Various | Incident Assignment tests |
| 110-113 | PBI-16 | Various | Case Resolution tests |
| 120 | PBI-29 | Reported | Dashboard tests |

**Users (Pre-seeded):**
- `admin@forestguard.test` (password: `admin123`)
- `ranger1@forestguard.test` (password: `ranger123`)
- `ranger2@forestguard.test` (password: `ranger123`)
- `citizen1@forestguard.test` (password: `citizen123`)

---

## 📁 Important Files

| File | Purpose |
|------|---------|
| `tests/Browser/Pbi14IncidentAssignmentTest.php` | PBI-14 test cases |
| `tests/Browser/Pbi16CaseResolutionTest.php` | PBI-16 test cases |
| `tests/Browser/Pbi29DashboardTest.php` | PBI-29 test cases |
| `database/seeders/TestIncidentSeeder.php` | Test data seeder |
| `.env.dusk.local` | Dusk environment config |
| `database/testing.sqlite` | Test database |

---

## 🎯 Test Coverage

| PBI | Tests | Coverage |
|-----|-------|----------|
| PBI-14 | 5 | ✅ 100% |
| PBI-16 | 4 | ✅ 100% |
| PBI-29 | 5 | ✅ 100% |
| **Total** | **14** | **✅ 100%** |

---

## 📖 Full Documentation

For detailed test steps, preconditions, and expected outcomes:
👉 **See:** `docs/AUTOMATED_TESTING_DOCUMENTATION.md`

For evidence of success and submission summary:
👉 **See:** `docs/TEST_EVIDENCE_SUMMARY.md`

---

**Last Updated:** December 21, 2026  
**Maintained by:** ForestGuard Development Team
