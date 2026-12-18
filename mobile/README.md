# App Gunny cho Android và iOS

App mở trang web Gunny trong một WebView. Game chạy bằng Ruffle (giả lập Flash) giống như khi mở bằng Edge. App thêm các phím bấm trên màn hình.

- **Cài đặt** (bấm ⚙ ở góc trên trái, chọn *Cài đặt*):
  - Link web Gunny. Mặc định là `http://vlcm.ddns.net:16200/`.
  - Ẩn/hiện phím bấm, ẩn/hiện phím 1–8, rung khi bấm.
  - Kích thước và độ đậm của phím.
  - **Bố trí phím:** *Lưu và sắp xếp vị trí phím (kéo thả)*, *Trả vị trí phím về mặc định*.
  - Kiểu khung game: giữ đúng tỉ lệ 5:3, hoặc kéo giãn đầy màn hình.
- **Màn hình:** khung game 1000×600 tự co vừa màn hình. Màn hình luôn xoay ngang, toàn màn hình, không tự tắt khi đang chơi.
- **Phím bấm:**

| Nút | Phím | Dùng để |
|---|---|---|
| ▲ ▼ | ↑ ↓ | chỉnh góc bắn |
| ◀ ▶ | ← → | di chuyển |
| **BẮN** | Space | giữ để canh lực, thả để bắn |
| F | F | bay |
| X, C, Z | X, C, Z | đạo cụ |
| B | B | POW |
| 1 – 8 | 1 – 8 | vật phẩm / buff |

  Giữ nút thì phím tự lặp như bàn phím thật. Bấm được nhiều nút cùng lúc.
  Vị trí mặc định: mũi tên ở góc dưới trái; BẮN ở góc dưới phải, F, C, X, Z, B xếp hình chữ L quanh BẮN; 1–8 thành hàng ở giữa phía trên (giữa ô gió và bản đồ nhỏ).
  Phím tự co theo chiều cao màn hình (điện thoại nằm ngang nhỏ hơn, máy tính bảng lớn hơn), rồi nhân thêm *Kích thước* trong Cài đặt.
- **Sắp xếp vị trí phím** (menu ⚙ hoặc Cài đặt): kéo phím tới chỗ muốn đặt. Cụm mũi tên và cụm 1–8 kéo theo cả cụm, cụm 1–8 xoay
  được ngang/dọc; BẮN, F, C, X, Z, B kéo từng nút. Ba thanh kéo chỉnh cỡ từng cụm (mũi tên, BẮN F C X Z B, 1–8), 60–180%. Bấm *Xong* để lưu (lưu trong app, *Xóa lịch sử* không làm mất), *Mặc định* để
  trả về chỗ cũ, *Hủy* để bỏ. Trong lúc sắp xếp, bấm phím không gửi vào game.
- **Ô tích "Phím bấm"** ở giữa cạnh trái màn hình: bật/tắt nhanh phím bấm.
- **Menu ⚙:** Ẩn/hiện phím, Sắp xếp vị trí phím, Tải lại game, Về trang đăng nhập, Xóa lịch sử, Cài đặt. Trên Android, nút Back cũng mở menu này.
  *Xóa lịch sử* xóa lịch sử, bộ nhớ đệm, cookie (thông tin đăng nhập) và dữ liệu web, rồi mở lại trang đăng nhập. Cài đặt của app vẫn được giữ.

Code nằm trong thư mục `GunnyApp/`. Đây là project .NET MAUI (.NET 10), một project cho cả hai nền tảng. Phím bấm và phần co khung game nằm trong `Resources/Raw/overlay.js`.

## Build file APK cho Android (trên máy Windows này)

Máy cần có .NET 10 SDK và workload MAUI. Visual Studio 2022 đã cài sẵn cả hai.

1. **Cài Android API 36 (chỉ làm một lần).** .NET 10 cần Android API 36, mà máy đang có API 34 và 35. Có hai cách:
   - Mở **PowerShell bằng quyền Administrator** (vì SDK nằm trong `C:\Program Files (x86)`) rồi chạy:
     ```
     cd "D:\Gunny4.1 linux\DDTank41-Linux\mobile\GunnyApp"
     dotnet build -t:InstallAndroidDependencies -f net10.0-android -p:AcceptAndroidSDKLicenses=True
     ```
   - Hoặc trong Visual Studio, vào *Tools → Android → Android SDK Manager* và cài **Android 16.0 (API 36)**.

2. **Build file APK** (không cần quyền Administrator):
   ```
   cd "D:\Gunny4.1 linux\DDTank41-Linux\mobile\GunnyApp"
   dotnet publish -f net10.0-android -c Release
   ```
   Bản Android hiện tại cần **JDK 21** (JDK 17, 24, 25 đều bị từ chối, lỗi `XA0030`). Máy này có sẵn JDK 21 ở
   `%LOCALAPPDATA%\Android\jdk21x\jdk-21.0.13.1+2`; thêm `-p:JavaSdkDirectory="<thư mục đó>"` vào lệnh trên.
   Nếu báo thiếu workload `maui-android` (sau khi cập nhật .NET SDK), chạy `dotnet workload install maui-android` bằng quyền Administrator.
   File cài đặt nằm ở:
   `bin\Release\net10.0-android\publish\com.trunghau.gunny-Signed.apk`

3. **Cài lên điện thoại:** chép file APK sang điện thoại, mở file và cho phép *cài ứng dụng không rõ nguồn gốc*. File APK được ký bằng khóa debug, đủ để tự cài, nhưng không đưa lên Google Play được.

## Build cho iOS (iPhone / iPad)

Apple chỉ cho build app iOS trên **máy Mac có Xcode**. Có hai cách:

- **Dùng Mac trực tiếp:** cài .NET 10 SDK, chạy `dotnet workload install maui`, rồi build:
  ```
  dotnet build -f net10.0-ios -c Release
  ```
  Cắm iPhone vào Mac và chạy app bằng Xcode hoặc Visual Studio Code.
- **Dùng Visual Studio trên Windows:** ghép nối với một máy Mac (*Pair to Mac*), rồi chọn máy iOS để chạy.

Về chữ ký app trên iPhone:

- Với Apple ID miễn phí, app chỉ chạy được **7 ngày**, hết hạn thì phải cài lại.
- Muốn cài lâu dài hoặc phát cho bạn bè (TestFlight, Ad Hoc) thì cần tài khoản **Apple Developer (99 USD/năm)**.

## Lưu ý

- Server phải bật Ruffle. Đây là mặc định (`Web.Ruffle=true`). Game qua Ruffle kết nối bằng WebSocket qua cổng 16200, nên chỉ cần NAT cổng **16200** là chơi được bằng app.
- Bàn phím điện thoại (Android) chỉ hiện ở trang đăng nhập (`index.htm`). Vào game (`loading.htm`) thì bàn phím bị chặn, nên cũng không gõ chat trong game bằng app được.
- Nếu bấm phím mà game không nhận, hãy chạm vào khung game một lần. Game cần được chọn (có focus) thì mới nhận phím.
