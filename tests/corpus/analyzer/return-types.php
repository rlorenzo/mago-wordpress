<?php

declare(strict_types=1);

/**
 * Without ReturnTypesProvider, each use below reports (`array|string` or `mixed` where a string or
 * an int is needed).
 *
 * @param array<string, string> $atts
 */
function return_types(string $value, int $id, array $atts): void
{
    // esc_sql() keeps the argument's shape.
    echo 'WHERE a = ' . esc_sql($value);
    echo strlen(esc_sql($value));
    $escaped = esc_sql(array('name' => $value, 'id' => $value));
    echo strlen($escaped['name'] . $escaped['id']);
    $list = esc_sql(array($value, $value));
    echo strlen($list[0]);

    // shortcode_atts() keeps the defaults' keys.
    $shortcode = shortcode_atts(array('title' => 'Hi', 'class' => ''), $atts, 'demo');
    echo strlen($shortcode['title'] . $shortcode['class']);

    // wp_parse_args() merges array arguments over array defaults.
    $parsed = wp_parse_args(array('title' => $value), array('title' => '', 'id' => 0));
    echo strlen($parsed['title']) + $parsed['id'];
    $merged = wp_parse_args($atts, array('title' => ''));
    echo strlen($merged['title']) + $id;
}
