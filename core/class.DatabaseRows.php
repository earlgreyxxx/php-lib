<?php
/*******************************************************************************
 *
 *  Base class for database rows
 *
 *   All written by Kenji, Nakagawa.
 *   許可なく配布もしくは使用はできません。
 *
******************************************************************************/

class DatabaseRows extends DatabaseTable implements Iterator,ArrayAccess,Countable
{
  // Statics
  // -----------------------------------------------------------------------
  public static function CreateWithDSN(string $table,string $dsn,string $user = '',string $passwd = '',array $options = []) : static
  {
    $pdoex = GetPdoInstance($dsn,$user,$passwd,$options);
    return new static($pdoex,$table);
  }

  // Instances
  // -----------------------------------------------------------------------

  // constructor
  // settings = ['row-class' => row class factory closure, 'condition' => select condition ]
  public function __construct(PDOExtension $pdo,string $table,array $settings = [])
  {
    parent::__construct($pdo,$table);

    if(isset($settings['row-class']))
      $this->setRowClass($settings['row-class']);

    if(isset($settings['condition']))
      $this->setCondition($settings['condition']);

    $this->setIdColumn($settings['id-column'] ?? null);

    $this->initialize();
  }

  function __destruct()
  {
    if(isset($this->sth) && ($this->sth instanceof PDOStatement))
    {
      $this->sth->closeCursor();
      $this->sth = null;
    }
  }

  protected function initialize() : void
  {
    $this->setDB(
      DB::CreateInstance($this->getHandle())->select()->from($this->getTable())
    );
  }

  private string $condition = '';
  public function getCondition() : string
  {
    return $this->condition;
  }
  public function setCondition(string $condition) : static
  {
    $this->condition = $condition;
    return $this;
  }

  private ?Closure $rowClass = null;
  protected function getRowClass() : ?callable
  {
    if(!$this->rowClass)
      return null;

    if(!is_callable($this->rowClass))
      throw new RuntimeException(_('rowClass must be type of callable'));

    return $this->rowClass;
  }
  protected function setRowClass(callable $makeInstance) : static
  {
    $this->rowClass = Closure::fromCallable($makeInstance);
    return $this;
  }

  // using at offsetSet(),must be derivered.
  protected function createRowInstance(mixed $init = null,bool $init_is_hash = false)
  {
    $pdo = $this->getHandle();
    $table = $this->getTable();
    return new DatabaseRow($pdo,$table,$init,$init_is_hash);
  }

  private ?PDOStatement $sth = null;
  protected function getStatementHandle() : PDOStatement|false
  {
    return $this->sth === null ? false : $this->sth;
  }
  protected function setStatementHandle(PDOStatement $sth) : static
  {
    $this->sth = $sth;
    return $this;
  }
  protected function clearStatementHandle() : static
  {
    if($this->sth)
    {
      $this->sth->closeCursor();
      $this->sth = null;
    }

    return $this;
  }

  //
  protected stdClass|false $row;
  private bool $returnStdObject = true;
  public function setReturnStdObject() : static
  {
    $this->returnStdObject = true;
    return $this;
  }
  public function setReturnRowObject() : static
  {
    $this->returnStdObject = false;
    return $this;
  }
  public function isReturnStdObject() : bool
  {
    return $this->returnStdObject;
  }
  public function isReturnRowObject() : bool
  {
    return !$this->returnStdObject;
  }

  // select => generator
  protected function getEnumerator(mixed $conditions = null,int $limit = 0,int $offset = 0,?array $orderbies = null,?array $columns = null,$quotedColumn = false) : Generator
  {
    return $this->createGenerator(true,$conditions, $limit,$offset,$orderbies,$columns,$quotedColumn);
  }

  protected function getGenerator(mixed $conditions = null,int $limit = 0,int $offset = 0,?array $orderbies = null,?array $columns = null,$quotedColumn = false) : Generator
  {
    return $this->createGenerator(false,$conditions, $limit,$offset,$orderbies,$columns,$quotedColumn);
  }

