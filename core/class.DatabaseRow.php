<?php
/*******************************************************************************
 *
 *  Base class for a row
 *
 *   All written by Kenji, Nakagawa.
 *   許可なく配布もしくは使用はできません。
 *
******************************************************************************/

class DatabaseRow extends DatabaseTable
{
  // Instances
  // -----------------------------------------------------------------------
  // constructor
  public function __construct(PDOExtension $pdo,string $table,mixed $init = null,bool $init_is_hash = false)
  {
    parent::__construct($pdo,$table);
    $this->setIdColumn();

    $this->setDB(
      DB::CreateInstance($this->getHandle())->select()->from($this->getTable())
    );

    if(is_array($init) || $init instanceof stdClass)
      $this->set($init,$init_is_hash);
    else if(!empty($init))
      $this->initialize($init);
    else
      $this->createEmptyInstance();
  }

  protected function createEmptyInstance() : void
  {
    $columns = $this->getColumns();
    array_shift($columns);

    $obj = new StdClass;
    foreach($columns as $column)
      $obj->$column = null;

    $this->set($obj);
  }

  protected function initialize(mixed $init) : void
  {
    $this->load($init);
  }

  // table row
  protected stdClass $row;
  public function get() : stdClass
  {
    return $this->row;
  }

  public function set(array|stdClass $obj,bool $array_is_hash = false) : static
  {
    if(is_array($obj))
    {
      $columns = $this->getColumns();

      if($array_is_hash === true)
      {
        foreach($columns as $column)
          if(!array_key_exists($column,$obj))
            $obj[$column] = null;
      }
      else
      {
        if(count($columns) == count($obj))
        {
          $obj = array_combine($columns,$obj);
        }
        else if(count($columns) - count($obj) == 1)
        {
          $obj = array_combine(array_slice($columns,1),$obj);
          $obj[$columns[0]] = null;
        }
        else
        {
          throw new RuntimeException(_('parameter 1st is invalid type'));
        }
      }

      $obj = (object)$obj;
    }
    else if($obj instanceof stdClass)
    {
      if(false === ($obj = $this->validation($obj)))
        throw new RuntimeException(_('parameter 1st is invalid value'));
    }

    $this->row = $obj;
    return $this;
  }

  protected bool $exists = false;

  public function exists(?bool $set = null) : bool|static
  {
    if(null !== $set)
    {
      $this->exists = $set;
      return $this;
    }

    return $this->exists;
  }

  public function chkExists(bool $isSet = false) : bool
  {
    $table = $this->getTable();
    $obj = $this->get();
    $idColumn = $this->getIdColumn();
    $rv = false;
    if(isset($obj->{$idColumn}))
    {
      $pdo = $this->getHandle();
      $rv = 0 < DB::Count($pdo,$table,$idColumn,[$idColumn => $obj->{$idColumn}]);
    }

    if($isSet === true)
      $this->exists($rv);

    return $rv;
  }

  protected function validation(stdClass $obj) : stdClass|false
  {
    $rv = $obj;

    $columns = $this->getColumns();
    array_shift($columns);

    foreach($columns as $column)
    {
      if(false === ($isExists = property_exists($obj,$column)))
        return $isExists;
    }
    return $rv;
  }

