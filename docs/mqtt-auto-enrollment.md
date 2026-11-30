# Cấp account MQTT tự động qua mã kích hoạt riêng

Backend/Pi đã triển khai ngày 18/11/2026: migration 010, API và dịch vụ root đang chạy. Health LAN và Cloudflare trả `schema_runtime=10`; `smartpool-mqtt-enrollment` và lifecycle đều active. Backup tại `/home/qnm/smartpool-v2-rollbacks/mqtt-enrollment-20261118-201143`. Source firmware và web local đã hỗ trợ cơ chế mới và build thành công; vẫn cần nạp firmware và kiểm tra end-to-end trên bo thật.

## Luồng

1. Admin đăng ký ID/MAC, kích hoạt thiết bị. API `issue_mqtt_enrollment` tạo một mã kích hoạt 64 hex riêng cho thiết bị, hết hạn sau 1 giờ. Mã chỉ trả trong response lần này, không lưu dạng thô trong database. Mật khẩu MQTT riêng được mã hóa AES-256-GCM trong database bằng `POOL_MQTT_PROVISION_KEY` private của Pi.
2. Admin cấp mã kích hoạt cho ESP qua AP local trên bo đúng MAC. Firmware lưu mã tạm trong NVS, không nhúng mã vào binary và không log.
3. ESP dùng HTTPS, header `X-Pool-Device-Key` (khóa HTTP chung) và body `device_id`, `factory_mac`, `enrollment_token` gọi `get_mqtt_enrollment`. API kiểm tra cả khóa chung, mapping ID/MAC, active và mã riêng; trạng thái đầu là `claimed`.
4. Dịch vụ root `smartpool-mqtt-enrollment` lấy job qua PHP CLI, gọi `mqtt-admin.py enroll-device` bằng mật khẩu qua stdin. Mosquitto tạo/cập nhật account và ACL đúng ID; công cụ khởi động lại broker để ngắt phiên cũ. Dịch vụ chỉ đặt trạng thái `ready` sau khi lệnh broker thành công. Lỗi được thử lại với **cùng** mật khẩu, tránh đổi mật khẩu giữa các lần retry.
5. ESP poll `get_mqtt_enrollment` đến `ready`; response có `mqtt_username` và `mqtt_password` riêng. ESP commit mật khẩu vào NVS, rồi gọi `ack_mqtt_enrollment`. API xóa bản mật khẩu mã hóa khỏi database; server giữ trạng thái `installed` cho ACK lặp. Sau đó ESP kết nối MQTT. Bước ACK là báo cáo của ESP, không chứng minh độc lập dữ liệu flash.

## API mới

Bearer admin:

```json
{"action":"issue_mqtt_enrollment","device_id":"SmartPool"}
```

Response có `enrollment_id`, `enrollment_token`, `expires_in=3600`. Không đưa token vào chat, ảnh, Postman export hoặc log. Nếu mã hết hạn, admin có thể cấp lại; một mã còn hạn chưa hoàn tất trả 409. Thiết bị phải active, đã gắn MAC và không chờ xóa.

ESP dùng HTTPS và header khóa HTTP chung:

```json
{"action":"get_mqtt_enrollment","device_id":"SmartPool","factory_mac":"<MAC_goc>","enrollment_token":"<ma_kich_hoat>"}
```

Khi `enrollment_status=claimed`, chờ rồi gọi lại. Khi `ready`, chỉ lúc đó response mới có username/password MQTT. Sau NVS commit:

```json
{"action":"ack_mqtt_enrollment","device_id":"SmartPool","factory_mac":"<MAC_goc>","enrollment_token":"<ma_kich_hoat>"}
```

Không dùng HTTP URL nội bộ không mã hóa để nhận mật khẩu MQTT. Cloudflare HTTPS hiện kết thúc TLS tại tunnel; đoạn tunnel → API chạy trong Docker network. Cần kiểm tra certificate/time trên ESP trước khi gửi token/nhận password.

### Bootstrap qua app Android

