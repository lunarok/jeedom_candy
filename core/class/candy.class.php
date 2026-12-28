<?php

/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/* * ***************************Includes********************************* */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

class candy extends eqLogic {
	public static function cron5() {
		$eqLogics = eqLogic::byType('candy', true);
		foreach ($eqLogics as $eqLogic) {
			log::add('candy', 'debug', 'cron5 ' . $eqLogic->getHumanName());
			$eqLogic->refresh();
		}
	}

	public function postSave() {
		log::add('candy', 'debug', 'postSave');
		$cmdtest = $this->getCmd(null, 'online');
		if (!is_object($cmdtest)) {
			$cmd = new candyCmd();
			$cmd->setName('Online');
			$cmd->setEqLogic_id($this->id);
			$cmd->setEqType('candy');
			$cmd->setLogicalId('online');
			$cmd->setType('info');
			$cmd->setSubType('binary');
			$cmd->save();
		}
		$cmdtest = $this->getCmd(null, 'action');
		if (!is_object($cmdtest)) {
			$cmd = new candyCmd();
			$cmd->setName('Commande');
			$cmd->setEqLogic_id($this->id);
			$cmd->setEqType('candy');
			$cmd->setLogicalId('action');
			$cmd->setType('action');
			$cmd->setSubType('message');
			$cmd->setDisplay('message_disable',1);
			$cmd->setDisplay('title_placeholder',"Commande à envoyer");
			$cmd->save();
		}
		$this->refresh();
	}

	public function refresh() {
		$this->apiStatus();
	}

	public function apiKey() {
		log::add('candy', 'debug', 'getKey');
		if ($this->getConfiguration('key', '0000') == '0000') {
			$result = $this->sendCommand('key');
			if ($result == '') {
				return;
			}
			$this->setConfiguration('key', $result);
			$this->save();
		}
	}

	public function apiStatus() {
		log::add('candy', 'debug', 'getStatus');
		if (trim($this->getConfiguration('key', '0000')) == '0000') {
			log::add('candy', 'debug', 'key not registered');
			return;
		}
		$result = $this->sendCommand('status');
		if ($result != '') {
			log::add('candy', 'debug', 'content find');
			$array = json_decode($result,true);
			if (!is_array($array) || count($array) == 0 || !is_array(reset($array))) {
				log::add('candy', 'debug', 'invalid status');
				return;
			}
			foreach (reset($array) as $key => $value) {
				if (is_array($value)) {
					$value = json_encode($value);
				}
				log::add('candy', 'debug', 'info : ' . $key . ' ' . $value);
				$this->checkCmd($key);
				$this->checkAndUpdateCmd($key, $value);
			}
		}
	}

	public function checkCmd($_cmd) {
		log::add('candy', 'debug', 'checkCmd ' . $_cmd);
		$cmdtest = $this->getCmd(null, $_cmd);
		if (!is_object($cmdtest)) {
			$cmd = new candyCmd();
			$cmd->setName('Status ' . $_cmd);
			$cmd->setEqLogic_id($this->id);
			$cmd->setEqType('candy');
			$cmd->setLogicalId($_cmd);
			$cmd->setType('info');
			$cmd->setSubType('string');
			$cmd->save();
		}
	}

	/**
	 * Protège un argument de ligne de commande.
	 * escapeshellarg() n'est pas utilisé car, selon la locale du serveur, il supprime les caractères accentués.
	 */
	public static function shellArg($_value) {
		return "'" . str_replace(array("\0", "'"), array('', "'\\''"), (string) $_value) . "'";
	}

	public function sendCommand($_key) {
			log::add('candy', 'debug', 'sendCommand');
			exec('ping -c 1 ' . self::shellArg($this->getConfiguration('ip')), $output, $return_var);
			log::add('candy', 'debug', 'ping result : ' . $return_var);
			if ($return_var != 0) {
				$this->checkAndUpdateCmd('online', 0);
				log::add('candy', 'debug', 'notOnline');
				return '';
			} else {
				$this->checkAndUpdateCmd('online', 1);
				if (in_array($_key, array("key", "status", "stats")))  {
					$cmd = 'python3 ' . realpath(dirname(__FILE__) . '/../../resources') . '/candy.py ' . self::shellArg($this->getConfiguration('ip')) . ' ' . self::shellArg(trim($this->getConfiguration('key', '0000'))) . ' ' . self::shellArg($_key) . ' 2> /dev/null';
				} else {
					$cmd = 'python3 ' . realpath(dirname(__FILE__) . '/../../resources') . '/candyAct.py ' . self::shellArg($this->getConfiguration('ip')) . ' ' . self::shellArg(trim($this->getConfiguration('key', '0000'))) . ' ' . self::shellArg($_key) . ' 2> /dev/null';
				}
				$result = shell_exec($cmd);
				log::add('candy', 'debug', 'Cmd : ' . $_key);
				log::add('candy', 'debug', 'Result : ' . $result);
				return $result;
			}
	}

}

class candyCmd extends cmd {
	public function execute($_options = null) {
			if ($this->getType() == 'action') {
				$eqLogic = $this->getEqLogic();
				if ($this->getLogicalId() == 'refresh') {
					$eqLogic->refresh();
					return;
				}
				// les guillemets autour de la commande étaient nécessaires avec les anciennes versions du plugin
				$eqLogic->sendCommand(trim($_options['title'], "\"' "));
			}
		}
}
?>
