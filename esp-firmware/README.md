# Firmware SmartPool cho ESP32-S3

Firmware dùng ESP-IDF để điều khiển bơm qua MQTT, đo nhiệt độ bằng DS18B20 và mực nước bằng cảm biến analog, rồi gửi dữ liệu lưu trữ qua HTTP.

## Đấu nối

| Chức năng | GPIO ESP32-S3 | Ghi chú |
| --- | --- | --- |
| Relay 1 / bơm vào | 15 | Mặc định kích mức HIGH; có thể chỉnh mức kích và trạng thái lúc khởi động |
| Relay 2 / bơm ra | 16 | Mặc định kích mức HIGH; có thể chỉnh mức kích và trạng thái lúc khởi động |
| DQ của DS18B20 | 9 | Điện trở kéo lên 4,7 kΩ đến 3,3 V; tối đa hai cảm biến |
| Đầu ra analog của cảm biến nước | 10 | ADC1 kênh 9; điện áp đầu vào tối đa 3,3 V |

ESP, relay và cảm biến cần chung GND. Chân IN của relay phải tương thích với GPIO 3,3 V; cấp nguồn cho cuộn relay theo thông số module. Mực nước được xem là bình thường khi ADC raw 12 bit đạt ít nhất `CONFIG_WATER_LOW_THRESHOLD` (mặc định 2000); cần hiệu chuẩn bằng cảm biến thực tế.

Đổi chân và ngưỡng qua `idf.py menuconfig`. Firmware đo và gửi dữ liệu mỗi **60 giây** khi cả hai bơm tắt, hoặc mỗi **5 giây** khi có bơm chạy. Mẫu đầu được lấy ngay sau khi khởi động. Vòng lặp kiểm tra trạng thái bơm mỗi giây; nếu bật bơm và mẫu gần nhất đã cách ít nhất 5 giây, firmware lấy mẫu ngay. Sau khi tắt cả hai bơm, chu kỳ 60 giây được tính từ mẫu gần nhất. Việc tìm lại cảm biến theo cùng chu kỳ. Chỉnh các giá trị này ở **Sensor Sampling** qua `CONFIG_POOL_SENSOR_IDLE_INTERVAL_MS` và `CONFIG_POOL_SENSOR_PUMP_INTERVAL_MS`. Lệnh bơm và thay đổi trạng thái vẫn được báo ngay; các mẫu tồn đọng được gửi bù riêng.

Cảm biến được bật lúc khởi động nếu đã bật trong `menuconfig`. Tắt cảm biến chỉ ngừng lấy mẫu, không ngắt nguồn điện của nó. Hai DS18B20 dùng chung công tắc bật đo nhiệt độ; dữ liệu gửi đi lấy giá trị đọc thành công đầu tiên. Nếu không còn DS18B20 hoạt động, firmware tiếp tục tìm lại khi đo nhiệt độ đang bật.

## Tùy chọn menuconfig và trạng thái relay lúc khởi động

Chạy `idf.py menuconfig`. Các tên mục sau được giữ nguyên tiếng Anh để khớp giao diện công cụ:

- **DS18B20 Configuration > Enable DS18B20 temperature sensors**: bật cảm biến nhiệt độ.
- **Water Level Configuration > Enable analog water level sensor**: bật cảm biến mực nước.
- **Relay Configuration > Enable relay 1 / Enable relay 2**: bật từng relay.
- **Relay Configuration > Relay 1/2 ON GPIO level (0=LOW, 1=HIGH)**: chọn mức GPIO làm từng relay bật; mặc định là `1` cho module hiện tại.
- **Relay Configuration > Initial relay state at boot**: chọn cả hai tắt (mặc định), chỉ bơm 1 bật, chỉ bơm 2 bật hoặc cả hai bật. Relay bị vô hiệu hóa sẽ không bật lúc khởi động.
- **Smart Pool Network > Enable router Wi-Fi connection (STA)**: tắt mục này để chỉ dùng AP của ESP.
- **Smart Pool Network > Enable MQTT control and status / Enable HTTP telemetry storage**: bật hoặc tắt từng kênh MQTT, HTTP.

