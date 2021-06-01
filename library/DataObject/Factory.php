<?php

namespace DataObject;

use Laminas\Db\Adapter\Adapter,
	Laminas\Db\Sql\Expression,
	Laminas\Db\Sql\Delete,
	Laminas\Db\Sql\Insert,
	Laminas\Db\Sql\Select,
	Laminas\Db\Sql\Sql,
	Laminas\Db\Sql\Update,
	Laminas\Db\Sql\Where;

/**
 * Abstract class using to create factory for models
 *
 * @license		New BSD License
 * @author		Mateusz Juściński, Mateusz Kohut, Daniel Kózka
 */
abstract class Factory
{
	/**
	 * Default option for count select query
	 *
	 * @var string
	 */
	const OPT_COUNT_SELECT = 'countSelect';

	/**
	 * Instance of db adapter
	 *
	 * @var Adapter
	 */
	static protected $oDb = null;

	/**
	 * Primary key name
	 *
	 * @var string
	 */
	private $sPrimaryKey;

	/**
	 * Table name
	 *
	 * @var string
	 */
	private $sTableName;

	/**
	 * Table fields names
	 *
	 * @var	array
	 */
	private $aFields = [];

	/**
	 * Sets DB connection
	 *
	 * @param	Adapter		$oDb	DB connection
	 * @throws	Exception
	 * @return	void
	 */
	static public function setConnection(Adapter $oDb)
	{
		if(self::$oDb !== null)
		{
			throw new Exception('DataObject was initialised!');
		}

		self::$oDb = $oDb;
	}

	/**
	 * Gets DB connection
	 *
	 * @throws	Exception
	 * @return	Adapter
	 */
	static public function getConnection()
	{
		if(self::$oDb === null)
		{
			throw new Exception('DataObject is not initialised!');
		}

		return self::$oDb;
	}

	/**
	 * Data object structure initialisation
	 *
	 * @param	string	$sTable		table name
	 * @param	array	$aPrimary	primary key definition
	 * @param	array	$aFields	fields definition
	 */
	public function __construct($sTable, $sPrimary, array $aFields)
	{
		$this->sTableName	= $sTable;
		$this->sPrimaryKey	= $sPrimary;
		$this->aFields		= $aFields;
	}

// factory method

	/**
	 * Returns an array of objects with specified ID
	 *
	 * @param	array	$aIds		array with ID/IDs
	 * @param	array	$aOrder		array with order definition
	 * @param	mixed	$mOption	additional options for getSelect
	 * @return	array
	 */
	public function getFromIds(array $aIds, array $aOrder = array(), $mOption = null)
	{
		if(empty($aIds))
		{
			return [];
		}

		$oSelect = $this->getSelect(['*'], $mOption)
						->where($this->getPrimaryWhere($aIds));

		if(!empty($aOrder))
		{
			$oSelect->order($aOrder);
		}

		return $this->createList($oSelect, $mOption);
	}

	/**
	 * Returns an array of object that matches the given condition
	 *
	 * @param	Zend/Db/Sql/Where|array	$mWhere		where statement
	 * @param	array					$aOrder		array with ordering options
	 * @param	mixed					$mOption	additional options
	 */
	public function getFromWhere($mWhere, array $aOrder = array(), $mOption = null)
	{
		$oSelect = $this->getSelect(['*'], $mOption)->where($mWhere);

		if(!empty($aOrder))
		{
			$oSelect->order($aOrder);
		}

		return $this->createList($oSelect, $mOption);
	}

	/**
	 * Returns a single object with the specified ID
	 *
	 * @param	mixed	$mId		specific key value or an array (<field> => <value>)
	 * @param	mixed	$mOption	optional parameters
	 * @return	Core_DataObject
	 */
	public function getOne($mId, $mOption = null)
	{
		$oSelect = $this->getSelect(['*'], $mOption)
						->where($this->getPrimaryWhere($mId));

		$aResult = $this->createList($oSelect, $mOption);

		if(!isset($aResult[0]))
		{
			throw new Exception('The object with the specified ID does not exist');
		}

		return $aResult[0];
	}

