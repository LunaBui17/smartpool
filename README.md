# Smart Pool

Hệ thống dùng ESP32-S3 để đo nhiệt độ nước bằng DS18B20, đọc cảm biến mực nước dạng analog và điều khiển hai bơm qua relay. Ứng dụng Android và ESP kết nối Mosquitto chạy trên laptop Windows; app đọc dữ liệu qua API PHP trên XAMPP. Khi đổi Wi-Fi, nhập IP laptop mới cho cả app và ESP.

## Sơ đồ đấu nối

Sơ đồ dưới đây dùng **một nguồn 12 V** và hai nhánh hạ áp riêng. Cả hai bơm trong sơ đồ là loại **5 V DC**. Chọn bộ hạ áp và nguồn 12 V theo dòng khởi động thực tế của bơm; nhãn 12 V–2 A của nguồn không cho biết bộ hạ áp 5 V có đủ dòng cho bơm hay không.

```text
                         NGUỒN 12 V
                      +12 V       GND
                        │          │
            ┌───────────┴──────────┴───────────┐
            │                                   │
     Bộ hạ áp A: 12 → 5 V                Bộ hạ áp B: 12 → 5 V
       nhánh cấp bơm                      nhánh điều khiển
            │                                   ├── bo ESP32-S3: chân 5V/VIN (*)
            ├── +5 V → COM1 relay               └── module relay: VCC 5 V (**)
            │             NO1 → (+) bơm 1
            ├── +5 V → COM2 relay
            │             NO2 → (+) bơm 2
            └── GND → (-) của hai bơm

     ESP GPIO15 ───────────────────────────────→ IN1 relay
     ESP GPIO16 ───────────────────────────────→ IN2 relay
     ESP GND    ───────────────────────────────→ GND relay và GND cảm biến

     ESP 3V3 ──┬───────────────────────────────→ VDD DS18B20
               └── điện trở 4,7 kΩ ──┐
     ESP GPIO9 ──────────────────────┴────────→ DQ DS18B20
     ESP GND ──────────────────────────────────→ GND DS18B20

     ESP GPIO10 ←──────────────────────────────── AO cảm biến mực nước
     ESP GND ──────────────────────────────────→ GND cảm biến mực nước
```

(*) Chỉ cấp 5 V vào chân **5V/VIN nếu bo ESP32-S3 của bạn hỗ trợ**. Nếu dùng module ESP32-S3 trần, phải dùng bộ ổn áp 3,3 V phù hợp; không đưa 5 V vào chân 3V3. Không nối 12 V trực tiếp vào ESP, cảm biến hoặc bơm 5 V.

(**) Cấp nguồn cho module relay đúng điện áp ghi trên module. GPIO15 và GPIO16 chỉ điều khiển chân IN; không cấp dòng cho bơm. Firmware hiện chọn **kích mức HIGH**: GPIO HIGH bật relay, GPIO LOW tắt relay. Có thể đổi mức kích trong `menuconfig → Relay Configuration → Relay input active level`. Dùng tiếp điểm **COM–NO** để bơm mặc định tắt khi relay chưa hút. Sau khi nạp firmware, thử đèn relay khi chưa nối bơm: lệnh `0` phải làm đèn tắt, lệnh `1` làm đèn sáng. Nếu không đúng, dừng thử với tải và kiểm tra chốt chọn mức kích cùng điện áp chân IN.

Đường GND của ESP, relay và cảm biến cần chung mốc điện áp. Cho dòng bơm đi trên dây nguồn và dây GND riêng về nhánh cấp bơm, tránh đi qua dây GND của ESP. Nếu cảm biến mực nước được cấp 5 V, phải bảo đảm điện áp tại AO **không vượt 3,3 V** trước khi nối vào GPIO10; dùng mạch chia áp nếu cần. Nếu bo cảm biến hỗ trợ cấp 3,3 V, có thể cấp từ 3V3 của ESP.

| Thiết bị | Chân ESP32-S3 | Ghi chú |
| --- | --- | --- |
| DS18B20 DQ | GPIO9 | Điện trở kéo lên 4,7 kΩ từ DQ đến 3V3 |
| Relay 1 / bơm vào | GPIO15 | IN1, mức kích chọn trong Kconfig |
| Relay 2 / bơm ra | GPIO16 | IN2, mức kích chọn trong Kconfig |
| Cảm biến mực nước AO | GPIO10 | ADC1, tín hiệu tối đa 3,3 V |