Các tính năng trên mặc định đều bật. Cảm biến bị tắt trong `menuconfig` sẽ không được khởi tạo và MQTT không thể bật lại; relay bị tắt sẽ không được điều khiển GPIO và từ chối lệnh bật. Tắt MQTT sẽ ngừng kết nối broker, điều khiển và phát trạng thái qua MQTT. Tắt HTTP sẽ ngừng POST, khởi tạo hàng đợi NVS và gửi bù. AP và web local vẫn hoạt động. Kết nối router được điều khiển riêng bằng tùy chọn STA và công tắc trên web.

Firmware giữ relay ở trạng thái tắt trong lúc tải quy tắc tự động hóa. Sau đó trạng thái khởi động đã chọn được áp dụng cho các bơm không có tự động hóa, trước khi Wi-Fi chạy. Đây là trạng thái logic: với relay kích HIGH, bật tương ứng GPIO HIGH; với relay kích LOW thì ngược lại. Firmware không có chân phản hồi để xác nhận tiếp điểm relay thực sự đã đóng. Mất Wi-Fi hoặc MQTT sẽ tắt bơm do MQTT điều khiển; bơm bật trực tiếp trên web local có thể tiếp tục chạy khi đang kết nối lại. Đổi chế độ router hoặc lưu Wi-Fi mới sẽ tắt cả hai bơm trước khi chuyển mạng. Sau khi đổi `menuconfig`, cần build và nạp lại firmware.

## Web local và AP của ESP

ESP luôn phát AP WPA2 theo `CONFIG_POOL_SETUP_AP_SSID` (mặc định `SmartPool-Setup`), với mật khẩu `CONFIG_POOL_SETUP_AP_PASSWORD` (mặc định `12345678`). Kết nối điện thoại hoặc máy tính vào AP rồi mở `http://192.168.4.1`. Trang web chạy độc lập, không cần Internet, CDN hay phông chữ bên ngoài. Đây là cấu hình qua AP và web, không phải ESPTouch SmartConfig; trình duyệt không tự chuyển tới trang cấu hình.

Trang web có giao diện điện thoại và máy tính, hiển thị cảm biến, bật/tắt đo, điều khiển từng relay, tắt cả hai bơm cùng lúc, quét Wi-Fi và lưu mật khẩu mạng. Tính năng bị tắt trong `menuconfig` cũng không dùng được qua web/API. Khi ESP kết nối router, có thể mở trang qua IP LAN do router cấp.

Công tắc **Wi-Fi router** trên web ngắt kết nối STA nhưng giữ AP và web local. Lựa chọn này lưu trong NVS qua lần khởi động lại. Bật lại để dùng thông tin Wi-Fi đã lưu, hoặc lưu thông tin mới. Nếu STA bị tắt trong `menuconfig`, công tắc và thao tác lưu Wi-Fi trên web không thể bật kết nối router. AP vẫn hoạt động khi router mất kết nối hoặc kết nối lại. AP và STA dùng chung kênh vô tuyến nên điện thoại có thể phải kết nối lại trong lúc đổi kênh.

Hai bơm hoạt động độc lập và có thể cùng bật qua web hoặc MQTT. Mất router/MQTT sẽ dừng bơm do MQTT điều khiển, không liên tục dừng bơm đã bật trên web local. Lệnh MQTT mới chỉ tiếp quản bơm được chỉ định. Nếu một bơm do web điều khiển và bơm kia do MQTT điều khiển, mất kết nối chỉ dừng bơm thứ hai. Bật/tắt cảm biến qua web và MQTT tác động lên cùng trạng thái trong RAM; trạng thái này trở về giá trị `menuconfig` sau khi khởi động lại.

Các API local sau nhận JSON với `Content-Type: application/json` khi gửi nội dung:

| API | Tác dụng hoặc ví dụ yêu cầu |
| --- | --- |
| `GET /` | Mở trang web tích hợp trên ESP |
| `GET /api/status` | Đọc cảm biến, kết nối, khả năng tính năng và tuổi mẫu; không trả mật khẩu |
| `POST /api/control` | `{"target":"relay1","enabled":true}`; `target` là `relay1`, `relay2`, `temperature`, `water` hoặc `stop` (`enabled:false`) |
| `POST /api/network` | `{"enabled":false}` ngắt router; `true` kết nối lại |
| `GET /api/networks` | Quét Wi-Fi gần đó theo yêu cầu; có thể tạm không khả dụng trong lúc kết nối |
| `POST /wifi` | `{"ssid":"Ten-Wi-Fi","password":"mat-khau"}` lưu mạng và kết nối lại |
| `GET /api/config` | Đọc ID thiết bị, broker/tên đăng nhập MQTT và URL HTTP; chỉ trả cờ `mqtt_password_set`, không trả mật khẩu |
| `POST /api/config/mqtt` | `{"mqtt_broker":"mqtt://IP-LAPTOP:1767","mqtt_username":"","mqtt_password":""}` lưu NVS và khởi động lại ESP |
| `POST /api/config/http` | `{"http_api_url":"http://IP-LAPTOP/pool_api/pool_api.php"}` lưu URL HTTP, không cần khởi động lại |

## Điều khiển MQTT

Broker và URL API ban đầu để trống. Nhập `mqtt://IP-LAPTOP:1767` và `http://IP-LAPTOP/pool_api/pool_api.php` trên web ESP, hoặc dùng Cài đặt của app với IP ESP. Cấu hình Mosquitto mẫu cho phép kết nối không có tài khoản; để trống tên đăng nhập và mật khẩu. ESP lưu MQTT vào NVS rồi tự khởi động lại để áp dụng. API không trả mật khẩu đã lưu. App Android dùng `tcp://IP-LAPTOP:1767` cho cùng broker. MQTT TCP và HTTP này không mã hóa, phù hợp mạng LAN tin cậy.

Gửi payload đúng một ký tự: `1` để bật, `0` để tắt.

| Topic | Chức năng |
| --- | --- |
| `smartpool/cmd/bom_vao` | Relay 1 / bơm vào |
| `smartpool/cmd/bom_ra` | Relay 2 / bơm ra |
| `smartpool/cmd/temperature_enabled` | Bật/tắt đo DS18B20 |
| `smartpool/cmd/water_level_enabled` | Bật/tắt đo mực nước analog |

Lệnh bơm phải dùng `retain=false`. Firmware bỏ qua lệnh bật bơm có retain khi nhận lại sau khi đăng ký topic, tránh bật bơm từ lệnh cũ. Lệnh cảm biến có thể retained để khôi phục trạng thái mong muốn sau khi kết nối lại hoặc khởi động lại; nếu không, cảm biến mặc định bật lúc khởi động.

Mặc định `interlock` tắt nên hai bơm có thể chạy đồng thời. Gửi `interlock:1` trong cấu hình ngưỡng hoặc Đồng bộ tất cả để lưu quy tắc chỉ cho một bơm chạy, áp dụng cho MQTT, web, tự động hóa và khởi động; `interlock:0` cho phép chạy đồng thời. Mỗi topic bơm chỉ đổi relay tương ứng. Mất Wi-Fi/MQTT dừng bơm do MQTT điều khiển. Web local có thể thiết lập tự động hóa riêng cho từng bơm; lệnh điều khiển relay thủ công tạm dừng tự động hóa của bơm đó cho tới khi lưu áp dụng lại hoặc khởi động lại.

Đăng ký `smartpool/status` để nhận trạng thái retained, QoS 1:

```json
{"online":1,"bom_vao_control":0,"bom_ra_control":0,"temperature_enabled":1,"water_level_enabled":1}
```

Thông báo mất kết nối (LWT) chỉ mang `online:0`, vì relay và cảm biến có thể tiếp tục được điều khiển tại chỗ. `smartpool/telemetry` gửi mẫu đo không retained; dữ liệu không đọc được có giá trị JSON `null`. Thay đổi chỉ liên quan đến trạng thái được gửi qua `smartpool/status` để app không xóa số đo đang hiển thị. MQTT dùng trạng thái nước 0/1/2 (dưới/trong/trên khoảng ADC raw đã lưu); HTTP vẫn dùng giá trị nước nhị phân theo hợp đồng API hiện có.