	/**
	 * Returns one page for paginator
	 *
	 * @param	int								$iPage		page number
	 * @param	int								$iCount		number of results per page
	 * @param	array							$aOrder		array with order definition
	 * @param	string|Core_DataObject_Wheret	$oWhere		where string or Where object
	 * @param	mixed							$mOption	optional parameters
	 * @return	array
	 */
	public function getPage($iPage, $iCount, array $aOrder = [], Where $oWhere = null,
							$mOption = null)
	{
		$oSelect = $this->getSelect(['*'], $mOption)
						->limit((int) $iCount)
						->offset((int) ($iPage - 1) * $iCount);

		// adds order
		if(!empty($aOrder))
		{
			$oSelect->order($aOrder);
		}

		// adds where
		if($oWhere !== null)
		{
			$oSelect->where($oWhere);
		}

		return $this->createList($oSelect, $mOption);
	}

	/**
	 * Returns a paginator set on a particular page
	 *
	 * @param	int		$iPage		page number
	 * @param	int		$iCount		number of results per page
	 * @param	array	$aOrder		array with order definition
	 * @param	Where	$oWhere		where string or Where object
	 * @param	mixed	$mOption	optional parameters sended to getPage()
	 * @return	\Laminas\Paginator\Paginator
	 */
	public function getPaginator($iPage, $iCount, array $aOrder = [], Where $oWhere = null, $mOption = null)
	{
		$oSelect = $this->getCountSelect($mOption);

		if(!empty($oWhere))
		{
			$oSelect->where($oWhere);
		}

		$oInterface = new Paginator\Adapter($this, $oSelect, $mOption);

		if(!empty($aOrder))
		{
			$oInterface->setOrder($aOrder);
		}

		if(!empty($oWhere))
		{
			$oInterface->setWhere($oWhere);
		}

		return (new \Laminas\Paginator\Paginator($oInterface))
						->setCurrentPageNumber($iPage)
						->setItemCountPerPage($iCount);
	}

// object manipulation methods

	/**
	 * Delete object with given ID
	 *
	 * @param	DataObject $oModel	DataObject instance to delete
	 * @throws	\RuntimeException
	 * @return	void
	 */
	public function delete(DataObject $oModel)
	{
		$this->_delete($oModel->getPrimaryField());
	}

	/**
	 * Updates
	 *
	 * @param	DataObject $oModel	DataObject instance to save
	 * @return	void
	 */
	public function update(DataObject $oModel)
	{
		if(!$oModel->hasModifiedFields())
		{
			return;
		}

		$this->_update(
			$oModel->getPrimaryField(),
			$oModel->getModifiedFields()
		);
	}

	/**
	 * Perform SQL insert query and returns last inserted ID
	 *
	 * @param	array	$aData	data to save
	 * @return	mixed
	 */
	protected function insert(array $aData)
	{
		$oDb = self::getConnection();

		// przygotowuję zapytanie
		$oInsert = (new Insert())
						->into($this->sTableName)
						->values($aData);

		// uruchamiam zapytanie
		$oDb->query(
			(new Sql($oDb))->getSqlStringForSqlObject($oInsert),
			$oDb::QUERY_MODE_EXECUTE
		);

		return $oDb->getDriver()->getLastGeneratedValue();
	}

	/**
	 * Private delete method
	 *
	 * @param	mixed	$mId	primary value
	 * @throws	Exception
	 * @return	void
	 */
	protected function _delete($mId)
	{
		try
		{
			$oDelete = (new Delete($this->sTableName))
								->where($this->getPrimaryWhere($mId));

			// wykonuje zapytanie
			$oDb = Factory::getConnection();
			$oDb->query(
					(new Sql($oDb))->getSqlStringForSqlObject($oDelete),
					$oDb::QUERY_MODE_EXECUTE
				);
		}
		catch(\Exception $e)
		{
			throw new Exception('Error while deleting data', null, $e);
		}
	}

	/**
	 * Perform SQL select and returns response object
	 *
	 * @param	Select	$oSelect	select definition
	 * @return	\Laminas\Db\ResultSet\ResultSet
	 */
	protected function _select(Select $oSelect)
	{
		$oDb = self::getConnection();

		return $oDb->query(
				(new Sql($oDb))->getSqlStringForSqlObject($oSelect),
				$oDb::QUERY_MODE_EXECUTE
		);
	}

