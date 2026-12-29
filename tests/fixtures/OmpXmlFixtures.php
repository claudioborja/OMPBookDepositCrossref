<?php

// Stand-ins for the OMP and PKP dependencies used by the real XML generator.
namespace PKP\plugins {
    class ImportExportPlugin
    {
    }
}

namespace PKP\plugins\interfaces {
    interface HasTaskScheduler
    {
    }
}

namespace PKP\submission {
    class PKPSubmission
    {
        public const STATUS_PUBLISHED = 3;
    }
}

namespace APP\submission {
    class Submission
    {
        public const WORK_TYPE_EDITED_VOLUME = 1;
    }
}

namespace APP\facades {
    use CrossrefXmlTest\Records;

    final class Repo
    {
        public static Records $submissions;
        public static Records $sections;

        public static function submission(): Records
        {
            return self::$submissions;
        }

        public static function section(): Records
        {
            return self::$sections;
        }
    }
}

namespace PKP\db {
    final class DAORegistry
    {
        public static array $daos = [];

        public static function getDAO(string $name): ?object
        {
            return self::$daos[$name] ?? null;
        }
    }
}

namespace {
    function __(string $key, array $args = []): string
    {
        return $key . ($args ? ' ' . implode(' ', $args) : '');
    }
}

namespace CrossrefXmlTest {
    final class Records
    {
        public function __construct(private array $records)
        {
        }

        public function get(int $id, int $contextId): ?object
        {
            return $this->records[$contextId][$id] ?? null;
        }
    }

    final class PublicationRecords
    {
        public function __construct(private array $records)
        {
        }

        public function getByPublicationId(int $publicationId, ?int $contextId = null): mixed
        {
            return $this->records[$publicationId] ?? [];
        }
    }

    final class ChapterResults
    {
        private int $position = 0;

        public function __construct(private array $chapters)
        {
        }

        public function next(): ?object
        {
            return $this->chapters[$this->position++] ?? null;
        }
    }

    class Record
    {
        public function __construct(private array $data = [])
        {
        }

        public function getData(string $key): mixed
        {
            return $this->data[$key] ?? null;
        }

        public function getLocalizedData(string $key, string $locale, ?string &$actualLocale = null): mixed
        {
            $values = $this->getData($key) ?? [];
            $actualLocale = isset($values[$locale]) ? $locale : array_key_first($values);
            return $actualLocale === null ? null : $values[$actualLocale];
        }

        public function getLocalizedTitle(?string $locale = null): ?string
        {
            return $this->getLocalizedData('title', $locale ?? '');
        }

        public function getLocalizedSubtitle(?string $locale = null): ?string
        {
            return $this->getLocalizedData('subtitle', $locale ?? '');
        }

        public function __call(string $name, array $arguments): mixed
        {
            $field = lcfirst(substr($name, 3));
            if (!str_starts_with($name, 'get') || !array_key_exists($field, $this->data)) {
                throw new \BadMethodCallException($name);
            }
            return $this->data[$field];
        }
    }

    final class Author
    {
        public function getLocalizedGivenName(): string
        {
            return "Mar\u{00ed}a";
        }

        public function getLocalizedFamilyName(): string
        {
            return 'Rivera & Orts';
        }

        public function getOrcid(): string
        {
            return 'https://orcid.org/0000-0002-1825-0097';
        }
    }

    final class IdentificationCode
    {
        public function __construct(private string $code, private string $value)
        {
        }

        public function getCode(): string
        {
            return $this->code;
        }

        public function getValue(): string
        {
            return $this->value;
        }
    }
}
