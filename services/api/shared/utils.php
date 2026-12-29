<?php

/**
 * Global helper functions
 *
 * This file contains utility functions that are used across the application.
 * It's autoloaded via Composer's files autoload mechanism.
 */

if (!function_exists('iterator_map')) {
  /**
   * @template TKey
   * @template TValue
   * @template TResult
   * @param iterable<TKey, TValue> $iterator
   * @param callable(TValue, TKey): TResult $callback
   * @return iterable<TKey, TResult>
   */
  function iterator_map(iterable $iterator, callable $callback): iterable {
    foreach ($iterator as $key => $value) {
      yield $key => $callback($value, $key);
    }
  }
}