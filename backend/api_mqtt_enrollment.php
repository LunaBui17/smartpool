<?php
// MQTT enrollment requires both the fleet HTTP key and a per-device, one-time token.
function api_mqtt_box_key() {
    $hex=getenv('POOL_MQTT_PROVISION_KEY');
    if(!is_string($hex)||!preg_match('/^[a-f0-9]{64}$/D',$hex))throw new RuntimeException('MQTT enrollment key unavailable');
    return hex2bin($hex);
}
function api_mqtt_seal($password) {
    $nonce=random_bytes(12);$tag='';
    $cipher=openssl_encrypt($password,'aes-256-gcm',api_mqtt_box_key(),OPENSSL_RAW_DATA,$nonce,$tag);
    if($cipher===false)throw new RuntimeException('MQTT enrollment encryption failed');
    return base64_encode($nonce.$tag.$cipher);
}
function api_mqtt_unseal($box) {
    $raw=base64_decode($box,true);
    if($raw===false||strlen($raw)<29)throw new RuntimeException('Invalid MQTT enrollment box');
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',api_mqtt_box_key(),OPENSSL_RAW_DATA,
        substr($raw,0,12),substr($raw,12,16));
    if(!is_string($plain)||!preg_match('/^[a-f0-9]{64}$/D',$plain))throw new RuntimeException('Invalid MQTT enrollment password');
    return $plain;
}
function api_issue_mqtt_enrollment($db,$user,$data) {
    api_admin($user);$device=api_id($data);$row=api_device($db,$device);
    if(!(int)$row['is_active']||api_delete_job($db,$device)!==null)api_fail(409,'Thiết bị phải active và không chờ xóa');
    $hardware=api_hardware($db,$device);
    if(!$hardware)api_fail(409,'Cần gắn MAC gốc trước khi cấp MQTT');
    $existing=api_query($db,'SELECT status,token_expires_at FROM device_mqtt_enrollments WHERE device_id=? FOR UPDATE','s',array($device));
    if($existing&&in_array($existing[0]['status'],array('claimed','ready'),true)&&
        $existing[0]['token_expires_at']>gmdate('Y-m-d H:i:s'))
        api_fail(409,'ESP đang sử dụng mã MQTT; chờ hoàn tất hoặc mã hết hạn');
    $id=api_uuid();$token=bin2hex(random_bytes(32));$password=bin2hex(random_bytes(32));
    $box=api_mqtt_seal($password);
    api_query($db,"INSERT INTO device_mqtt_enrollments(device_id,enrollment_id,factory_mac,token_hash,token_expires_at,password_box,status,issued_by) "
        ."VALUES (?,?,?,?,TIMESTAMPADD(HOUR,1,UTC_TIMESTAMP(3)),?,'issued',?) ON DUPLICATE KEY UPDATE "
        ."enrollment_id=VALUES(enrollment_id),factory_mac=VALUES(factory_mac),token_hash=VALUES(token_hash),"
        ."token_expires_at=VALUES(token_expires_at),password_box=VALUES(password_box),status='issued',issued_by=VALUES(issued_by),"
        ."issued_at=UTC_TIMESTAMP(3),claimed_at=NULL,ready_at=NULL",
        'sssssi',array($device,$id,$hardware['factory_mac'],hash('sha256',$token),$box,$user['id']));
    api_log($db,$user,$device,'mqtt_enrollment_issued',array('enrollment_id'=>$id,'factory_mac'=>$hardware['factory_mac']));
    return array('device_id'=>$device,'enrollment_id'=>$id,'enrollment_token'=>$token,'expires_in'=>3600);
}
function api_device_mqtt_enrollment($db,$device,$action,$data) {
    $token=api_text($data,'enrollment_token',64,'/^[a-f0-9]{64}$/D');
    $row=api_query($db,'SELECT * FROM device_mqtt_enrollments WHERE device_id=? FOR UPDATE','s',array($device));
    if(!$row||!hash_equals($row[0]['token_hash'],hash('sha256',$token)))api_fail(401,'Mã kích hoạt MQTT không hợp lệ');
    $row=$row[0];
    if($row['factory_mac']!==api_factory_mac($data))api_fail(409,'MAC gốc của mã kích hoạt không khớp');
    if($action==='ack_mqtt_enrollment') {
        if(!in_array($row['status'],array('ready','installed'),true))api_fail(409,'Account MQTT chưa sẵn sàng');
        if($row['status']==='ready')api_query($db,"UPDATE device_mqtt_enrollments SET status='installed',password_box=NULL WHERE device_id=?",'s',array($device));
        return array('device_id'=>$device,'mqtt_installed'=>true);
    }
    if($row['status']==='installed')return array('device_id'=>$device,'enrollment_status'=>'installed');
    if($row['token_expires_at']<=gmdate('Y-m-d H:i:s'))api_fail(410,'Mã kích hoạt MQTT đã hết hạn');
    if($row['status']==='issued') {
        api_query($db,"UPDATE device_mqtt_enrollments SET status='claimed',claimed_at=UTC_TIMESTAMP(3) WHERE device_id=?",'s',array($device));
        $row['status']='claimed';
    }
    $reply=array('device_id'=>$device,'enrollment_status'=>$row['status'],'enrollment_id'=>$row['enrollment_id']);
    if($row['status']==='ready') {
        $reply['mqtt_username']=$device;
        $reply['mqtt_password']=api_mqtt_unseal($row['password_box']);
    }
    return $reply;
}