## Dữ liệu gửi tới HTTP/XAMPP

API HTTP bên ngoài chỉ dùng để lưu dữ liệu; lệnh điều khiển từ xa đi qua MQTT. Web local vẫn điều khiển được khi tắt tính năng gửi HTTP. Firmware không còn cơ chế hỏi lệnh HTTP. URL ban đầu có thể đặt bằng `CONFIG_POOL_API_URL`, rồi thay đổi bằng Cài đặt app, `POST /api/config/http` hoặc MQTT `UPDATE_HTTP`.

Firmware POST `application/json` theo mỗi chu kỳ đo, kể cả khi cảm biến bị tắt hoặc không đọc được. Khi lệnh làm đổi trạng thái thiết bị hoặc MQTT đổi kết nối, firmware cũng tạo mẫu chỉ có trạng thái. Ví dụ:

```json
{"sample_id":"1234567800000001","nhiet_do":26.50,"muc_nuoc":1,"muc_nuoc_raw":2400,"bom_control":0,"bom_out_control":0,"temperature_enabled":1,"water_level_enabled":1,"online":1}
```

`bom_control` và `bom_out_control` tương ứng relay 1 và relay 2. Trong HTTP, trường cảm biến không đọc được sẽ bị bỏ khỏi JSON, kể cả mẫu chỉ có trạng thái; không được hiểu trường thiếu là số 0 mới. MQTT dùng `null` cho số đo thiếu. Web local giữ nhiệt độ đọc thành công gần nhất và đánh dấu đã cũ; trước lần đọc hợp lệ đầu tiên, nó hiển thị ký hiệu thay thế. Cảm biến bị tắt có cờ bật bằng 0; cảm biến bật nhưng chưa đọc được có cờ bằng 1 và số đo MQTT bằng `null`. `online` là trạng thái Wi-Fi khi mẫu được tạo. Mỗi mẫu giữ trạng thái relay/cảm biến ở thời điểm đó, nên gửi bù không ghi đè lịch sử bằng trạng thái hiện tại.

Việc tải lên chạy ở tác vụ riêng. Mẫu gửi lỗi vào hàng đợi NVS tối đa **128 mẫu**, đầy thì bỏ mẫu cũ nhất. Bộ đệm RAM tối đa **16 mẫu** nhận dữ liệu mới khi HTTP bận; đầy thì bỏ mẫu mới và ghi cảnh báo. RAM không tồn tại qua khởi động lại. NVS tiếp tục gửi bù dù cả hai cảm biến đang tắt. Mẫu tồn từ firmware phiên bản 1 được chuyển đổi mà không suy đoán trạng thái thiết bị cũ; JSON của chúng không có các trường trạng thái.

Máy chủ cần chấp nhận trường cảm biến bị thiếu, tránh ghi trùng theo `sample_id`, và chỉ trả HTTP 200 sau khi lưu thành công. Khi xử lý dữ liệu gửi bù, lưu lịch sử tách khỏi trạng thái thiết bị mới nhất. Khi ESP mất kết nối, máy chủ có thể suy ra trạng thái offline từ thời gian nhận mẫu gần nhất hoặc MQTT LWT. API PHP và schema CSDL ở [`backend`](../backend/).

## Biên dịch và kiểm tra

Trong cửa sổ lệnh ESP-IDF 5.5.6:

```text
idf.py build
idf.py -p COM5 flash monitor
```

Thay `COM5` bằng cổng của bo mạch. Đích biên dịch là ESP32-S3. Phân vùng ứng dụng 1500 KiB đủ cho MQTT/TLS và HTTP; vị trí NVS/PHY không đổi. Lệnh `flash` trên nạp cả bảng phân vùng. Với bản mã nguồn mới chưa có `sdkconfig`, chạy `idf.py set-target esp32s3` trước.

Sau khi biên dịch, kiểm tra cấu hình tính năng:

```text
python tests/check_feature_config.py
```

