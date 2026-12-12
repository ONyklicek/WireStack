<?php

declare(strict_types=1);

namespace NyonCode\WireCore\Foundation\Html\AttributeSanitizers;

use NyonCode\WireCore\Foundation\Html\HtmlPolicy;
use NyonCode\WireCore\Foundation\Html\SymfonyHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps the class tokens a policy names and drops the rest.
 *
 * In a Tailwind application a class is not inert: `fixed inset-0 z-50` lays an
 * invisible sheet over the whole admin. So stored content keeps only the
 * classes the editors themselves write.
 *
 * @internal Built by {@see SymfonyHtmlSanitizer}.
 */
final class ClassAttributeSanitizer implements AttributeSanitizerInterface
{
    public function __construct(private readonly HtmlPolicy $policy) {}

    public function getSupportedElements(): ?array
    {
        return null;
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return $this->policy->filterClasses($value);
    }
}