  private function createGenerator(bool $useDB,mixed $conditions = null,int $limit = 0,int $offset = 0,?array $orderbies = null,?array $columns = null,bool $quotedColumn = false) : Generator
  {
    $pdoex = $this->getHandle();
    $db = $this->getDB($useDB);
    if(!empty($columns))
      $db->columns($columns,$quotedColumn);

    if($limit > 0)
      $db->limit($limit,$offset);

    if(!empty($orderbies))
      foreach($orderbies as $orderby)
        $db->orderby($orderby);

    if(!empty($conditions))
    {
      if(is_string($conditions))
        $conditions = [$conditions];
      if(!is_array($conditions))
        throw new RuntimeException(_('argument type error'));

      foreach($conditions as $condition)
      {
        if (!empty($condition))
          $db->where($condition);
      }
    }

    if(false === ($sth = $db->query()))
    {
      DB::SetErrorInfo($pdoex->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    $type = $this->returnStdObject ? PDO::FETCH_OBJ : PDO::FETCH_ASSOC;
    while(false !== ($rv = $sth->fetch($type)))
      yield $rv;

    $sth->closeCursor();
    $sth = null;
    $db = null;
  }

  // returns generator of all rows
  public function rows($useDB = false) : Generator
  {
    return $this->createGenerator($useDB);
  }

  /***************************************************************
   *
   * implement ArrayAccess interface
   *
   * abstract public offsetExists ( mixed $offset ) : bool
   * abstract public offsetGet ( mixed $offset ) : mixed
   * abstract public offsetSet ( mixed $offset , mixed $value ) : void
   * abstract public offsetUnset ( mixed $offset ) : void
  ***************************************************************/
  
  public function offsetExists(mixed $offset) : bool
  {
    $pdo = $this->getHandle();
    $condition = sprintf(
      '%s = %s',
      $pdo->quoteColumns($this->getIdColumn()),
      is_int($offset) ? $offset : $pdo->quote($offset)
    );
    $sth = $this->getDB(true)->columns('COUNT(*)',true)->where($condition)->query();
    $count = $sth->fetchColumn();
    $sth->closeCursor();
    return 0 < $count;
  }

  public function offsetGet(mixed $offset) : mixed
  {
    $pdo = $this->getHandle();
    $rv = false;

    $condition = sprintf(
      '%s = %s',
      $pdo->quoteColumns($this->getIdColumn()),
      is_int($offset) ? $offset : $pdo->quote($offset)
    );

    $sth = $this->getDB(true)->where($condition)->query();
    if(false === ($rv = $sth->fetch(PDO::FETCH_OBJ)))
      $rv = null;

    $sth->closeCursor();
    $sth = null;

    if($this->isReturnRowObject())
    {
      $makeInstance = $this->getRowClass();
      $rv = $makeInstance ? $makeInstance($rv) : $this->createRowInstance($rv);
    }

    return $rv;
  }

  // reference implement
  public function offsetSet(mixed $offset,mixed $value) : void
  {
    if (!is_array($value))
      throw new InvalidArgumentException('value requires type of array');

    $pdo = $this->getHandle();
    $table = $this->getTable();
    $columns = $pdo->getColumns($table);

    $changes = [];
    foreach ($value as $k => $v)
    {
      if (false === ($columns[$k] ?? false))
        continue;
    }

    $init = null;
    if($obj = $this[$offset])
    {
      $pk = $this->getIdColumn();
      $init = $obj->$pk;
    }

    $instance = $this->createRowInstance($init);
    try
    {
      $this->beginTransaction();
      if (count($changes))
      {
        foreach ($changes as $c => $v)
          $instance->$c = $v;
        $instance->save(array_keys($changes));
      }
      $this->commit();
    }
    catch (Exception $e)
    {
      $this->rollBack();
    }
  }

  public function offsetUnset(mixed $offset) : void
  {
    $row = $this->offsetGet($offset);
    $row->delete();
  }

  /***************************************************************
   *
   * implement Iterator interface
   *
   * abstract public current ( void ) : mixed
   * abstract public key ( void ) : mixed
   * abstract public next ( void ) : void
   * abstract public rewind ( void ) : void
   * abstract public valid ( void ) : bool
  ***************************************************************/
  public function rewind() : void
  {
    $db = $this->getDB(true);
    if($condition = $this->getCondition())
      $db->where($condition);

    $sth = $db->query();
    $this->setStatementHandle($sth);

    $this->row = $sth->fetch(PDO::FETCH_OBJ);
  }
  public function valid() : bool
  {
    $rv = $this->row ? true : false;
    if($rv === false)
      $this->clearStatementHandle();

    return $rv;
  }

  public function current() : mixed
  {
    if($this->returnStdObject)
      return $this->row;
    
    $makeInstance = $this->getRowClass();
    return $makeInstance ? $makeInstance($this->row) : $this->createRowInstance($this->row);
  }

  public function key() : mixed
  {
    $idColumn = $this->getIdColumn();
    return $this->row->$idColumn;
  }

  public function next() : void
  {
    $this->row = false === ($sth = $this->getStatementHandle()) ? null : $sth->fetch(PDO::FETCH_OBJ);
  }

  /***************************************************************
   *
   * implement Countable interface
   *
   * abstract public count ( void ) : int
  ***************************************************************/
  public function count() : int
  {
    $pdo = $this->getHandle();
    $condition = $this->getCondition();
    $db = 
      $this->getDB(true)
        ->columns(sprintf('COUNT(%s)',$pdo->quoteColumns($this->getIdColumn())),true)
        ->where($condition);

    if(false === ($sth = $db->query()))
    {
      DB::SetErrorInfo($pdo->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    if(false === ($rv = $sth->fetchColumn()))
    {
      DB::SetErrorInfo($sth->errorInfo());
      throw new RuntimeException(_('Database access failed'));
    }

    $sth->closeCursor();
    $sth = null;

    return $rv;
  }
}