Chương trình kiểm tra 512 tổ hợp Kconfig và biên dịch kiểm tra bảy tệp C dưới mười cấu hình hỗn hợp, gồm bốn tổ hợp mức kích của hai relay. Trên phần cứng, kiểm tra trạng thái bơm lúc khởi động, từng topic MQTT, khả năng bật hai bơm đồng thời khi không có interlock, và việc tắt bơm do MQTT điều khiển khi mất kết nối. Tắt/bật từng cảm biến, ngắt/khôi phục API để kiểm tra hàng đợi gửi bù và `sample_id`. Kiểm tra ADC trên/dưới ngưỡng đã hiệu chuẩn và tháo/lắp lại DS18B20.

Kiểm tra web với API mô phỏng trên Windows có Chrome:

```text
python tests/check_dashboard.py
```

Ảnh chụp giao diện máy tính/điện thoại được lưu trong `build/ui-check`. Cần kiểm tra riêng trên bo mạch: kết nối AP, mật khẩu router sai, mất/khôi phục router, lưu trạng thái STA tắt qua khởi động lại, quét Wi-Fi khi dùng AP và hoạt động relay thật.

## Xử lý lỗi HTTP 404 và hàng đợi

URL API mặc định trống. Nếu `backend/pool_api.php` được chép vào `C:\xampp\htdocs\pool_api\pool_api.php`, dùng `http://IP-LAPTOP/pool_api/pool_api.php`, với `IP-LAPTOP` là IPv4 hiện tại của card Wi-Fi Windows từ `ipconfig`. `/phpmyadmin` là trang quản lý CSDL, không phải API nhận dữ liệu. HTTP 404 nghĩa là đã tới máy chủ nhưng không tìm thấy đường dẫn PHP yêu cầu.

Sau khi sửa URL trên web local hoặc qua `POST /api/config/http`, hàng đợi tự gửi lại; không cần xóa NVS. Khi đầy, NVS bỏ mẫu cũ nhất; sửa đúng địa chỉ API giúp dữ liệu tồn được gửi dần. Kiểm tra tệp PHP và lược đồ CSDL đã triển khai khớp thư mục [`backend`](../backend/).

## Trạng thái MQTT và HTTP trên web

Khung **Wi-Fi và đồng bộ** cập nhật từ `/api/status` mỗi 2,5 giây. MQTT phân biệt: tính năng tắt, chưa cấu hình broker (`missing_credentials`), đang chờ Wi-Fi router, chờ đồng bộ giờ nếu dùng TLS, đang kết nối, đã kết nối, mất kết nối và lỗi. HTTP phân biệt: tính năng tắt, chờ Wi-Fi, chưa gửi lần nào, đang gửi, lần gần nhất thành công và lần gần nhất lỗi. Trạng thái HTTP là kết quả từng yêu cầu, không phải một kết nối liên tục.

Web hiển thị mã HTTP hoặc lỗi truyền tải gần nhất, thời gian từ yêu cầu hoàn tất gần nhất và lần gửi thành công gần nhất, cùng số mẫu đang chờ trong NVS/RAM. Khi Wi-Fi mất, nhãn hiện tại chuyển sang chờ nhưng thời gian thành công trước đó vẫn được giữ. Khi không truy cập được ESP, hai nhãn dịch vụ chuyển sang chưa xác định. Việc web đọc trạng thái không tạo thêm mẫu hoặc đổi chu kỳ đo 60/5 giây.

Các trường bổ sung của `/api/status`: `mqtt_state`, `http_state`, `http_status_code`, `http_error`, `http_last_attempt_age_seconds`, `http_last_success_age_seconds`, `http_queued_samples`. Giá trị thời gian `-1` nghĩa là chưa có yêu cầu hoặc lần gửi thành công nào kể từ khi khởi động.

## Đồng bộ giờ khi dùng MQTT TLS

Chỉ MQTT qua TLS (`mqtts://`) mới đợi đồng hồ UTC hợp lệ (2024–2099). Mosquitto mẫu trên laptop dùng `mqtt://IP-LAPTOP:1767` nên không cần chờ SNTP. Khi dùng TLS, ESP khởi động SNTP sau khi nhận IP; có thể dùng máy chủ NTP do router cung cấp hoặc máy chủ dự phòng đã cấu hình. Firmware vẫn kiểm tra chứng chỉ.