	/**
	 * Private update method
	 *
	 * @param	mixed	$mId	primary value
	 * @param	array	$aData	data to update
	 * @throws	Exception
	 * @return	void
	 */
	protected function _update($mId, array $aData)
	{
		if(empty($aData))
		{
			return;
		}

		try
		{
			$oUpdate = (new Update($this->sTableName))
								->set($aData)
								->where($this->getPrimaryWhere($mId));

			// wykonuje zapytanie
			$oDb = Factory::getConnection();
			$oDb->query(
					(new Sql($oDb))->getSqlStringForSqlObject($oUpdate),
					$oDb::QUERY_MODE_EXECUTE
				);
		}
		catch(\Exception $e)
		{
			throw new Exception('Error while updating data', null, $e);
		}
	}

// additional methods

	/**
	 * Creates an array of objects from the results returned by the database
	 *
	 * @param	Select	$aDbResult	Zend/Db/Sql/Select object
	 * @param	mixed	$mOption	aditional options
	 * @return	array
	 */
	protected function createList(Select $oSelect, $mOption = null)
	{
		$aResult = array();

		foreach($this->_select($oSelect) as $oRow)
		{
			$aResult[] = $this->createObject($oRow->getArrayCopy(), $mOption);
		}

		return $aResult;
	}

	/**
	 * Create object from DB row
	 *
	 * @param	array	$aRow	one row from database
	 * @param	mixed	$mOption	optional parameters
	 * @return	DataObject
	 */
	abstract protected function createObject(array $aRow, $mOption = null);

// SQL helpers methods

	/**
	 * Executes given query
	 *
	 * @param	\Laminas\Db\Sql\SqlInterface	$oQuery		query object
	 * @return	\Laminas\Db\ResultSet\Laminas\Db\ResultSet
	 */
	protected function executeQuery(\Laminas\Db\Sql\SqlInterface $oQuery)
	{
		// wykonuje zapytanie
		$oDb = self::getConnection();

		return $oDb->query(
					(new Sql($oDb))->getSqlStringForSqlObject($oQuery),
					$oDb::QUERY_MODE_EXECUTE
				);
	}

	/**
	 * Returns a Select object for Paginator Count
	 *
	 * @param	mixed	$mOption	additional options
	 * @return	Zend_Db_Select
	 */
	protected function getCountSelect($mOption = null)
	{
		if(empty($mOption))
		{
			$mOption = [];
		}

		$mOption[] = self::OPT_COUNT_SELECT;

		return $this->getSelect(['count' => new Expression('COUNT(*)')], $mOption);
	}

	/**
	 * Returns a Select object
	 *
	 * @param	mixed	$mFields	fields to select
	 * @param	mixed	$mOption	additional options
	 * @return	\Laminas\Db\Sql\Select
	 */
	protected function getSelect(array $aFields = ['*'], $mOption = null)
	{
		if($aFields == ['*'])
		{
			$aFields = $this->aFields;
		}

		return (new Select())
						->from($this->sTableName)
						->columns($aFields);
	}

	/**
	 * Returns SQL WHERE string created for the specified key fields
	 *
	 * @param	mixed	$mId	primary key value
	 * @return	Where|string
	 */
	protected function getPrimaryWhere($mId)
	{
		$oWhere = new Where();
		$sField = $this->sTableName .'.'. $this->sPrimaryKey;

		if(is_array($mId))
		{
			$oWhere->in($sField, $mId);
		}
		else
		{
			$oWhere->equalTo($sField, $mId);
		}


		return $oWhere;
	}

// structure info methods

	/**
	 * Returns DataObject structure
	 *
	 * @return	array
	 */
	protected function getTableFields()
	{
		return $this->aFields;
	}

	/**
	 * Returns primary key name
	 *
	 * @return	string
	 */
	protected function getTableKey()
	{
		return $this->sPrimaryKey;
	}

	/**
	 * Returns table name
	 *
	 * @return	string
	 */
	protected function getTableName()
	{
		return $this->sTableName;
	}
}
