<?php

declare(strict_types=1);

final class HookDocs
{
    public function run(string $value, int $id): void
    {
        /**
         * Documented right.
         *
         * @param string $value The value.
         * @param int    $id    The ID.
         */
        $value = (string) apply_filters('hook_docs_ok', $value, $id);

        /**
         * Unpacked arguments pass an unknown number of values.
         *
         * @param string $value The value.
         * @param int    $id    The ID.
         */
        do_action('hook_docs_unpacked', ...[$value, $id]);

        /**
         * One tag short.
         *
         * @param string $value The value.
         */
        // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-count
        do_action('hook_docs_count', $value, $id);

        /**
         * Named $this.
         *
         * @param HookDocs $this The instance.
         */
        // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-syntax
        do_action('hook_docs_this', $this);

        /**
         * No name, and no type.
         *
         * @param int The ID.
         * @param $value The value.
         */
        // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-syntax
        do_action('hook_docs_syntax', $id, $value);

        /**
         * A generic type with a space, and a variadic name.
         *
         * @param array<string, int> $map  The map.
         * @param string             ...$rest The rest.
         */
        do_action('hook_docs_types', array('a' => $id), $value);

        /**
         * Comments between the docblock and the call still leave it attached.
         *
         * @param string $value The value.
         */
        // A note.
        // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-count
        do_action('hook_docs_comments', $value, $id);

        /**
         * Literal and callable types.
         *
         * @param 0|1              $id    The flag.
         * @param 'yes'|'no'       $value The mode.
         * @param callable(): void $fn    The callback.
         */
        do_action('hook_docs_literals', $id, $value, 'strlen');

        /**
         * A tag indented further.
         *
         * @param string $value The value.
         *  @param int   $id    The ID.
         */
        do_action('hook_docs_indented', $value, $id);

        /**
         * A description mentioning @param int $other is not a tag.
         *
         * @param string $value The value.
         */
        do_action('hook_docs_mention', $value);

        $items = [
            /**
             * The first item of a short array.
             *
             * @param string $value The value.
             */
            // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-count
            apply_filters('hook_docs_array', $value, $id),
        ];

        $seen = true; // A trailing comment.
        /**
         * After a statement ending in a line comment.
         *
         * @param string $value The value.
         */
        // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-count
        do_action('hook_docs_trailing', $value, $id);

        // No docblock, and a docblock with no @param: nothing to check.
        do_action('hook_docs_none', $value, $id);

        /** No tags. */
        do_action('hook_docs_no_tags', $value, $id);

        if (
            $id > 0
            /**
             * Between operands, attached to nothing.
             *
             * @param int $id The ID.
             */
            && true === apply_filters('hook_docs_operand', $value, $id)
        ) {
            echo esc_html($value . count($items) . (int) $seen);
        }
    }
}