Nếu DNS hoặc UDP cổng 123 bị chặn khi dùng TLS, dùng nút **Đồng bộ giờ từ trình duyệt** trên web local. Chỉnh đúng giờ điện thoại/máy tính trước. Nút gửi giây Unix UTC tới `POST /api/time`; API chỉ nhận số nguyên tương ứng năm 2024–2099. Nếu NTP tiếp tục không hoạt động, cần thao tác lại sau khi ESP mất nguồn và khởi động mới.

Log bình thường khi dùng TLS: `SNTP started after IP`, `SNTP synchronized`, rồi `MQTT TLS started after time synchronization`. Cách đồng bộ từ web ghi `Clock set from local browser`. Nếu TLS vẫn lỗi sau khi giờ đã đúng, kiểm tra lỗi TLS/broker cụ thể.

## Tự động hóa từng bơm

Mở phần **Cấu hình bơm tự động** trên web local. Mỗi bơm có điều kiện mực nước và nhiệt độ riêng để bật/tắt. Trong mỗi nhóm, các điều kiện được kết hợp theo **HOẶC**: một điều kiện bật đạt là đủ để chạy, một điều kiện dừng đạt là đủ để dừng. Chọn hướng so sánh (nhỏ hơn/bằng hoặc lớn hơn/bằng) và ngưỡng cho từng điều kiện. Tự động hóa mặc định tắt. Mực nước dùng ADC raw 0–4095; nhiệt độ dùng °C từ -55 đến 125. Cần hiệu chuẩn nước trước; ADC analog đơn lẻ khó phân biệt cảm biến bị ngắt với giá trị cạn hợp lệ.

- **Dừng theo thời gian:** bắt đầu khi một điều kiện bật đạt và chạy trong số giây đã cấu hình.
- **Dừng theo ngưỡng:** bắt đầu khi một điều kiện bật đạt; dừng khi một điều kiện dừng đạt. Thời gian cấu hình vẫn là giới hạn chạy tối đa. Nếu cùng cảm biến dùng cho cả hai nhóm, hướng dừng phải ngược hướng bật và ngưỡng cần cách nhau để tạo khoảng trễ.
- Nếu cảm biến được chọn làm điều kiện dừng không còn dữ liệu khi bơm đang chạy, bơm dừng. Không bắt đầu nếu điều kiện dừng đã đạt. Sau mỗi lần chạy, các điều kiện bật phải trở về trạng thái chưa đạt rồi mới được kích hoạt lại.
- Tác vụ riêng kiểm tra giới hạn thời gian và tình trạng cảm biến mỗi 250 ms. Ngưỡng cảm biến dựa trên chu kỳ lấy mẫu 60/5 giây; bộ đếm thời gian không chờ mẫu mới để tắt bơm.
- **Lưu và áp dụng** lưu cả hai bộ quy tắc vào NVS, dừng bơm đang tự động hóa hoặc chuyển trạng thái, yêu cầu mẫu mới rồi cho bơm đó sẵn sàng lại. Sau khi khởi động, quy tắc bật phải đợi mẫu mới. Với bơm có quy tắc tự động, quy tắc này được ưu tiên hơn lựa chọn bật lúc khởi động cho đến khi có số đo hợp lệ.
- Lệnh relay thủ công qua web/MQTT, kể cả lệnh tắt, tạm dừng tự động hóa của bơm đích. Tắt cả hai bơm hoặc đổi chế độ/thông tin Wi-Fi sẽ tạm dừng cả hai. Tham số vẫn được lưu; bấm lưu/áp dụng hoặc khởi động lại để tiếp tục. Muốn tắt tự động hóa qua lần khởi động sau, bỏ chọn và lưu. Bơm chạy thủ công không chịu bộ đếm/ngưỡng của quy tắc tự động.
- Bơm tự động có thể chạy khi mất MQTT hoặc router. Nếu interlock tắt, hai bơm có thể cùng chạy; nếu bật, bơm bị chặn sẽ chờ mà không dùng mất lượt kích hoạt hoặc thời gian chạy. Không thể bật quy tắc dùng relay/cảm biến bị tắt trong `menuconfig`; tắt cảm biến lúc chạy sẽ dừng bơm tự động phụ thuộc vào nó.

