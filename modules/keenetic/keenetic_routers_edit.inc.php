<?php
/*
* @version 0.1 (wizard)
*/
  if ($this->owner->name=='panel') {
   $out['CONTROLPANEL']=1;
  }
  $table_name='keenetic_routers';
  $rec=SQLSelectOne("SELECT * FROM $table_name WHERE ID='".(int)$id."'");
  if ($this->tab=='') {
	if ($rec['STATUS'] and $rec['FIRMWARE'] != $rec['NEW_FIRMWARE']) $rec['UPDATE'] = 1;
	$rec['PASSWORD'] = $this->dsCrypt($rec['PASSWORD'], true);
	if ($this->mode=='update') {
		$ok=1;
		$rec['TITLE']=gr('title');
		$rec['ADDRESS']=gr('address');
		$length = strlen($rec['ADDRESS']);
		while(strrpos($rec['ADDRESS'], "/") == $length-1){ //убираем символы "/" в конце
		$rec['ADDRESS']=substr($rec['ADDRESS'], 0, -1);
		$length = strlen($rec['ADDRESS']);
		} 
		while(strpos($rec['ADDRESS'], "/") !== false){ //убираем все до и символы "/" в начале
		$rec['ADDRESS']=substr($rec['ADDRESS'], strpos($rec['ADDRESS'], "/")+1);
		}  
		$rec['LOGIN']=gr('login');
		$rec['PASSWORD']=$this->dsCrypt(gr('password'));
		if (gr('no_update') == 1) $rec['HREF_FW'] = 1;
		else if ($rec['HREF_FW'] == 1) $rec['HREF_FW'] = "";
		if ($rec['TITLE']=='' or $rec['ADDRESS']=='' or $rec['LOGIN']=='' or $rec['PASSWORD']=='') {
		if($rec['TITLE']=='') $out['ERR_ALERT']=$this->t('KEENETIC_ERR_TITLE_REQUIRED', 'Enter device name');
		else if ($rec['ADDRESS']=='') $out['ERR_ALERT']=$this->t('KEENETIC_ERR_ADDRESS_REQUIRED', 'Enter device address');
		else if ($rec['LOGIN']=='') $out['ERR_ALERT']=$this->t('KEENETIC_ERR_LOGIN_REQUIRED', 'Enter username');
		else $out['ERR_ALERT']=$this->t('KEENETIC_ERR_PASSWORD_REQUIRED', 'Enter password');
		$ok=0;
		}
		if(!isset($rec['ID']) and isset(SQLSelectOne("SELECT * FROM $table_name WHERE TITLE='".DBSafe($rec['TITLE'])."'")['ID'])){
			$out['ERR_ALERT']=sprintf($this->t('KEENETIC_ERR_ROUTER_EXISTS', 'A router named "%s" already exists in the system. Choose another name.'), $rec['TITLE']);
			$ok=0;
		}
		if($ok){
			$rec['COOKIES'] = $this->auth($rec['ADDRESS'],$rec['LOGIN'],$rec['PASSWORD']);
			if($rec['COOKIES']){
				$data = $this->getdata($rec,"show",'{"version": {}, "identification": {}, "internet":{"status":{}}}');
				if($data['version']['model'] == "Keenetic") $rec['MODEL'] = $data['version']['device'];
				else $rec['MODEL'] = $data['version']['model'];
				$rec['FIRMWARE'] = $data['version']['release'];
				$rec['NEW_FIRMWARE'] = $rec['FIRMWARE'];
				$rec['SERIAL'] = $data['identification']['serial'];
				$rec['AUTO_REBOOT'] = !empty(gr('reboot')) ? gr('reboot') : 0;
				$rec['REQ_PERIOD'] = !empty(gr('period')) ? gr('period') : 5;
				$rec['STATUS'] = 1;
				$rec['INET_STATUS'] = !empty($data['internet']['status']['internet']) ? $data['internet']['status']['internet'] : 0;
				$rec['UPDATED'] = date('Y-m-d H:i:s');
				$components = explode(",", $data['version']['ndw']['components']);
				foreach($components as $name) {
					if($name == 'mws') $rec['MWS'] = 1;
				}
				addClass($rec['TITLE'], "Keenetic");
			}
			else{
				$ok=0;
				$out['ERR_ALERT']=$this->t('KEENETIC_ERR_INVALID_DATA', 'Invalid credentials or the device is unavailable');
			}
		}
		//UPDATING RECORD
		if ($ok) {
			if (isset($rec['ID'])) {
				//if(isset($rec['HREF_FW']) and $rec['HREF_FW'] !== 0) unset($rec['HREF_FW']);
				if(isset($rec['UPDATE'])) unset($rec['UPDATE']);
					SQLUpdate($table_name, $rec); // update
			} else {
				$new_rec=1;
				$rec['ID']=SQLInsert($table_name, $rec); // adding new record
				$inet['TITLE'] = "Интернет";
				$inet['MAC'] = "0.0.0.0.0.0";
				$inet['IP'] = "0.0.0.0";
				$inet['STATUS'] = !empty($data['internet']['status']['internet']) ? 1 : 0;
				$inet['TYPE_CONNECT'] = 0;
				$inet['REGISTERED'] = 1;
				$inet['ROUTER_ID'] = $rec['ID'];
				$inet['SCRIPT'] ='if(!$status){ //если интернет исчез;
			
}			
else if ($status == 1){ //если интернет есть и активно основное подключение;
			
}			
else if ($status > 1){ //если интернет есть и активно резервное подключение;
			
}';
				$inet['UPDATED'] = date('Y-m-d H:i:s');
				SQLInsert('keenetic_devices', $inet);
			}
			$out['OK']=1;
			setGlobal('cycle_keeneticControl','restart');
		} else {
			$out['ERR']=1;
		}
		$rec['PASSWORD'] = $this->dsCrypt($rec['PASSWORD'], true);
	}
 }
  // Вкладка устройств
  if ($this->tab=='data') {
   //dataset2
   $new_id=0;
   $wol_id = gr('wol_id');
   if ($wol_id) {
    $device = SQLSelectOne('SELECT * FROM keenetic_devices WHERE ID="'.(int)$wol_id.'"');
    $this->wol($device['MAC']);
   }
   $register_id = gr('register_id');
   if ($register_id) {
    $device = SQLSelectOne('SELECT * FROM keenetic_devices WHERE ID="'.(int)$register_id.'"');
	$this->getdata($rec, 'known/host', '{"mac": '.$this->jstr($device['MAC']).', "name": '.$this->jstr($device['TITLE']).'}', 1);
   }
   $delete_id = gr('delete_id');
   if ($delete_id) {
	$device = SQLSelectOne('SELECT * FROM keenetic_devices WHERE ID="'.(int)$delete_id.'"');
	$this->getdata($rec, 'known/host', '{"mac": '.$this->jstr($device['MAC']).', "no": "true"}', 1);
    SQLExec("DELETE FROM keenetic_devices WHERE ID='".(int)$delete_id."'");
   }
   $sortby = gr('sortby');
   if ($sortby) $sort = preg_replace('/[^\w ]/', '', $sortby);
   else $sort = "ID";
   $properties=SQLSelect("SELECT * FROM keenetic_devices WHERE ROUTER_ID='".$rec['ID']."' ORDER BY ".$sort);
   $total=count($properties);
   for($i=0;$i<$total;$i++) {
    if ($properties[$i]['ID']==$new_id) continue;
    if ($this->mode=='update') {
	  $old_title=$properties[$i]['TITLE'];
	  $old_linked_object=$properties[$i]['LINKED_OBJECT'];
      $old_linked_property=$properties[$i]['LINKED_PROPERTY'];
	  global ${'title'.$properties[$i]['ID']};
	  if($properties[$i]['TITLE'] != 'Интернет') $properties[$i]['TITLE']=trim(${'title'.$properties[$i]['ID']});
      global ${'linked_object'.$properties[$i]['ID']};
      $properties[$i]['LINKED_OBJECT']=trim(${'linked_object'.$properties[$i]['ID']});
      global ${'linked_property'.$properties[$i]['ID']};
      $properties[$i]['LINKED_PROPERTY']=trim(${'linked_property'.$properties[$i]['ID']});
      global ${'linked_method'.$properties[$i]['ID']};
      $properties[$i]['LINKED_METHOD']=trim(${'linked_method'.$properties[$i]['ID']});
	  // Если юзер удалил привязанные свойство и метод, но забыл про объект, то очищаем его.
      if ($properties[$i]['LINKED_OBJECT'] != '' && ($properties[$i]['LINKED_PROPERTY'] == '' && $properties[$i]['LINKED_METHOD'] == '')) {
          $properties[$i]['LINKED_OBJECT'] = '';
      }
      SQLUpdate('keenetic_devices', $properties[$i]);
	  if ($old_title != $properties[$i]['TITLE']){
		  $this->getdata($rec, 'known/host', '{"mac": '.$this->jstr($properties[$i]['MAC']).', "name": '.$this->jstr($properties[$i]['TITLE']).'}', 1);
	  }
      if ($old_linked_object && $old_linked_object!=$properties[$i]['LINKED_OBJECT'] || $old_linked_property && $old_linked_property!=$properties[$i]['LINKED_PROPERTY']) {
       removeLinkedProperty($old_linked_object, $old_linked_property, $this->name);
      }
      if ($properties[$i]['LINKED_OBJECT'] && $properties[$i]['LINKED_PROPERTY']) {
       addLinkedProperty($properties[$i]['LINKED_OBJECT'], $properties[$i]['LINKED_PROPERTY'], $this->name);
	   	   //Сразу запишем в свойство текущее значение
	   setGlobal($properties[$i]['LINKED_OBJECT'].".".$properties[$i]['LINKED_PROPERTY'], $properties[$i]['STATUS'], array($this->name=>1), $this->name);
      }
     }
   }
   // names come from the network, escape them for output
   foreach($properties as $k=>$v) foreach(array('TITLE','IP','MAC','ADDRESS','TYPE') as $f) if(isset($v[$f])) $properties[$k][$f] = htmlspecialchars($v[$f]);
   $out['PROPERTIES']=$properties;  
  }
  
  // Вкладка соединения
  if ($this->tab=='cnct') {
   $sortby = gr('sortby');
   if ($sortby) $sort = preg_replace('/[^\w ]/', '', $sortby);
   else $sort = "ID";
   $change = gr('change');
   if ($change) {
	$data = explode(",", $change);
    $this->changeConnection($data[0], $data[1]);
   }
   $properties=SQLSelect("SELECT * FROM keenetic_connections WHERE ROUTER_ID='".$rec['ID']."' ORDER BY ".$sort);
   $total=count($properties);
   for($i=0;$i<$total;$i++) {
    if ($this->mode=='update') {
	  $old_title=$properties[$i]['TITLE'];
	  $old_linked_object=$properties[$i]['LINKED_OBJECT'];
      $old_linked_property=$properties[$i]['LINKED_PROPERTY'];
      global ${'linked_object'.$properties[$i]['ID']};
      $properties[$i]['LINKED_OBJECT']=trim(${'linked_object'.$properties[$i]['ID']});
      global ${'linked_property'.$properties[$i]['ID']};
      $properties[$i]['LINKED_PROPERTY']=trim(${'linked_property'.$properties[$i]['ID']});
      global ${'linked_method'.$properties[$i]['ID']};
      $properties[$i]['LINKED_METHOD']=trim(${'linked_method'.$properties[$i]['ID']});
	  // Если юзер удалил привязанные свойство и метод, но забыл про объект, то очищаем его.
      if ($properties[$i]['LINKED_OBJECT'] != '' && ($properties[$i]['LINKED_PROPERTY'] == '' && $properties[$i]['LINKED_METHOD'] == '')) {
          $properties[$i]['LINKED_OBJECT'] = '';
      }
      SQLUpdate('keenetic_connections', $properties[$i]);
      if ($old_linked_object && $old_linked_object!=$properties[$i]['LINKED_OBJECT'] || $old_linked_property && $old_linked_property!=$properties[$i]['LINKED_PROPERTY']) {
       removeLinkedProperty($old_linked_object, $old_linked_property, $this->name);
      }
      if ($properties[$i]['LINKED_OBJECT'] && $properties[$i]['LINKED_PROPERTY']) {
       addLinkedProperty($properties[$i]['LINKED_OBJECT'], $properties[$i]['LINKED_PROPERTY'], $this->name);
	   //Сразу запишем в свойство текущее значение
	   setGlobal($properties[$i]['LINKED_OBJECT'].".".$properties[$i]['LINKED_PROPERTY'], $properties[$i]['STATUS'], array($this->name=>1), $this->name);
      }
	  $code = gr('code');
	  if($rec['CNCT_SCRIPT'] != $code){
		$rec['CNCT_SCRIPT'] = $code;
		$rec['UPDATED'] = date('Y-m-d H:i:s');
		SQLUpdate('keenetic_routers', $rec);
	  }
     }
   }
   $out['SCRIPT'] = $rec['CNCT_SCRIPT'];
   // names come from the network, escape them for output
   foreach($properties as $k=>$v) foreach(array('TITLE','IP','MAC','ADDRESS','TYPE') as $f) if(isset($v[$f])) $properties[$k][$f] = htmlspecialchars($v[$f]);
   $out['PROPERTIES']=$properties;  
  }
  
  //Настройка DNS
