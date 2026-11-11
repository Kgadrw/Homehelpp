<?php
/**
 * Minimal mysqli-shaped wrapper over PDO so the app can run when only
 * nd_pdo_mysql / pdo_mysql is available (CloudLinux without mysqli).
 */

final class HhPdoResult
{
    private PDOStatement $stmt;
    private array $rows;
    private int $pos = 0;
    public int $num_rows = 0;

    public function __construct(PDOStatement $stmt)
    {
        $this->stmt = $stmt;
        $this->rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->num_rows = count($this->rows);
    }

    public function fetch_all(int $mode = MYSQLI_ASSOC): array
    {
        return $this->rows;
    }

    public function fetch_assoc(): ?array
    {
        if ($this->pos >= count($this->rows)) {
            return null;
        }
        return $this->rows[$this->pos++];
    }

    public function fetch_row(): ?array
    {
        $row = $this->fetch_assoc();
        return $row === null ? null : array_values($row);
    }
}

final class HhPdoStatement
{
    private PDOStatement $stmt;
    private HhPdoMysqli $owner;
    /** @var array<int, mixed> */
    private array $params = [];

    public function __construct(PDOStatement $stmt, HhPdoMysqli $owner)
    {
        $this->stmt = $stmt;
        $this->owner = $owner;
    }

    public function bind_param(string $types, &...$vars): bool
    {
        // Snapshot values — PDO binds by value; callers may reuse vars later.
        $this->params = [];
        foreach ($vars as $v) {
            $this->params[] = $v;
        }
        return true;
    }

    public function execute(?array $params = null): bool
    {
        try {
            if ($params !== null) {
                $ok = $this->stmt->execute($params);
            } else {
                $ok = $this->stmt->execute($this->params);
            }
        } catch (Throwable $e) {
            error_log('HhPdoStatement execute: ' . $e->getMessage());
            return false;
        }
        if ($ok) {
            $id = $this->owner->pdo()->lastInsertId();
            $this->owner->insert_id = is_numeric($id) ? (int)$id : 0;
        }
        return $ok;
    }

    public function get_result(): HhPdoResult
    {
        return new HhPdoResult($this->stmt);
    }

    public function fetch_assoc(): ?array
    {
        $row = $this->stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}

final class HhPdoMysqli
{
    public string $connect_error = '';
    public int $insert_id = 0;
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function set_charset(string $charset): bool
    {
        $c = preg_replace('/[^a-zA-Z0-9_]/', '', $charset) ?: 'utf8mb4';
        $this->pdo->exec('SET NAMES ' . $c);
        return true;
    }

    public function query(string $sql): HhPdoResult|false
    {
        try {
            $stmt = $this->pdo->query($sql);
            if ($stmt === false) {
                return false;
            }
            return new HhPdoResult($stmt);
        } catch (Throwable $e) {
            error_log('HhPdoMysqli query: ' . $e->getMessage());
            return false;
        }
    }

    public function prepare(string $sql): HhPdoStatement|false
    {
        try {
            return new HhPdoStatement($this->pdo->prepare($sql), $this);
        } catch (Throwable $e) {
            error_log('HhPdoMysqli prepare: ' . $e->getMessage());
            return false;
        }
    }
}