Ví dụ: bơm vào chạy khi ADC nước ≤1500 **hoặc** nhiệt độ ≥30 °C; dừng khi ADC nước ≥2500 **hoặc** nhiệt độ ≤28 °C; thời gian tối đa 300 giây. Quy tắc mặc định vẫn tắt đến khi được bật rõ ràng.

`POST /api/automation` nhận đầy đủ quy tắc cho một bơm:

```json
{"channel":1,"enabled":true,"start_conditions":{"water":{"enabled":true,"comparison":"below","threshold":1500},"temperature":{"enabled":true,"comparison":"above","threshold":30}},"stop_conditions":{"water":{"enabled":true,"comparison":"above","threshold":2500},"temperature":{"enabled":true,"comparison":"below","threshold":28}},"stop_mode":"threshold","duration_seconds":300}
```

`channel` là 1 hoặc 2; `comparison` là `below` hoặc `above`; `stop_mode` là `duration` hoặc `threshold`. API vẫn nhận định dạng yêu cầu cũ chỉ có một cảm biến. `/api/status` có mảng `automation` gồm hai nhóm điều kiện, cờ tạm dừng/đang chạy, lý do hiện tại và lần dừng trước, cùng số giây còn lại. Trạng thái đang chạy và bộ đếm mất sau khi khởi động lại, nhưng cấu hình giữ trong NVS. Quy tắc một cảm biến cũ được chuyển đổi khi chạy firmware mới. HTTP/MQTT tiếp tục báo trạng thái relay thực tế được ra lệnh.

Android cũng có thể lưu quy tắc qua `smartpool/config/automation`. Gửi JSON `UPDATE_AUTOMATION` với QoS 1, **không retain**, gồm `req_id`, `timestamp` Unix nguyên, `channel`, `enabled`, `stop_mode`, `duration_seconds`, `start_conditions` và `stop_conditions` đầy đủ như ví dụ. ESP kiểm tra, lưu NVS, áp dụng rồi trả kết quả trên `smartpool/ack`. Lệnh tự động hóa retained bị từ chối để tránh áp dụng lại quy tắc cũ. `smartpool/status` retained chứa hai quy tắc và trạng thái đang chạy để app đọc lại.

Kiểm tra logic C trên máy tính, không cần phần cứng ESP:

```sh
cc -std=c11 -Wall -Wextra -Werror -Imain main/pump_auto.c tests/test_pump_auto.c -o build/pump_auto_tests
./build/pump_auto_tests
```

Trên Windows có thể biên dịch/chạy trong Ubuntu WSL. Kiểm tra web bao gồm cả hai biểu mẫu, nội dung chưa lưu khi trang tự cập nhật, điều kiện HOẶC, khoảng trễ không hợp lệ, dừng theo thời gian, điều khiển thủ công, tắt tất cả và kích hoạt lại. Vẫn cần kiểm tra relay thật, ngắt cảm biến, hiệu chuẩn ADC và lưu NVS qua lần mất nguồn trên bo mạch.

## Cấu hình MQTT từ Android

Xem [giao thức MQTT hiện tại](../README_MQTT_ESP32.md) và [hướng dẫn Android](../android-app/README_MQTT_ESP32.md) để biết topic, URI, ACK và đồng bộ endpoint.

Firmware nhận `smartpool/config/thresholds`, `/wifi`, `/device`, `/http` và `smartpool/config` (`CONFIG_UPDATE_ALL`), kiểm tra rồi lưu NVS, sau đó phát `smartpool/ack` với cùng `req_id`, `action` tương ứng và `SUCCESS`/`ERROR`. ACK và kết quả quét Wi-Fi không retained. Tác vụ quét Wi-Fi chạy ngoài MQTT callback. Đổi URL HTTP không đổi chu kỳ lấy mẫu. Ngưỡng cảnh báo trên Android dùng để phân loại số đo MQTT, không sửa quy tắc tự động hóa từng bơm.

