<?php

/** The few FOSSBilling classes the module touches, small enough to read, on a real SQLite database. */

declare(strict_types=1);

namespace Pimple {
    class Container extends \ArrayObject
    {
        #[\ReturnTypeWillChange]
        public function offsetExists($key): bool
        {
            return parent::offsetExists($key);
        }
    }
}

namespace FOSSBilling {
    interface InjectionAwareInterface
    {
    }

    class InformationException extends \Exception
    {
    }

    class Config
    {
        public static string $locale = 'en_US';

        public static function getProperty(string $name, mixed $default = null): mixed
        {
            return $name === 'i18n.locale' ? self::$locale : $default;
        }
    }

    class i18n
    {
        public static string $locale = 'en_US';

        public static function getActiveLocale(object $request, bool $autoDetect = true): string
        {
            return self::$locale;
        }
    }
}

namespace FOSSBilling\Api {
    class AbstractApi
    {
        public ?\Pimple\Container $di = null;

        public object $service;

        public array $asked = [];

        public function getService(): object
        {
            return $this->service;
        }

        protected function checkPermissions(string $module, ?string $key = null): void
        {
            $this->asked[] = $module . '.' . $key;
        }
    }
}

namespace {
    class Box_App
    {
        public array $routes = [];

        public function get(string $path, string $method, array $conditions, string $class): void
        {
            $this->routes[$path] = [$class, $method];
        }
    }

    class Box_Event
    {
        public function __construct(private readonly \Pimple\Container $di, private readonly array $parameters = [])
        {
        }

        public function getDi(): \Pimple\Container
        {
            return $this->di;
        }

        public function getParameters(): array
        {
            return $this->parameters;
        }
    }

    /** Doctrine's connection, as far as the module uses it. */
    class TestConnection
    {
        public \PDO $pdo;

        public function __construct()
        {
            $this->pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        }

        private function run(string $sql, array $params): \PDOStatement
        {
            $statement = $this->pdo->prepare($sql);
            foreach (array_values($params) as $i => $value) {
                $statement->bindValue($i + 1, $value, is_int($value) ? \PDO::PARAM_INT : ($value === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR));
            }
            $statement->execute();

            return $statement;
        }

        public function executeStatement(string $sql, array $params = []): int
        {
            if (str_contains($sql, 'AUTO_INCREMENT')) {
                // MySQL's table in SQLite's words.
                $sql = str_replace('bigint(20) NOT NULL AUTO_INCREMENT', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
                $sql = preg_replace(['/PRIMARY KEY \(`id`\),\s*/', '/UNIQUE KEY `\w+`/', '/,\s*KEY `\w+` \(`\w+`\)/', '/ENGINE=.*/'], ['', 'UNIQUE', '', ''], $sql);
            }

            return $this->run($sql, $params)->rowCount();
        }

        public function fetchOne(string $sql, array $params = []): mixed
        {
            return $this->run($sql, $params)->fetchColumn();
        }

        public function fetchAssociative(string $sql, array $params = []): array|false
        {
            return $this->run($sql, $params)->fetch();
        }

        public function fetchAllAssociative(string $sql, array $params = []): array
        {
            return $this->run($sql, $params)->fetchAll();
        }

        public function insert(string $table, array $row): int
        {
            return $this->executeStatement('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
        }

        public function update(string $table, array $row, array $where): int
        {
            $set = static fn (array $columns, string $glue): string => implode($glue, array_map(static fn (string $c): string => $c . ' = ?', array_keys($columns)));

            return $this->executeStatement('UPDATE ' . $table . ' SET ' . $set($row, ', ') . ' WHERE ' . $set($where, ' AND '), [...array_values($row), ...array_values($where)]);
        }
    }

    /** One object for the container's small services: each test names the calls it answers. */
    class TestDouble
    {
        public function __construct(private readonly array $answers)
        {
        }

        public function __call(string $name, array $arguments): mixed
        {
            return ($this->answers[$name])(...$arguments);
        }
    }
}