DS18B20 có thể cấp VDD bằng 5 V, nhưng dây DQ nối GPIO9 của ESP32-S3 phải được kéo lên **3V3**, không kéo lên 5 V. Nếu dùng module DS18B20 có điện trở kéo lên tích hợp, kiểm tra điện áp DQ khi bus rảnh và vị trí nối điện trở trên module trước khi cắm vào ESP.

## Cấu hình của dự án

Các mục firmware nằm trong `esp-firmware/main/Kconfig.projbuild` và chỉnh bằng `idf.py menuconfig`. `esp-firmware/sdkconfig.defaults` là giá trị mặc định cho cấu hình mới; `esp-firmware/sdkconfig` là cấu hình hiện có trên máy.

| Mục cấu hình | Mặc định | Cấu hình hiện có | Ý nghĩa |
| --- | --- | --- | --- |
| `DS18B20_GPIO` | 9 | 9 | Chân DQ của DS18B20 |
| `DS18B20_MAX_DEVICES` | 2 | 2 | Số cảm biến nhiệt tối đa trên bus |
| `POOL_SENSOR_IDLE_INTERVAL_MS` | 60000 ms | 60000 ms | Chu kỳ lấy mẫu khi cả hai bơm tắt |
| `POOL_SENSOR_PUMP_INTERVAL_MS` | 5000 ms | 5000 ms | Chu kỳ lấy mẫu khi có bơm chạy |
| `WATER_LEVEL_GPIO` | 10 | 10 | Chân ADC đọc mực nước |
| `WATER_LOW_THRESHOLD` | 2000 | 2000 | ADC dưới ngưỡng nghĩa là thiếu nước |
| `RELAY_1_GPIO` / `RELAY_2_GPIO` | 15 / 16 | 15 / 16 | Hai chân điều khiển relay |
| `RELAY_ACTIVE_LEVEL` | HIGH | HIGH | Mức GPIO làm relay hút; có thể đổi sang LOW nếu module cần |
| `POOL_SETUP_AP_SSID` | `SmartPool-Setup` | `SmartPool-Setup` | Tên Wi-Fi cấu hình của ESP |
| `POOL_SETUP_AP_PASSWORD` | `12345678` | `12345678` | Mật khẩu Wi-Fi cấu hình |
| `POOL_API_URL` | Trống | Trống | Nhập URL XAMPP trên app hoặc local web ESP |
| `POOL_MQTT_URI` | Trống | Trống | Nhập `mqtt://IP-LAPTOP:1767` cho ESP qua Cài đặt của app hoặc web local |

Mosquitto mẫu trong `mqtt-broker/mosquitto.conf` nghe cổng TCP 1767 và cho phép kết nối không cần tài khoản. App dùng `tcp://IP-LAPTOP:1767`; ESP dùng `mqtt://IP-LAPTOP:1767`. Hai URI khác tiền tố vì hai thư viện MQTT sử dụng cú pháp khác nhau. Kết nối TCP này không mã hóa, chỉ dùng trong LAN tin cậy. API PHP dùng MySQL tại `localhost`; nếu cấu hình MySQL khác, cập nhật kết nối trong mã máy chủ.

## Cài đặt máy chủ và ứng dụng

1. Khởi động Apache và MySQL trong XAMPP. Với cài đặt mới, nhập `backend/pool_db.sql` bằng phpMyAdmin. Với database hiện có, sao lưu trước rồi chạy `backend/migrate_remove_ph_rename_bom_out_control.sql` đúng một lần để bỏ cột `ph` và đổi tên `van_control`; thao tác này xóa dữ liệu pH đã lưu.
2. Chép backend vào `xampp/htdocs/pool_api/`. Chạy `ipconfig` trên laptop, lấy IPv4 của card Wi-Fi. Trên điện thoại cùng mạng, mở `http://IP-LAPTOP/pool_api/pool_api.php` và kiểm tra API trả về JSON.
3. Tạo admin đầu tiên một lần bằng PHP CLI trên máy chạy MySQL (Windows/XAMPP: `C:\xampp\php\php.exe backend\create_admin.php`). Script chỉ chạy ở CLI, từ chối tạo thêm admin nếu đã có admin, và lưu mật khẩu dạng hash. Đăng nhập app bằng tài khoản đó; vào tab **Người dùng** để quản lý guest. Không có đăng ký công khai hoặc nút tự nâng quyền.
4. Khởi động Mosquitto trên laptop bằng cấu hình cổng 1767; cho phép Apache cổng 80 và Mosquitto cổng 1767 qua Windows Firewall cho mạng Private.
5. Biên dịch/nạp firmware mới và cài APK mới. Trên app, nhập URL XAMPP `http://IP-LAPTOP/pool_api/pool_api.php` ở màn hình đăng nhập. Trong Cài đặt, lưu MQTT cho app bằng `tcp://IP-LAPTOP:1767`.
6. Nhập IP LAN của ESP trong Cài đặt và nhấn **Đọc ESP và đồng bộ MQTT cho app**. Nút này chuyển broker `mqtt://` của ESP sang `tcp://` của app. Lưu broker ESP bằng `mqtt://IP-LAPTOP:1767` và URL XAMPP của ESP bằng cùng URL API ở bước 5. Nếu ESP chưa nối Wi-Fi nhà, kết nối AP `SmartPool-Setup`, nhập IP ESP `192.168.4.1` rồi cấu hình. Nếu broker có mật khẩu, nhập riêng vào app vì ESP không trả mật khẩu đã lưu.