  protected function insert() : string|false
  {
    $pdo = $this->getHandle();
    $table = $this->getTable();
    $columns = $this->getColumns(); 
    array_shift($columns);
    $values = array();
    foreach($columns as $i => $column)
      $values[$i] = $this->{$column};
    $placeholders = array_fill(0,count($values),'?');

    $db = 
      DB::CreateInstance($pdo)
        ->into($table)
        ->columns($columns)
        ->values($placeholders)
        ->insert();

    if(false === ($sth = $db->prepare()))
    {
      DB::SetErrorInfo($pdo->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    if(!DB::bindValues($sth,$values) || false === $sth->execute())
    {
      DB::SetErrorInfo($sth->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    return $pdo->lastInsertId();
  }

  protected function update(?array $columns = null) : bool
  {
    $pdo = $this->getHandle();
    $table = $this->getTable();

    $def_columns = $this->getColumns();
    $idname = $this->getIdColumn();

    if(empty($this->{$idname}) || !$this->exists())
      throw new RuntimeException(_('update requires ID value and exist record.'));

    $isEmpty = false;
    if(empty($columns))
    {
      $isEmpty = true;
      $columns = $def_columns;
    }

    $values = [];
    $column_placeholder = [];
    foreach($columns as $column)
    {
      // check column name
      if(false === $isEmpty && !in_array($column,$def_columns))
        throw new RuntimeException(_('specified column is not defined in table'));

      $values[] = $this->{$column};
      $column_placeholder[$column] = '?';
    }
    $db =
      DB::CreateInstance($pdo)
        ->update()
        ->table($table)
        ->sets($column_placeholder)
        ->where([$idname => $this->{$idname}]);

    $rv = false;
    if(false === ($sth = $db->prepare()))
    {
      DB::setErrorInfo(print_r($pdo->errorInfo(),true));
      DB::setErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    if(!DB::bindValues($sth,$values) || false === ($rv = $sth->execute()))
    {
      DB::setErrorInfo(print_r($sth->errorInfo(),true));
      DB::setErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }
    
    return $rv;
  }

  protected function _imp_load_from_pk(int $pk_value) : bool
  {
    return $this->_imp_load_from_uniq($this->getIdColumn(),$pk_value);
  }

  protected function _imp_load_from_uniq(string $uniq_columnname,mixed $value) : bool
  {
    $pdo = $this->getHandle();
    
    if(is_int($value))
    {
      $fmt = '%s = %d';
      $columnvalue = $value;
    }
    else if(is_string($value))
    {
      $fmt = '%s = %s';
      $columnvalue = $pdo->quote($value);
    }
    else
    {
      throw new RuntimeException(_('invalid argument type'));
    }

    $db = $this->getDB(true)->where(sprintf($fmt,$pdo->quoteColumns($uniq_columnname),$columnvalue));

    if(false === ($sth = $db->select()->query()))
    {
      DB::SetErrorInfo($pdo->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    $rv = false === ($row = $sth->fetch(PDO::FETCH_OBJ)) ? false : true;
    
    $sth->closeCursor();

    if(!$rv)
      throw new RuntimeException(_('specified value is not exists'));

    $this->row = $row;
    $this->exists($rv);

    return $rv;
  }

  protected function _imp_load_with_conditions(array $cv) : bool
  {
    $pdo = $this->getHandle();
    $db = $this->getDB(true);
    
    foreach($cv as $columnname => $value)
    {
      if(is_int($value))
      {
        $fmt = '%s = %d';
        $columnvalue = $value;
      }
      else if(is_string($value))
      {
        $fmt = '%s = %s';
        $columnvalue = $pdo->quote($value);
      }
      else
      {
        throw new RuntimeException(_('invalid argument type'));
      }

      $db->where(
        sprintf(
          $fmt,
          $pdo->quoteColumns($columnname),$columnvalue
        )
      );
    }

    if(false === ($sth = $db->select()->query()))
    {
      DB::SetErrorInfo($pdo->errorInfo());
      DB::SetErrorInfo($db->getQuery());
      throw new RuntimeException(_('Database access failed'));
    }

    $rv = false === ($row = $sth->fetch(PDO::FETCH_OBJ)) ? false : true;
    
    $sth->closeCursor();

    if(!$rv)
      throw new RuntimeException(_('specified value is not exists'));

    $this->row = $row;
    $this->exists($rv);

    return $rv;
  }

  // fetch from db
  public function fetch(array $conditions,?Exception &$e = null) : bool
  {
    try {
      $rv = $this->_imp_load_with_conditions($conditions);
    } catch(Exception $e) {
      $rv = false;
      $exception = $e;
    }

    return $rv;
  }

  // load from db
  // if already exists $this->row , return it.
  public function load(int $uniq_column_value,?Exception &$exception = null) : bool
  {
    try {
      if($this->exists())
        throw new RuntimeException(_('already loaded'));

      $rv = $this->_imp_load_from_pk($uniq_column_value);
    } catch(Exception $e) {
      $rv = false;
      $exception = $e;
    }
    
    return $rv;
  }

  // update to db
  public function save(?array $columns = null,?Exception &$exception = null) : string|bool
  {
    $id = $this->getIdColumn();
    if($columns === null)
      $columns = array_keys($this->columnChanged);

    try {
      if(empty($this->row->$id))
      {
        if(false !== ($rv = $this->insert()))
        {
          $this->row->$id = $rv;
          $this->exists(true);
        }
      }
      else
      { 
        $rv = $this->update($columns);
      }

      // clear
      $this->columnChanged = [];
    } catch (Exception $e) {
      $rv = false;
      $exception = $e;
    }

    return $rv;
  }

  public function delete(?Exception &$exception = null) : bool
  {
    $pdo = $this->getHandle();
    $table = $this->getTable();
    $idname = $this->getIdColumn();

    try {
      if(empty($this->{$idname}) || !$this->exists())
        throw new RuntimeException(_('delete requires ID value and exist record.'));

      $sth =
        DB::CreateInstance($pdo)
          ->delete()
          ->from($table)
          ->where([$idname => '?'])
          ->prepare();

      $rv = false;
      if($sth !== false && $sth->bindValue(1,$this->{$idname},PDO::PARAM_INT))
        $rv = $sth->execute();

      if($rv === true)
      {
        $this->exists(false);
        $this->{$idname} = null;
        $this->columnChanged = [];
      }
    } catch(Exception $e) {
      $rv = false;
      $exception = $e;
    }
    
    return $rv;
  }

  public function fill(string $uniq_column,mixed $value,?Exception &$exception = null) : bool
  {
    try {
      if(empty($uniq_column) || empty($value))
        throw new InvalidArgumentException(_('invalid value was given'));

      $rv = $this->_imp_load_from_uniq($uniq_column,$value);
    } catch(Exception $e) {
      $rv = false;
      $exception = $e;
    }

    return $rv;
  }

  public function toFormData() : array|false
  {
    $obj = $this->get();
    if(false !== $obj)
      $obj = (array)$obj;

    return $obj;
  }

  public function toJson($callback = '') : string
  {
    $obj = $this->get();
    $rv = json_encode((array)$obj,JSON_PRETTY_PRINT);
    return empty($callback) ? $rv : sprintf('%s(%s);',$callback,$rv); 
  }

  // implemet __get/__set/__isset/__unset
  public function __get(string $name) : mixed
  {
    $obj = $this->get();
    return $obj->{$name};
  }

  protected $columnChanged = [];
  public function __set(string $name,mixed $value) : void
  {
    $obj = $this->get();
    if(property_exists($obj,$name))
    {
      $obj->{$name} = $value;

      if(array_key_exists($name,$this->columnChanged))
        $this->columnChanged[$name]++;
      else
        $this->columnChanged[$name] = 1;
    }
    else
    {
      DB::SetErrorInfo($name);
      throw new RuntimeException(_('undefined property in stdObject'));
    }
  }

  public function __isset(string $name) : bool
  {
    $obj = $this->get();
    return property_exists($obj,$name) && $obj->{$name} !== NULL;
  }

  public function __unset(string $name) : void
  {
    throw new RuntimeException(_('can not unset property'));
  }

  // properties
  public function entries() : Generator
  {
    foreach($this->getColumns() as $column)
    {
      $value = $this->$column;
      yield [$column,$value];
    }
  }

  public function fromEntries(array ...$entries) : static
  {
    $columns = $this->getColumns(true);
    $hash = array_combine($columns,array_fill(0,count($columns),true));
    $init = [];
    foreach($entries as $entry)
      if($hash[$entry[0]] ?? false)
        $init[$entry[0]] = $entry[1];

    return new static(
      $this->getHandle(),
      $this->getTable(),
      $init,
      true
    );
  }
}
