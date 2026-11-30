# Giao thức MQTT Smart Pool hiện tại

Firmware dùng **ESP-IDF**, app Android dùng Paho MQTT. Broker mẫu là Mosquitto chạy trên laptop Windows, nghe TCP cổng `1767` theo [`mqtt-broker/mosquitto.conf`](mqtt-broker/mosquitto.conf). Trên cùng mạng Wi-Fi, app dùng `tcp://IP-LAPTOP:1767`, còn ESP dùng `mqtt://IP-LAPTOP:1767`. Không có broker mặc định trong app hay firmware. Cấu hình mẫu cho phép kết nối không cần tài khoản, nên để trống tên đăng nhập và mật khẩu ở cả hai thiết bị. Nếu tự bật xác thực trên broker, nhập tài khoản phù hợp cho từng thiết bị kết nối.

## Luồng dữ liệu

| Topic | Chiều | Nội dung |
| --- | --- | --- |
| `smartpool/cmd/bom_vao`, `smartpool/cmd/bom_ra` | App → ESP | Payload đúng một ký tự `1` (bật) hoặc `0` (tắt); lệnh bật bơm không được retained |
| `smartpool/cmd/temperature_enabled`, `smartpool/cmd/water_level_enabled` | App → ESP | `1` hoặc `0` để bật/tắt lấy mẫu cảm biến |
| `smartpool/config/thresholds` | App → ESP | `UPDATE_THRESHOLDS`: ngưỡng nhiệt độ, nước ADC raw và `interlock` |
| `smartpool/config/wifi` | App → ESP | `UPDATE_WIFI`: SSID và mật khẩu Wi-Fi router |
| `smartpool/config/device` | App → ESP | `UPDATE_DEVICE`: ID, tên, vị trí thiết bị |
| `smartpool/config/http` | App → ESP | `UPDATE_HTTP`: `api_url` mà ESP dùng để POST dữ liệu |
| `smartpool/config/automation` | App → ESP | `UPDATE_AUTOMATION`: quy tắc cho từng bơm; không retained |
| `smartpool/config` | App → ESP | `CONFIG_UPDATE_ALL`: đồng bộ các phần cấu hình được firmware hỗ trợ |
| `smartpool/cmd/wifi_scan` | App → ESP | `{"cmd":"SCAN_WIFI"}`; không retained |
| `smartpool/status` | ESP → App | Trạng thái thiết bị, relay, cảm biến, cấu hình; retained; LWT báo `online:0` |
| `smartpool/telemetry` | ESP → App | Mẫu đo trực tiếp; không retained |
| `smartpool/ack` | ESP → App | Kết quả cấu hình với `req_id`, `action`, `status` (`SUCCESS`/`ERROR`), `message`; không retained |

ESP đăng ký các topic lệnh và cấu hình ở QoS 1. Trạng thái được broker lưu giữ giúp app nhận giá trị mới nhất sau khi kết nối lại. Lệnh cấu hình cần `timestamp` Unix hợp lệ; dùng `req_id` để ghép ACK với yêu cầu. Giá trị nước trong cấu hình ESP là **ADC raw 0–4095**. App đổi ngưỡng cm sang ADC theo dữ liệu hiệu chuẩn trước khi gửi. Chi tiết trường và kiểm tra dữ liệu xem trong [`pool_mqtt_protocol.c`](esp-firmware/main/pool_mqtt_protocol.c).

## Hai đường cấu hình khác nhau

`smartpool/config` có thể cập nhật Wi-Fi, thông tin thiết bị, ngưỡng và URL HTTP của ESP. Trường `mqtt` trong gói tổng hợp là thông tin phía app; **không đổi broker mà ESP đang kết nối**. Muốn đổi broker, tên đăng nhập hoặc mật khẩu trên ESP, dùng web local hoặc `POST /api/config/mqtt` theo [README firmware](esp-firmware/README.md). Thay broker khiến ESP khởi động lại. URL HTTP của ESP có thể đổi qua `POST /api/config/http` hoặc topic `smartpool/config/http`.

App có URL MQTT và URL XAMPP riêng trong Cài đặt; ESP lưu địa chỉ riêng trong NVS. Nút **Đọc ESP và đồng bộ MQTT cho app** đọc `GET /api/config`, chuyển URI `mqtt://` của ESP sang `tcp://` cho app và lấy tên đăng nhập. API chỉ cho biết `mqtt_password_set`, không trả mật khẩu; nếu broker cần xác thực thì nhập lại mật khẩu trong app. Cấu hình qua MQTT cần app và ESP đã cùng kết nối một broker; khi đổi mạng hoặc broker và mất kênh này, dùng API local hoặc AP `SmartPool-Setup` tại `http://192.168.4.1`.

Xem [README chính](README.md) để cài đặt và chuyển sang Wi-Fi mới. HTTP chỉ dùng cho API PHP/XAMPP và lưu lịch sử; điều khiển bơm từ xa đi qua MQTT.
