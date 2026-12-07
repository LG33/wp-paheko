<?php

namespace Paheko;

use Paheko\Form;
use KD2\DB\AbstractEntity;
use KD2\DB\Date;
use KD2\ErrorManager;

use DateTime;

class Entity extends AbstractEntity
{
	/**
	 * Entity name (eg. "Accounting transaction")
	 * Entities with no name won't be stored in action logs
	 */
	const NAME = null;

	/**
	 * Entity admin URL
	 */
	const PRIVATE_URL = null;

	/**
	 * @extends
	 */
	public function importForm(?array $source = null): void
	{
		$source ??= $_POST;

		// Set empty status for checkbox that is in the form but not checked
		foreach ($source as $key => $value) {
			if (substr($key, -8) === '_present'
				&& ($checkbox = substr($key, 0, -8))
				&& !array_key_exists($checkbox, $source)) {
				$source[$checkbox] = false;
			}
		}

		parent::importForm($source);
	}

	protected function filterUserValue(string $type, $value, string $key)
	{
		if ($type === 'date'
			|| $type === Date::class
			|| $type === \DateTimeInterface::class
			|| $type === \DateTime::class)
		{
			return Utils::parseDateTime($value, $type, true);
		}

		return parent::filterUserValue($type, $value, $key);
	}

	protected function assert($test, ?string $message = null, int $code = 0): void
	{
		if ($test) {
			return;
		}

		if (null === $message) {
			$backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
			$caller_class = array_pop($backtrace);
			$caller = array_pop($backtrace);
			$message = sprintf('Entity assertion fail from class %s on line %d', $caller_class['class'], $caller['line']);
			throw new \UnexpectedValueException($message);
		}
		else {
			throw new ValidationException($message, $code);
		}
	}

	// Add plugin signals to save/delete
	public function save(bool $selfcheck = true, bool $ignore = false): bool
	{
		if ($this->exists() && !$this->isModified()) {
			return true;
		}

		// We are doing selfcheck here before sending the before event
		if ($selfcheck) {
			$this->beforeSelfCheck();
			$this->selfCheck();
		}

		$data = $this->fireBeforeSaveSignals();

		// If a signal has stopped execution, return true now, don't save
		if (null === $data) {
			return true;
		}

		$r = parent::save(false, $ignore);

		if (!$r) {
			return $r;
		}

		$this->fireAfterSaveSignals($data);
		return $r;
	}

	private function fireBeforeSaveSignals(): ?array
	{
		$name = get_class($this);
		$name = str_replace('Paheko\Entities\\', '', $name);

		$new = $this->exists() ? false : true;
		$entity = $this;
		$params = compact('entity', 'new');

		$signals = [
			// Specific entity signal
			'entity.' . $name . '.save',
			// Generic entity signal
			'entity.save',
		];

		if ($new) {
			$signals[] = 'entity.' . $name . '.create';
			$signals[] = 'entity.create';
		}
		else {
			$signals[] = 'entity.' . $name . '.modify';
			$signals[] = 'entity.modify';
			$params['modified_properties'] = $this->getModifiedProperties();
		}

		foreach ($signals as $signal_name) {
			$signal = Plugins::fire($signal_name . '.before', true, $params);

			if ($signal && $signal->isStopped()) {
				return null;
			}
		}

		$log = $this->getSaveLogData();

		return compact('params', 'signals', 'new', 'log');
	}

	private function fireAfterSaveSignals(array $data): void
	{
		$signals = $data['signals'];
		$params = $data['params'];
		$new = $data['new'];
		$log = $data['log'];

		if ($log) {
			$log['id'] = $this->id();
			Log::add($new ? Log::CREATE : Log::EDIT, $log);
		}

		foreach ($signals as $signal_name) {
			Plugins::fire($signal_name . '.after', false, $params);
		}
	}

	/**
	 * Return data for logging create/edit event in audit log, returns NULL if event should not be logged
	 */
	protected function getSaveLogData(): ?array
	{
		// don't record stuff that doesn't change anything (NAME = NULL when entity is not worth saving in logs)
		if (!$this::NAME) {
			return null;
		}

		return ['entity' => get_class($this)];
	}

	public function saveOnly(array $keys, bool $selfcheck = true, bool $ignore = false): bool
	{
		if (!$this->isModified()) {
			return true;
		}

		// We are doing selfcheck here before sending the before event
		if ($selfcheck) {
			$this->beforeSelfCheck();
			$this->selfCheck();
		}

		$data = $this->fireBeforeSaveSignals();

		// If a signal has stopped execution, return true now, don't save
		if (null === $data) {
			return true;
		}

		$r = parent::saveOnly($keys, true, $ignore);

		if (!$r) {
			return $r;
		}

		$this->fireAfterSaveSignals($data);

		return $r;
	}

	public function delete(): bool
	{
		$type = get_class($this);
		$type = str_replace('Paheko\Entities\\', '', $type);
		$name = 'entity.' . $type . '.delete';

		$id = $this->id();
		$entity = $this;

		// Specific entity signal
		$signal = Plugins::fire($name . '.before', true, compact('entity', 'id'));

		if ($signal && $signal->isStopped()) {
			return true;
		}

		// Generic entity signal
		$signal = Plugins::fire('entity.delete.before', true, compact('entity', 'id'));

		if ($signal && $signal->isStopped()) {
			return true;
		}

		// Find out if we have to log the delete event
		$log = $this->getDeleteLogData();

		// Actually delete the entity
		$success = parent::delete();

		if (null !== $log) {
			Log::add(Log::DELETE, $log);
		}

		Plugins::fire($name . '.after', false, compact('entity', 'success', 'id'));
		Plugins::fire('entity.delete.after', false, compact('entity', 'success', 'id'));

		return $success;
	}

	/**
	 * Return data for logging delete event in audit log, returns NULL if event should not be logged
	 */
	protected function getDeleteLogData(): ?array
	{
		// don't record stuff that doesn't change anything (NAME = NULL when entity is not worth saving in logs)
		if (!$this::NAME) {
			return null;
		}

		return ['entity' => get_class($this), 'id' => $this->id()];
	}
}
