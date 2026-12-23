<?php

declare(strict_types=1);

namespace Fixture;

use PHPUnit\Framework\TestCase;

final class MocksTest extends TestCase
{
    public function testMocks(): void
    {
        $mailer = $this->createMock(Mailer::class);
        $mailer->method('send')->willReturn(true);
        $mailer->method('sendLater')->willReturn(true);
        $mailer->expects(self::once())->method('sendNever');
        $stub = $this->createStub(Mailer::class);
        $stub->method('sendLater');
        $mailer->method('send')->willReturn('yes');
        self::assertTrue($mailer->send('a'));
    }
}