## Chuyển sang mạng Wi-Fi mới

1. Cho laptop Windows kết nối Wi-Fi mới, chạy `ipconfig` và ghi lại **IPv4 Address** của card Wi-Fi đang dùng. Đây là `IP-LAPTOP`; nhập thủ công IP mới ở mọi URL bên dưới. XAMPP và Mosquitto đều chạy trực tiếp trên laptop, không cần Raspberry Pi.
2. Mở bảng điều khiển XAMPP, khởi động Apache và MySQL. Khởi động Mosquitto với [`mqtt-broker/mosquitto.conf`](mqtt-broker/mosquitto.conf), kiểm tra cổng lắng nghe `1767` đang mở. Cho phép Apache TCP `80` và Mosquitto TCP `1767` qua Tường lửa Windows trên mạng riêng. Đảm bảo điện thoại và ESP có thể truy cập laptop qua Wi-Fi mới; một số mạng khách chặn thiết bị giao tiếp với nhau.
3. Từ điện thoại trên cùng Wi-Fi, mở `http://IP-LAPTOP/pool_api/pool_api.php` để kiểm tra API. Địa chỉ này giả định đã chép file PHP vào `C:\xampp\htdocs\pool_api\`. Nếu dùng đường dẫn triển khai khác, nhập đúng URL thật cho cả app và ESP.
4. Kết nối điện thoại với AP **SmartPool-Setup** nếu ESP chưa vào được Wi-Fi mới; mở `http://192.168.4.1` và lưu SSID/mật khẩu Wi-Fi mới. ESP giữ AP để cấu hình local; khi đã vào router, cũng có thể mở web tại IP LAN mới của ESP. Nếu cần, xem IP ESP trong trang web hoặc log UART. Tránh gửi lệnh đổi Wi-Fi qua MQTT cũ khi ESP và laptop đã ở hai mạng khác nhau.
5. Trên web local ESP hoặc trong Cài đặt của app sau khi nhập đúng IP ESP, lưu MQTT của ESP là `mqtt://IP-LAPTOP:1767`, URL HTTP của ESP là `http://IP-LAPTOP/pool_api/pool_api.php`. Lưu MQTT làm ESP khởi động lại; chờ ESP vào Wi-Fi và broker. Mở `/api/status` tại IP ESP để xem `mqtt_state`, `http_state` và mã HTTP gần nhất.
6. Trong app, cập nhật URL XAMPP của app thành `http://IP-LAPTOP/pool_api/pool_api.php` và MQTT của app thành `tcp://IP-LAPTOP:1767`. Có thể nhấn **Đọc ESP và đồng bộ MQTT cho app** nếu ESP đã cấu hình xong và app truy cập được IP ESP. Mật khẩu MQTT không được sao chép từ ESP sang app. Với Mosquitto mẫu không yêu cầu tài khoản, để trống tên đăng nhập và mật khẩu ở cả hai.
7. Kiểm tra app nhận `smartpool/status` với `online:1`, bật/tắt từng bơm và xác nhận dữ liệu mới xuất hiện trong API. Nếu laptop lại nhận IP khác, lặp lại cập nhật ở cả app và ESP; đặt DHCP reservation trên router chỉ là lựa chọn để giảm việc nhập lại.

## Cấu hình Wi-Fi cho ESP

ESP phát mạng **SmartPool-Setup**, mật khẩu mặc định **12345678**, kể cả khi đã kết nối router. Kết nối điện thoại vào mạng đó, mở `http://192.168.4.1`, chọn Wi-Fi từ danh sách quét được hoặc nhập SSID ẩn, rồi điền mật khẩu. ESP lưu thông tin Wi-Fi vào flash và tự kết nối sau những lần khởi động tiếp theo.

