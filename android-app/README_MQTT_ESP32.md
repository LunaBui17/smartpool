# MQTT và cấu hình mạng trên Android

Xem [giao thức MQTT hiện tại](../README_MQTT_ESP32.md) để biết topic, payload và ACK. App dùng Mosquitto trên laptop Windows; không có broker được điền sẵn.

Trong màn hình **Cài đặt**, nhập:

| Trường | Giá trị ví dụ |
| --- | --- |
| MQTT của app | `tcp://IP-LAPTOP:1767` |
| XAMPP/API của app | `http://IP-LAPTOP/pool_api/pool_api.php` |
| IP local của ESP | IP router cấp cho ESP, hoặc `192.168.4.1` khi điện thoại kết nối AP `SmartPool-Setup` |
| MQTT của ESP | `mqtt://IP-LAPTOP:1767` |
| XAMPP/API của ESP | `http://IP-LAPTOP/pool_api/pool_api.php` |

Nhập URL API của app ở màn hình đăng nhập khi chưa có phiên. Màn hình Cài đặt lưu địa chỉ riêng của app và gửi địa chỉ của ESP qua HTTP local `POST /api/config/mqtt` và `POST /api/config/http`. App phải truy cập được IP ESP để áp dụng các thay đổi này; lưu MQTT ESP làm ESP khởi động lại. Nút **Đọc ESP và đồng bộ MQTT cho app** lấy broker và tên đăng nhập từ ESP, đổi tiền tố URI cho Paho và kết nối lại app. Mật khẩu MQTT đã lưu trên ESP không được trả về: nếu broker yêu cầu mật khẩu, nhập mật khẩu cho app riêng. Với file Mosquitto mẫu `allow_anonymous true`, để trống cả tên đăng nhập và mật khẩu.

Chỉ thấy MQTT đã kết nối trên **web local ESP** không có nghĩa app đã lưu broker: mỗi thiết bị kết nối có cấu hình riêng. Nếu app báo “chưa cấu hình”, kiểm tra trường MQTT của app, IP laptop sau khi đổi Wi-Fi, và điện thoại có cùng mạng với laptop. Kiểm tra Tường lửa Windows cho cổng `1767`; kiểm tra Apache cổng `80` và URL API riêng. Nút đồng bộ cần IP ESP đúng và ESP đang truy cập được từ điện thoại.

Các nút điều khiển bơm cần app kết nối MQTT và nhận `online:1` từ phiên ESP hiện tại. App đọc dữ liệu lịch sử qua XAMPP; việc app kết nối broker không tự chứng minh API PHP đã hoạt động. Xem [quy trình chuyển Wi-Fi](../README.md#chuyển-sang-mạng-wi-fi-mới) và [README firmware](../esp-firmware/README.md) khi cấu hình lại ESP.
