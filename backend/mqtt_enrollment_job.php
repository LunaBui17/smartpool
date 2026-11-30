<?php
// Host-only CLI. Password output is consumed by the root enrollment service, never logged.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/migration_lib.php';
require_once __DIR__.'/api_core.php';
require_once __DIR__.'/api_hardware.php';
require_once __DIR__.'/api_mqtt_enrollment.php';
require_once __DIR__.'/api_deprovision.php';
$db=null;
try {
    $db=pool_v2_connect();$db->begin_transaction();$action=$argv[1]??'';
    if($action==='--next') {
        $rows=api_query($db,"SELECT e.device_id FROM device_mqtt_enrollments e JOIN devices d ON d.device_id=e.device_id "
            ."JOIN hardware_inventory h ON h.device_id=e.device_id AND h.factory_mac=e.factory_mac "
            ."WHERE e.status='claimed' AND e.token_expires_at>UTC_TIMESTAMP(3) AND d.is_active=1 "
            ."AND NOT EXISTS (SELECT 1 FROM device_delete_jobs j WHERE j.device_id=e.device_id AND j.status<>'deleted') "
            ."ORDER BY e.claimed_at LIMIT 1");
        $job=null;
        if($rows) {
            $device=$rows[0]['device_id'];$registry=api_device($db,$device);
            $record=api_query($db,'SELECT * FROM device_mqtt_enrollments WHERE device_id=? FOR UPDATE','s',array($device));
            $hardware=api_hardware($db,$device);
            if($record&&$record[0]['status']==='claimed'&&(int)$registry['is_active']&&
                $record[0]['token_expires_at']>gmdate('Y-m-d H:i:s')&&api_delete_job($db,$device)===null&&
                $hardware&&$hardware['factory_mac']===$record[0]['factory_mac']) {
                $job=array('device_id'=>$device,'enrollment_id'=>$record[0]['enrollment_id'],
                    'password'=>api_mqtt_unseal($record[0]['password_box']));
            }
        }
        $db->commit();echo api_json(array('job'=>$job)),PHP_EOL;
    } elseif($action==='--ready') {
        $device=$argv[2]??'';$id=$argv[3]??'';
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D',$device)||
            !preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id))throw new RuntimeException('Invalid enrollment');
        $registry=api_device($db,$device);
        $rows=api_query($db,'SELECT status,enrollment_id,factory_mac FROM device_mqtt_enrollments WHERE device_id=? FOR UPDATE','s',array($device));
        $hardware=api_hardware($db,$device);
        if(!$rows||$rows[0]['enrollment_id']!==$id||!in_array($rows[0]['status'],array('claimed','ready'),true)||
            !(int)$registry['is_active']||api_delete_job($db,$device)!==null||!$hardware||
            $rows[0]['factory_mac']!==$hardware['factory_mac'])throw new RuntimeException('Enrollment changed');
        api_query($db,"UPDATE device_mqtt_enrollments SET status='ready',ready_at=UTC_TIMESTAMP(3) WHERE device_id=?",'s',array($device));
        $db->commit();echo api_json(array('ready'=>true)),PHP_EOL;
    } else throw new RuntimeException('Unknown action');
} catch(Throwable $error) {
    if($db){try{$db->rollback();}catch(Throwable $ignored){}}
    fwrite(STDERR,"MQTT enrollment job failed; no secret details logged.\n");exit(1);
} finally {if($db)$db->close();}