ESP duy trì AP cấu hình và web local cả khi đã kết nối Wi-Fi router. Trang web cũng truy cập được bằng IP nội bộ của ESP, được in trong log dưới dạng `Wi-Fi got IP: ...`. Khi router mất kết nối, dùng lại AP `SmartPool-Setup` và `http://192.168.4.1` để sửa thông tin mạng; ESP tiếp tục thử kết nối lại router.

## Dữ liệu, điều khiển và lịch sử

ESP gửi `nhiet_do`, `muc_nuoc` và `muc_nuoc_raw` đến API bằng HTTP POST, đồng thời phát mẫu đo trực tiếp qua MQTT. Ứng dụng Android đọc API mỗi **3 giây** để hiển thị cảm biến và biểu đồ; MQTT dùng để điều khiển bơm và nhận trạng thái relay. `muc_nuoc = 1` khi ADC lớn hơn hoặc bằng `WATER_LOW_THRESHOLD`; `muc_nuoc = 0` khi thấp hơn ngưỡng. Nếu một cảm biến đọc lỗi, ESP không gửi giá trị mới của cảm biến đó trong mẫu hiện tại.

App dùng MQTT cho lệnh bơm và xác nhận trạng thái relay. `GET pool_api.php` trả dữ liệu cảm biến mới nhất, gồm `muc_nuoc_raw`; `GET pool_api.php?history=1&limit=100` trả tối đa 100 mẫu từ `pool_history` theo thứ tự thời gian để vẽ biểu đồ nhiệt độ và mực nước cm. Cần chép bản `backend/pool_api.php` mới lên XAMPP cùng với bản app mới.

Trong Cài đặt app, nhập mực nước thấp nhất và cao nhất có thể đo cho từng bể, theo cm. App chỉ hiển thị mực nước và cho nhập ngưỡng cảnh báo/tự động hóa bằng cm trong khoảng này; ánh xạ sang ADC được giữ nội bộ trước khi lưu/gửi ESP để tương thích firmware. Cấu hình mới mặc định ánh xạ toàn dải cảm biến, còn các điểm ADC đã hiệu chuẩn từ phiên bản trước được giữ lại khi cập nhật.

Topic trạng thái MQTT cũng gửi IP LAN và URL HTTP API đang cấu hình trên ESP. App đối chiếu URL này với URL HTTP của app để báo hai bên có cùng cấu hình endpoint hay không; đây là phép so sánh URL, không xác minh máy chủ đích. App hiển thị nút mở web local tại IP LAN của ESP khi online; điện thoại cần cùng mạng Wi-Fi. Nếu chưa có IP LAN, có thể kết nối Wi-Fi `SmartPool-Setup` rồi mở `http://192.168.4.1/`.

Tab **Tự động hóa** trong Cài đặt app đọc quy tắc hiện tại từ MQTT `smartpool/status` và lưu từng bơm qua `smartpool/config/automation`; ESP xác nhận bằng `smartpool/ack` và lưu quy tắc trong NVS. Điều kiện mực nước chỉ nhập bằng cm, giới hạn trong khoảng đo đã hiệu chuẩn, rồi app tự ánh xạ sang ADC trước khi gửi để giữ tương thích firmware. Có thể kết hợp với nhiệt độ và dừng theo ngưỡng hoặc thời gian tối đa. Lệnh cấu hình không retained để tránh áp dụng lại quy tắc cũ khi kết nối lại.

## Đăng nhập và quyền

Tài khoản và vai trò (`admin`/`guest`) được lưu trong MySQL `pool_users`; mật khẩu chỉ lưu dưới dạng `password_hash`, mã phiên đăng nhập được lưu dạng băm trong `pool_user_sessions`. Quản trị viên đầu tiên được khởi tạo bằng `backend/create_admin.php`; tab **Người dùng** trong Cài đặt dành riêng cho quản trị viên để xem, thêm, sửa, khóa/mở khóa và xóa khách. Không có đăng ký tự do hoặc sửa tài khoản quản trị viên trong tab này. Tùy chọn **Ghi nhớ đăng nhập** lưu phiên riêng tư trên thiết bị và cấp phiên máy chủ 30 ngày; khi bỏ chọn, phiên chỉ có hạn 12 giờ. Đăng xuất chủ động sẽ xóa phiên đã ghi nhớ. Quản trị viên thấy toàn bộ giao diện cấu hình; khách chỉ thấy cảm biến/biểu đồ và điều khiển hai bơm, còn Cài đặt/Tự động hóa, chẩn đoán HTTP/MQTT và thông tin IP/web local bị ẩn.

Đăng nhập hiện gửi tới API HTTP của project nên chỉ dùng trong mạng tin cậy; trên mạng không tin cậy cần triển khai HTTPS. Role trong app giới hạn giao diện và thao tác trong app, không thay thế ACL cho MQTT broker hay xác thực cho các endpoint telemetry công khai hiện có.