App admin có thể mở **Thiết lập ESP và MQTT tự động** cho thiết bị đã active và
gắn MAC. App đọc `/api/config` và `/api/status` của ESP qua IP LAN, đối chiếu
MAC/ID, xin `issue_mqtt_enrollment`, rồi POST
`/api/config/mqtt/bootstrap` đến ESP với `device_id`, `device_key`,
`http_api_url`, `mqtt_broker`, `enrollment_token`. ESP yêu cầu Wi-Fi và đồng hồ
đã sẵn sàng, dùng HTTPS và khóa HTTP được gửi để gọi
`get_mqtt_enrollment` trước khi lưu NVS. Chỉ khi backend xác nhận mã, ID và MAC
ESP mới commit cấu hình rồi reboot. Luồng này không dùng mã ghép nối Serial;
mã tạm 64 hex do backend cấp và khóa HTTP hợp lệ là bằng chứng cấp quyền.
Backend chỉ lưu hash khóa HTTP chung, nên admin vẫn cần nhập khóa khi app cấu
hình bo mới. HTTP giữa app và ESP trên LAN truyền mã tạm/khóa dưới dạng rõ;
chỉ dùng Wi-Fi quản trị tin cậy. Luồng web local thủ công vẫn dùng mã Serial
đối với truy cập qua IP LAN.

## Tương thích và triển khai

- Migration `010_mqtt_enrollment.sql` chỉ thêm bảng mới. `activate-control-worker.sh` tạo khóa mã hóa private trong `.env` nếu chưa có, build API, migrate rồi cài dịch vụ enrollment. Không thay/rotate khóa này sau khi có job chưa ACK; mất khóa sẽ khiến mật khẩu đang mã hóa không đọc lại được.
- Trình tự khi có cửa sổ triển khai: backup DB, `.env` và volume `smartpool-v2_mqtt-auth`; đồng bộ source bằng `send-to-pi.ps1`; chạy `sudo bash activate-control-worker.sh` trong `~/smartpool-v2/deploy/raspberry-pi-v2`; kiểm tra health `schema_runtime=10`, `systemctl status smartpool-mqtt-enrollment.service` và chỉ thử với fixture. Không chạy Postman có token thật trước khi firmware fixture sẵn sàng.
- Dịch vụ root có quyền Docker; PHP web không có Docker socket hoặc shell quản trị broker. Secret không nằm trong argv, stdout dịch vụ, audit hay response `get_device_config` thường. `mqtt-admin.py policy-refresh` giữ password hash từng bo.
- Account cũ có thể vẫn dùng mật khẩu MQTT theo nhóm. Account cấp theo luồng mới dùng password riêng, nhưng chưa thể coi toàn broker đã cách ly cho đến khi chuyển hết account cũ.
- Xóa device theo runtime 009 vẫn thu hồi account. `device_mqtt_enrollments` bị xóa theo FK khi registry bị xóa.
- Firmware lưu token trong NVS theo Device ID, chỉ nhận token qua AP local, chỉ gửi token/nhận mật khẩu qua API HTTPS sau khi đồng hồ đã sẵn sàng. ESP giữ token qua lần khởi động lại, retry khi API/broker chưa sẵn sàng, commit tài khoản MQTT vào NVS trước ACK, xóa token sau ACK rồi tự khởi động lại. `/api/config` chỉ trả trạng thái, không trả token hay mật khẩu. Nếu mã hết hạn hoặc bị từ chối, admin cấp mã mới và nhập lại trên AP.
- Trên web local, cấu hình URL API HTTPS, cấp ID/khóa HTTP và Wi-Fi; sau đó kết nối AP của ESP, mở `http://192.168.4.1`, đặt broker TLS trong ô MQTT và nhập mã ở phần “Cấp tài khoản MQTT tự động”. Nút kích hoạt lưu broker cùng token, không cần biết mật khẩu MQTT trước. Android hiện chưa có UI cấp mã; admin có thể dùng API/Postman riêng. Cần kiểm tra end-to-end trên bo thật trước khi sử dụng thực tế.

Kiểm tra trước deploy: backup DB/`.env`/MQTT auth volume; lint PHP/Python/shell; migrate trên bản thử; thử token sai/hết hạn/ID-MAC sai, hai thiết bị, retry khi broker lỗi, ACK lặp, policy-refresh, xóa device đang có job và lỗi mất điện giữa nhận mật khẩu/NVS commit. Không dùng bo gắn tải thật cho các thử nghiệm này.