if ($this->tab=='dns') {
	$delete_domain = gr('delete_domain');
	if ($delete_domain) {
		$this->getdata($rec, 'ip/host', '{"domain": '.$this->jstr($delete_domain).', "no": "true"}', 1);
		$this->WriteLog(sprintf($this->t('KEENETIC_LOG_DNS_REMOVED', 'Removed domain from DNS: %s'), $delete_domain));
	}
	if ($this->mode=='update') {
		$ok = 1;
		$domain = gr('title_new');
		$ip = gr('ip_new');
		$resp = $this->getdata($rec, 'ip/host', '{"domain": '.$this->jstr($domain).', "address": '.$this->jstr($ip).'}', 1);
		//print_r($resp);
		if($resp['status']['0']['status'] == "error"){
			$ok = 0;
			$out['ERR']=1;
			$out['ERR_ALERT']=$this->t('KEENETIC_ERR_BAD_IP', 'Invalid IP address');
		}
		$this->WriteLog(sprintf($this->t('KEENETIC_LOG_DNS_ADDED', 'Added domain to DNS: %s %s'), $domain, $ip));
		if($ok) $out['OK']=1;
	}
	$data = $this->getdata($rec, '', '{"show": {"running-config": {}}}');
	$i = 0;
	foreach($data['show']['running-config']['message'] as $value){
		if(strpos($value, "ip host") !== false){
			$var = str_replace('ip host ', '', $value);
			if($var){
				$var = explode(' ', $var);
				$dns[$i]['TITLE'] = $var[0];
				$dns[$i]['IP'] = $var[1];
				$i++;
			}
		}
	}
   $out['DNS']=$dns;
  }
  if (is_array($rec)) {
   foreach($rec as $k=>$v) {
    if (!is_array($v)) {
     $rec[$k]=htmlspecialchars($v);
    }
   }
  }
  outHash($rec, $out);
  //print_r($out);