| MQTT topic | Dữ liệu |
| --- | --- |
| `smartpool/telemetry` | Nhiệt độ và mực nước từ ESP |
| `smartpool/status` | Trạng thái trực tuyến, trạng thái thực tế của hai bơm, IP LAN và URL HTTP API đã cấu hình |
| `smartpool/config/automation` | Lưu quy tắc tự động của một bơm; không retained |
| `smartpool/ack` | ESP xác nhận kết quả lưu cấu hình tự động hóa |
| `smartpool/cmd/bom_vao` | Lệnh `0`/`1` tắt/bật bơm 1 |
| `smartpool/cmd/bom_ra` | Lệnh `0`/`1` tắt/bật bơm 2 |

Mặc định hai bơm có thể chạy đồng thời. Bật `interlock` trong cấu hình ngưỡng nếu cần chặn điều đó. Điều khiển từ xa đi qua MQTT; mất Wi-Fi hoặc broker sẽ tắt bơm do MQTT điều khiển, còn bơm được bật trực tiếp trên web local có quy tắc sở hữu riêng. HTTP chỉ gửi mẫu đo tới XAMPP, không có vòng hỏi lệnh HTTP trên ESP. `pool_status` giữ trạng thái mới nhất do ESP báo về; `pool_history` lưu lịch sử mẫu đo.

Khi mất Wi-Fi hoặc API không phản hồi, ESP lưu mẫu chưa gửi vào hàng đợi NVS trong flash và gửi bù khi có mạng. Hàng đợi vẫn còn sau khi khởi động lại; `sample_id` giúp API tránh ghi trùng. Hàng đợi chứa tối đa **128 mẫu** và có bộ đệm RAM 16 mẫu khi HTTP bận; khi đầy, mẫu cũ nhất trong NVS bị thay thế và ESP ghi cảnh báo. Chu kỳ lấy mẫu mặc định là **60 giây** khi hai bơm tắt, **5 giây** khi có bơm chạy. Cột `received_at` là thời điểm máy chủ **nhận** mẫu, không phải thời điểm ESP đo lúc đang mất mạng.

## Kiểm tra khi có lỗi

- **Không thấy DS18B20:** kiểm tra VDD 3,3 V, GND, DQ GPIO9 và điện trở kéo lên 4,7 kΩ. Khi chưa có cảm biến hoạt động, ESP tìm lại mỗi **5 giây** mà vẫn tiếp tục đọc mực nước. Sau khi tìm thấy, log có dạng `DS18B20[0]: 27.50 C`.
- **DS18B20 báo CRC, mất kết nối hoặc 85 °C:** firmware thử lại tối đa ba lần, cách nhau 50 ms, khi sai CRC hoặc mất phản hồi trên bus; giá trị 85 °C vẫn bị bỏ qua. Nếu lỗi lặp lại, kiểm tra dây, nguồn cảm biến và nhiễu khi bơm chạy. Sau ba chu kỳ đọc lỗi liên tiếp, cảm biến tạm ngừng đọc; ESP sẽ tìm lại khi không còn cảm biến nào hoạt động.
- **Mực nước thay đổi bất thường:** xem giá trị `Water ADC` trong log, kiểm tra dây AO/GND và đo điện áp AO tại GPIO10 (ADC1). Tách dây tín hiệu cảm biến khỏi dây cấp nguồn bơm và hiệu chỉnh lại ngưỡng trong `menuconfig` nếu cần.
- **Lỗi xuất hiện khi bật bơm 5 V:** kiểm tra điện áp 5 V tại bơm và điện áp cấp cho ESP đúng lúc khởi động bơm. Để dây cấp bơm tách khỏi dây cấp ESP; nếu dùng chung một bộ hạ áp, kiểm tra dòng đầu ra của bộ hạ áp hoặc dùng hai nhánh hạ áp như sơ đồ trên.
- **Không kết nối API:** kiểm tra IP máy XAMPP, Apache, đường dẫn PHP và tường lửa cổng 80. ESP in `HTTP API target` khi khởi động và `HTTP POST OK` khi gửi mẫu thành công.
- **Không kết nối Mosquitto trên laptop:** kiểm tra IP laptop, cổng lắng nghe 1767, Tường lửa Windows, điện thoại/ESP cùng Wi-Fi, và URI `tcp://` trong app so với `mqtt://` trên ESP. Với cấu hình mẫu không yêu cầu tài khoản, để trống tên đăng nhập/mật khẩu ở cả hai nơi.