## Công tắc interlock trên Android

`interlock:0/1` được áp dụng từ `smartpool/config/thresholds` hoặc phần `thresholds` trong Đồng bộ tất cả. Nếu thiếu trường này, giữ giá trị cũ. Giá trị lưu NVS; MQTT status/ACK báo giá trị thực và `/api/status` trả boolean `interlock`. Web local hiển thị chế độ hiện tại.

Khi interlock bật, lệnh thủ công bật bơm thứ hai bị từ chối và bơm đầu tiếp tục chạy. Bơm tự động chờ bơm kia dừng; bộ đếm và kiểm tra điều kiện dừng vẫn hoạt động. Nếu hai quy tắc cùng kích hoạt, bơm 1 được xét trước. Nếu bật interlock trong lúc cả hai bơm đang chạy, firmware dừng cả hai và tạm dừng tự động hóa đến khi lưu/áp dụng hoặc khởi động lại. Interlock đã lưu được ưu tiên hơn trạng thái khởi động `BOTH_ON`, nên cả hai relay giữ tắt lúc khởi động.

Cấu hình MQTT phiên bản 1 được chuyển đổi mà vẫn giữ Wi-Fi, HTTP và dữ liệu thiết bị. Interlock cũ mặc định tắt cho đến khi nhận cấu hình ngưỡng mới/retained; timestamp của nhóm ngưỡng cũ được đặt lại một lần vì phiên bản 1 bỏ qua trường này. Cấu hình mới dùng phiên bản 2. Hai cập nhật trong cùng một giây được xử lý theo thứ tự nhận; bản retained phát lại có cùng timestamp nhưng khác nội dung bị từ chối.

Đồng bộ tất cả có thể gửi `"wifi":{"ssid":"","password":""}` khi Android chưa lưu Wi-Fi router. Cặp rỗng này được bỏ qua, không đổi Wi-Fi hoặc timestamp của nhóm; thông tin thiết bị, ngưỡng và HTTP vẫn được áp dụng. Gửi riêng `UPDATE_WIFI` với SSID rỗng vẫn không hợp lệ. Mẫu hồi quy nằm trong `tests/fixtures/sync_all_empty_wifi.json`.

## Điều kiện để điều khiển qua MQTT

Nút bơm và công tắc interlock trên Android cần app kết nối MQTT và nhận `online:1` của ESP trong phiên hiện tại. Chúng bị khóa khi mới mở app, mất kết nối hoặc ESP offline; phản hồi HTTP không thể mở khóa. Khi kết nối lại, app đợi trạng thái ESP mới thay vì dùng cờ online của phiên cũ. Lệnh cấu hình MQTT và quét Wi-Fi trong Cài đặt cần kết nối MQTT của màn hình đó; cấu hình broker/HTTP qua API local cần app truy cập được IP ESP.

ESP kiểm tra trạng thái MQTT/Wi-Fi/STA cho cả lệnh bật/tắt bơm và cảm biến từ xa; khi mất kết nối, ESP bỏ qua lệnh MQTT đến hoặc đang chờ. Quy trình dọn dẹp khi ngắt kết nối vẫn có thể tắt bơm do MQTT điều khiển. Web local/AP và tự động hóa hoạt động độc lập với broker, theo quy tắc interlock và cảm biến đã cấu hình.

`python tests/check_mqtt_control.py` tạo `build/mqtt-control-test.c` từ hàm điều khiển thật của firmware. Biên dịch cùng `main/pump_auto.c` và `-Imain`, rồi chạy bằng trình biên dịch C trên máy tính; có thể bật ASan/UBSan. Bài kiểm tra bao gồm tám tổ hợp kết nối, lệnh bật/tắt và cảm biến từ xa, web local khi offline, ngắt/kết nối lại và interlock. Kiểm tra đơn vị của Android ở `../android-app/app/src/test/java/com/buiducluan23011767/ck/MqttControlGateTest.java`. Build Android cần JDK và Android SDK được cấu hình.
