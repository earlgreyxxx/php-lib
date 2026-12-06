<?php
/*******************************************************************************
 *
 *  Base class for a row
 *
 *   All written by Kenji, Nakagawa.
 *   許可なく配布もしくは使用はできません。
 *
******************************************************************************/
class CodeBaseRow extends DatabaseRow
{
  private function _imp_load_from_pk_or_code(int|string $id)
  {
    if(!is_numeric($id))
      throw new RuntimeException(_('invalid key was given'));

    $pdo = $this->getHandle();
    $columns = $pdo->getColumns($this->getTable());

    if(is_int($id))
    {
      $condition = sprintf(
        '%s = %d',
        $pdo->quoteColumns($columns[0]),
        $id
      );
    }
    else if(is_string($id))
    {
      $condition = sprintf(
        '%s = %s',
        $pdo->quoteColumns($columns[1]),
        $pdo->quote($id)
      );
    }
    else
    {
      throw new RuntimeException(_('invalid parameter was given'));
    }

    $db = $this->getDB(true)->where($condition);

    if(false === ($sth = $db->select()->query()))
    {
      DB::SetErrorInfo($pdo->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    if(false === ($row = $sth->fetch(PDO::FETCH_OBJ)))
    {
      $this->row = (object)[];
      $this->exists(false);
      return false;
    }

    $this->row = $row;
    $this->exists(true);

    return true;
  }

  //public function load($uniq_key)
  public function load(int $uniq_column_value) : bool
  {
    $rv = false;
    $row = $this->get();
    if($row)
      return false;

    return $this->_imp_load_from_pk_or_code($uniq_column_value);
  }

  public function __construct(PDOExtension $pdo,string $table,mixed $init = null,bool $init_is_hash = false)
  {
    if($init === null)
    {
      $init = array_fill(0, count($pdo->getColumns($table)) - 1, null);
      $init_is_hash = false;
    }
    parent::__construct($pdo,$table,$init,$init_is_hash);
  }
}
