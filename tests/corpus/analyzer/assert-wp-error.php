<?php

declare(strict_types=1);

/** WordPress's test suite declares this; a project reads it through `includes`. */
abstract class WP_UnitTestCase_Base
{
    /**
     * @param mixed  $actual  The value to check.
     * @param string $message Message on failure.
     */
    public function assertWPError($actual, $message = ''): void
    {
        unset($actual, $message);
    }

    /**
     * @param mixed  $actual  The value to check.
     * @param string $message Message on failure.
     */
    public function assertNotWPError($actual, $message = ''): void
    {
        unset($actual, $message);
    }
}

final class AssertWpErrorTest extends WP_UnitTestCase_Base
{
    public function testError(): void
    {
        $result = wp_insert_post(array('post_title' => 'x'), true);
        $this->assertWPError($result);
        // Narrowed to WP_Error, so the method exists.
        echo esc_html($result->get_error_message());
    }

    public function testNotError(): void
    {
        $result = wp_insert_post(array('post_title' => 'x'), true);
        $this->assertNotWPError($result);
        // Narrowed to int, so this addition is fine.
        echo (int) ($result + 1);
    }
}
