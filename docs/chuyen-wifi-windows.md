# Chuyển SmartPool sang Wi-Fi mới khi XAMPP và MQTT chạy trên laptop Windows

Quy trình này áp dụng khi laptop Windows chạy XAMPP và Mosquitto trực tiếp, ESP và điện thoại cùng kết nối Wi-Fi mới. Địa chỉ IP LAN được nhập thủ công mỗi khi mạng cấp IP khác. Không cần nạp lại firmware để đổi SSID, URL API hoặc broker đã lưu trên ESP.

## 1. Lấy IP mới và kiểm tra dịch vụ trên laptop

1. Kết nối laptop vào Wi-Fi mới. Mở PowerShell và chạy `ipconfig`. Ghi **IPv4 Address** của card Wi-Fi, ví dụ `192.168.1.25`. Không dùng Default Gateway, `127.0.0.1` hoặc IP AP `192.168.4.1` của ESP làm IP laptop.
2. Mở XAMPP Control Panel, khởi động **Apache** và **MySQL**. Giữ backend tại `htdocs/pool_api/pool_api.php` hoặc thay đường dẫn trong các bước sau cho đúng nơi đã cài.
3. Khởi động Mosquitto bằng cấu hình đang dùng trên Windows. File mẫu `mqtt-broker/mosquitto.conf` của repo nghe TCP cổng **1767** trên mọi địa chỉ và cho phép anonymous; nếu bạn đã dùng cấu hình/cổng khác thì dùng cổng thực tế. Trong PowerShell chạy `Get-NetTCPConnection -State Listen -LocalPort 80,1767` để xác nhận dịch vụ đang nghe.
4. Đặt mạng Windows thành **Private** và cho phép Apache, Mosquitto hoặc các cổng tương ứng qua Windows Firewall trên profile Private. Từ điện thoại cùng Wi-Fi, mở `http://IP-LAPTOP/pool_api/pool_api.php?action=health`. Phải nhận JSON có `status: success` và `api_version: 2`.

Ghi lại hai địa chỉ sẽ dùng nếu chạy đúng cấu hình mẫu:

```text
API:    http://IP-LAPTOP/pool_api/pool_api.php
MQTT:   mqtt://IP-LAPTOP:1767
```

`mqtt://` và `http://` qua LAN không mã hóa. Chỉ dùng trên mạng tin cậy. Nếu đã cấu hình HTTPS/MQTTS với chứng chỉ được ESP tin cậy, giữ URI TLS tương ứng; không thay bằng IP trần nếu chứng chỉ không hợp lệ cho IP đó.

## 2. Chuyển ESP sang Wi-Fi mới

1. Kết nối điện thoại hoặc laptop vào AP `SmartPool-Setup-XXXXXX` của đúng ESP, mở `http://192.168.4.1`. AP vẫn có thể dùng khi ESP mất kết nối router.
2. Trong **Thiết bị, MQTT & HTTP**, lưu **URL API nhận dữ liệu** bằng địa chỉ API của laptop ở trên.
3. Lưu broker MQTT bằng `mqtt://IP-LAPTOP:1767` nếu đang dùng listener mẫu; giữ trống ô mật khẩu khi ESP đã lưu mật khẩu. Nếu ESP chưa có mật khẩu, nhập mật khẩu MQTT đang dùng. ESP sẽ khởi động lại sau khi lưu broker; kết nối lại AP và mở trang lần nữa.
4. Ở phần Wi-Fi, chọn SSID mới và nhập mật khẩu mới. Lưu và chờ trạng thái Wi-Fi nhà kết nối. Ghi lại **IP LAN mới của ESP** hiển thị trên trang trạng thái.
5. Nếu cấu hình qua **IP LAN của ESP** thay vì AP, nhập mã `LAN setup code` 32 ký tự được in trên Serial khi ESP khởi động. Mã đổi sau mỗi lần khởi động. App và local web đều yêu cầu mã này khi lưu MQTT hoặc HTTP qua LAN.

## 3. Cập nhật app

1. Cho điện thoại kết nối Wi-Fi mới. Ở màn hình đăng nhập, dùng **Cấu hình API** để nhập `http://IP-LAPTOP/pool_api/pool_api.php`, rồi đăng nhập lại. Đây là URL của **app**, không tự đổi URL đã lưu trên ESP.
2. Mở Settings của thiết bị đúng ID. Nhập **IP LAN mới của ESP** ở ô IP ESP và nhấn **Đọc lại cấu hình từ ESP**. App đối chiếu `device_id` trước khi hiển thị hoặc lưu để tránh ghi nhầm bo.
3. Nếu cần đổi URL hoặc broker thêm lần nữa, nhập mã LAN từ Serial, sửa giá trị rồi nhấn nút Lưu tương ứng. Khi truy cập ESP qua AP `192.168.4.1`, không cần mã LAN. Mật khẩu MQTT đã lưu không được đọc lại; để trống để giữ nguyên.

## 4. Xác nhận sau khi chuyển

- Mở `http://IP-LAPTOP/pool_api/pool_api.php?action=health` trên điện thoại: API phải trả thành công.
- Mở `http://IP-ESP/api/status`: kiểm tra `wifi_connected`, `mqtt_connected`, trạng thái HTTP và IP Wi-Fi mới.
- Mở `http://IP-ESP/api/config` hoặc nhấn **Đọc lại cấu hình từ ESP** trong app: `http_api_url` và `mqtt_broker` phải chứa IP laptop mới.
- Kiểm tra XAMPP nhận dữ liệu mới và broker nhận kết nối ESP. Nếu MQTT không kết nối, kiểm tra listener/cổng, firewall, tài khoản và URI; nếu HTTP lỗi, kiểm tra URL API, Apache/MySQL và firewall.

Nếu đổi Wi-Fi lần nữa và IP laptop thay đổi, lặp lại việc cập nhật **URL API trên ESP**, **broker trên ESP** và **URL API đăng nhập của app**. Nếu IP ESP thay đổi, nhập IP ESP mới trong Settings của app. Có thể đặt DHCP reservation trên router để giảm số lần đổi IP, nhưng quy trình vẫn dùng được khi nhập IP thủ công.

**Giới hạn của bản v2:** XAMPP và Mosquitto đơn lẻ chưa tự chạy `control-worker` của deployment Pi. ESP có thể kết nối broker và gửi trạng thái, nhưng điều khiển bơm từ xa qua API v2 cần worker tương ứng đang chạy và kết nối broker. Luồng cấp tài khoản MQTT tự động hiện yêu cầu API HTTPS và broker TLS; với các địa chỉ HTTP/MQTT LAN ở trên, dùng cấu hình MQTT thủ công trên ESP.
