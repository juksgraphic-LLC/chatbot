<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when a configuration value is invalid.
 */
final class ConfigurationException extends ChatBotException
{
    /**
     * Create an error for an empty value.
     *
     * @param  string  $field  Name of the empty field.
     * @return self
     */
    public static function emptyValue(string $field): self
    {
        return new self("The value of \"{$field}\" cannot be empty.");
    }

    /**
     * Create an error for a number out of range.
     *
     * @param  string  $field  Name of the field.
     * @param  int|float  $value  Value that was given.
     * @param  int|float  $min  Lowest allowed value.
     * @param  int|float  $max  Highest allowed value.
     * @return self
     */
    public static function outOfRange(string $field, int|float $value, int|float $min, int|float $max): self
    {
        return new self("The value of \"{$field}\" must be between {$min} and {$max}, {$value} given.");
    }

    /**
     * Create an error for an invalid URL.
     *
     * @param  string  $url  URL that was given.
     * @return self
     */
    public static function invalidUrl(string $url): self
    {
        return new self("The base URL \"{$url}\" is not a valid http(s) URL.");
    }

    /**
     * Create an error for too many items.
     *
     * @param  string  $field  Name of the field.
     * @param  int  $max  Highest allowed count.
     * @return self
     */
    public static function tooMany(string $field, int $max): self
    {
        return new self("The field \"{$field}\" accepts at most {$max} items.");
    }

    /**
     * Create an error for a missing PHP extension.
     *
     * @param  string  $extension  Extension name, like "curl".
     * @param  string  $usedBy  Class that needs it.
     * @return self
     */
    public static function missingExtension(string $extension, string $usedBy): self
    {
        return new self("The PHP \"{$extension}\" extension is required by {$usedBy}.");
    }

    /**
     * Create an error for a badly formed message.
     *
     * @param  int|string  $index  Position of the message.
     * @return self
     */
    public static function invalidMessage(int|string $index): self
    {
        return new self("Message {$index} must have a role (system, user, assistant) and a string content.");
    }

    /**
     * Create an error for badly shaped data.
     *
     * @param  string  $field  Name of the field.
     * @param  string  $expected  What was expected.
     * @return self
     */
    public static function invalidData(string $field, string $expected): self
    {
        return new self("The value of \"{$field}\" is invalid: expected {$expected}.");
    }
}
