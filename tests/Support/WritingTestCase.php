<?php

declare(strict_types=1);

namespace Xem\Tests\Support;

/** Base for tests that change data: each test starts from a freshly rebuilt test database. */
abstract class WritingTestCase extends HttpTestCase
{
    protected function setUp(): void
    {
        Database::reset();
        Database::markDirty();
    }
}
