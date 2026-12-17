# Hướng dẫn cài server Gunny 4.1 trên Raspberry Pi

Dành cho: Raspberry Pi 4 Model B (4 GB RAM), thẻ SD 256 GB, Raspberry Pi OS Lite 64-bit (bản mới nhất).

Toàn bộ lệnh chạy **trên Pi qua SSH**, trừ những chỗ ghi "trên máy Windows".

---

## 0. Chuẩn bị

- Ghi hệ điều hành bằng **Raspberry Pi Imager**: https://www.raspberrypi.com/software/
  - Chọn **Raspberry Pi OS Lite (64-bit)** ở mục chính (không chọn mục Legacy, không chọn bản 32-bit).
  - Bấm biểu tượng bánh răng / "Edit settings": bật **SSH**, đặt **user + mật khẩu**, WiFi nếu cần.
- Nguồn chính hãng **5V 3A USB-C**, có tản nhiệt hoặc quạt.
- Thẻ SD nên loại **A2 / High Endurance**.
- Vào router đặt **IP cố định (DHCP reservation)** cho Pi.

Kết nối từ máy Windows (mở CMD hoặc PowerShell):

```cmd
ssh tenuser@IP-CUA-PI
```

> Trong cả file này: thay `tenuser` bằng user đã đặt trong Imager, `IP-CUA-PI` bằng IP của Pi
> (xem trong router, hoặc gõ `hostname -I` trên Pi).

---

## 1. Cập nhật hệ thống

```bash
sudo apt update && sudo apt full-upgrade -y
sudo apt install -y git curl python3
sudo timedatectl set-timezone Asia/Ho_Chi_Minh
```

## 2. Tạo swap 2 GB (tránh hết RAM lúc build)

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
free -h      # dòng Swap phải có ~2.0G
```

## 3. Cài Docker

```bash
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
sudo reboot
```

Đợi khoảng 1 phút, SSH vào lại rồi kiểm tra:

```bash
docker run --rm hello-world     # thấy "Hello from Docker!" là được
```

## 4. Tải code và tạo cấu hình

```bash
cd ~
git clone https://github.com/leduythuccs/DDTank41-Linux.git
cd DDTank41-Linux/deploy/docker
./init-env.sh http://$(hostname -I | awk '{print $1}'):16200
cat .env
```

**Ghi lại `DDTANK_ADMIN_PASSWORD`**: đây là mật khẩu trang admin.

## 5. Build và chạy server

Lần đầu mất khoảng **30–40 phút** trên Pi 4.

```bash
docker compose up -d --build
docker compose logs -f game
```

Khi thấy dòng **`All services are running`** là xong. Bấm `Ctrl+C` để thoát xem log (server vẫn chạy).
Pi khởi động lại thì server tự chạy lại.

## 6. Vào chơi

Trên máy cùng mạng LAN, mở trình duyệt:

```
http://IP-CUA-PI:16200/index.htm
```

Bấm **Đăng ký nhanh** để tạo tài khoản, rồi đăng nhập.

## 7. Trang admin

Trang admin chỉ mở trong nội bộ Pi, vào bằng SSH tunnel. **Trên máy Windows**, mở một cửa sổ CMD mới:

```cmd
ssh -L 16201:127.0.0.1:16201 tenuser@IP-CUA-PI
```

Để nguyên cửa sổ đó, mở trình duyệt: `http://127.0.0.1:16201`, đăng nhập bằng `DDTANK_ADMIN_PASSWORD`.

Nếu `docker compose logs game` báo `login failed for user 'ddtank'` và dịch vụ **fighting** không start:
mật khẩu DB trong `deploy/docker/.env` đang khác mật khẩu user `ddtank` trong MariaDB (hay gặp khi build trên
máy code rồi upload, hoặc `.env` bị sinh lại). Chạy mục **4** trong `quan_ly_server.cmd`,
hoặc trên server: `cd ~/DDTank41-Linux && bash deploy/docker/sync-db-password.sh`, rồi `docker compose up -d`.

---

## 8. Đổi link CDN (nơi tải hình ảnh và âm thanh)

Server lấy hình ảnh và âm thanh theo thứ tự:

1. `deploy/docker/data/resource/`: bộ tài nguyên riêng của anh (nếu có)
2. `deploy/docker/data/resource-cache/`: file đã tải về trước đó
3. Link CDN `DDTANK_RESOURCE_UPSTREAM` (mặc định `http://gunny.vcdn.vn/`), tải xong thì lưu vào mục 2

Trình duyệt người chơi luôn lấy file qua server Pi (`http://IP-CUA-PI:16200/resource/...`), không gọi CDN trực tiếp.
Vì vậy muốn đổi CDN **chỉ cần sửa 1 dòng**:

```bash
cd ~/DDTank41-Linux/deploy/docker
nano .env
```

Sửa dòng:

```
DDTANK_RESOURCE_UPSTREAM=http://link-cdn-moi.com/
```

(Lưu file trong nano: `Ctrl+O`, `Enter`, `Ctrl+X`.) Rồi áp dụng:

```bash
docker compose up -d
```

Ghi chú:
- Bộ tài nguyên đã được **nén và đưa vào GitHub** trong `deploy/resource-cache-pack/` (10 phần, mỗi phần ≤90 MB).
  Khi cài server lần đầu hoặc mỗi lần upload, `quan_ly_server.cmd` tự giải nén vào `deploy/docker/data/resource-cache/`.
  Server mới clone vì thế không cần gọi CDN từng file (tránh lỗi 404 / mất hình).
  Có thể tự giải nén bằng `bash deploy/unpack-resource-cache.sh`, hoặc chọn mục **5** trong `quan_ly_server.cmd`
  nếu server cũ chưa có tài nguyên.
- Link CDN mới phải có **cùng cấu trúc thư mục** với CDN VNG (vd `image/map/1/icon.png`, `sound/1001.flv`).
- File đã nằm trong `resource-cache/` luôn được dùng trước, không tải lại từ CDN.
- **Nên giữ** CDN VNG làm dự phòng: file nào còn thiếu trên Pi sẽ tự tải bổ sung.
- Để **tắt hẳn** việc tải từ CDN (chỉ dùng file đã có trên Pi): để trống `DDTANK_RESOURCE_UPSTREAM=`.
  File thiếu khi đó sẽ không hiện (hình trống / không có tiếng). Chỉ chạy được với bản code đã sửa
  (bản gốc khi tắt CDN thì không đọc `resource-cache/`, mất hết hình).
- Có bộ tài nguyên đầy đủ riêng thì chép vào `deploy/docker/data/resource/` (ưu tiên cao nhất).

---

## 9. Tải trước toàn bộ hình ảnh, âm thanh về Pi

Mặc định game chỉ tải file khi có người cần. Script `download-resources.py` tải trước khoảng 1 GB để:
- người chơi không bị chậm lúc file chưa có;
- vẫn chơi được nếu sau này CDN VNG đóng.

Script đọc danh sách file từ dữ liệu game có sẵn trong code, tải thẳng từ CDN, **không cần server đang chạy**.

### 9.1. Chép script từ máy Windows lên Pi

**Trên máy Windows** (CMD hoặc PowerShell):

```cmd
scp "D:\Gunny4.1 linux\DDTank41-Linux\deploy\download-resources.py" tenuser@IP-CUA-PI:~/DDTank41-Linux/deploy/
```

### 9.2. Chạy trên Pi

Thử trước (chỉ đếm, không tải):

```bash
cd ~/DDTank41-Linux
python3 deploy/download-resources.py --dry-run
```

Tải thật, chạy nền (tắt SSH vẫn tiếp tục tải):

```bash
cd ~/DDTank41-Linux
sudo -v
sudo nohup python3 deploy/download-resources.py --jobs 4 --delay 0.1 > ~/download.log 2>&1 &
```

> Cần `sudo` vì thư mục `resource-cache` thuộc về user của Docker. Mỗi lần server khởi động lại
> sẽ tự chỉnh lại quyền, nên không ảnh hưởng gì.

Xem tiến độ:

```bash
tail -f ~/download.log      # Ctrl+C để thoát xem, script vẫn chạy
```

Kiểm tra dung lượng đã tải:

```bash
sudo du -sh ~/DDTank41-Linux/deploy/docker/data/resource-cache
```

Dừng giữa chừng:

```bash
sudo pkill -f download-resources.py
```

Chạy lại lệnh tải thì nó **tải tiếp phần còn thiếu**, bỏ qua file đã có và file CDN không có
(ghi trong `resource-cache/.prefetch-missing.txt`; thêm `--retry-missing` để thử lại các file đó).

Tải từ CDN khác thì thêm `--cdn`:

```bash
sudo nohup python3 deploy/download-resources.py --cdn http://link-cdn-moi.com/ > ~/download.log 2>&1 &
```

Lưu ý: không nên tăng `--jobs` quá cao, dễ bị CDN chặn. Trên Pi 4 với `--jobs 4`, toàn bộ mất vài giờ.

---

## 10. Backup database mỗi ngày (4 giờ sáng)

```bash
mkdir -p ~/backup
cat > ~/backup/backup.sh <<'EOF'
#!/bin/bash
cd ~/DDTank41-Linux/deploy/docker
docker compose exec -T mariadb sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb-dump -uroot -P16207 --routines --databases Project_Player34 Project_Game34 Db_Membership' | gzip > ~/backup/ddtank-$(date +%F).sql.gz
find ~/backup -name 'ddtank-*.sql.gz' -mtime +7 -delete
EOF
chmod +x ~/backup/backup.sh
(crontab -l 2>/dev/null; echo "0 4 * * * $HOME/backup/backup.sh") | crontab -
```

Giữ 7 bản gần nhất. Thỉnh thoảng chép `~/backup` ra máy khác (phòng thẻ SD hỏng), **trên máy Windows**:

```cmd
scp -r tenuser@IP-CUA-PI:~/backup D:\backup-gunny
```

## 11. Cho bạn bè ngoài mạng LAN vào chơi (NAT ra Internet)

Có 2 kiểu vào game, cần mở cổng khác nhau:

| Người chơi dùng | Cổng cần mở |
|---|---|
| Chrome / Edge / Firefox bản mới (game chạy bằng Ruffle) | 16200 |
| **FlashBrowser** hoặc Flash Player Projector (Flash thật) | 16200 **và 16202** |

1. Vào router, **port forward (NAT)** 2 cổng TCP về IP của Pi (vd `192.168.70.8`):
   - `16200` → `192.168.70.8:16200`
   - `16202` → `192.168.70.8:16202`
2. Đổi địa chỉ công khai thành **IP WAN** (xem tại https://whatismyip.com) hoặc **tên miền**:

```bash
cd ~/DDTank41-Linux/deploy/docker
nano .env           # sửa: DDTANK_PUBLIC_URL=http://IP-WAN:16200
docker compose up -d
```

Server tự lấy phần host trong `DDTANK_PUBLIC_URL` (vd `IP-WAN`) làm địa chỉ game server cho FlashBrowser,
không cần sửa database.

Lưu ý:
- **IP WAN nhà mạng thường thay đổi.** Nên dùng tên miền DDNS miễn phí (No-IP, DuckDNS, hoặc DDNS có sẵn
  trong router) rồi đặt `DDTANK_PUBLIC_URL=http://ten-mien-cua-anh:16200`.
- Sau khi đổi sang IP WAN, **người trong mạng LAN cũng vào bằng địa chỉ WAN**. Router phải hỗ trợ
  *NAT loopback / hairpin NAT* (đa số router có). Nếu router không hỗ trợ, người trong LAN sẽ không vào được.
- Một số nhà mạng dùng CGNAT (IP WAN trong router khác IP ở whatismyip.com): khi đó port forward không
  có tác dụng, phải gọi tổng đài xin IP public (IP tĩnh/IP động riêng).
- Muốn đóng cổng 16202 (chỉ cho chơi bằng trình duyệt): thêm `DDTANK_GAME_BIND=127.0.0.1` vào `.env`.
- **Đổi mật khẩu Pi** (`passwd`) trước khi mở ra Internet.

---

## Lệnh hay dùng

```bash
cd ~/DDTank41-Linux/deploy/docker
docker compose ps               # trạng thái
docker compose logs -f game     # xem log
docker compose restart          # khởi động lại server
docker compose down             # tắt server
docker compose up -d            # bật lại / áp dụng thay đổi trong .env
free -h                         # RAM còn trống
vcgencmd measure_temp           # nhiệt độ Pi (nên dưới 70°C)
```

---

## 12. Cập nhật server từ máy Windows (quan_ly_server.cmd)

Sửa code trong thư mục `DDTank41-Linux` trên máy Windows, rồi **nhấp đúp `quan_ly_server.cmd`**
(`upload_pi.cmd` mở đúng menu này). Cần cài sẵn trên Windows: Git for Windows, .NET SDK 8 trở lên, PuTTY.

```
=================== QUAN LY SERVER GUNNY ===================
  1. Doi domain (link) server
  2. Chon loai may va che do build
  3. Build (thuong hoac full) va upload len server, chay dich vu
  4. Sua mat khau DB (ddtank) - khi Fighting bao login failed
  5. Giai nen resource-cache tu GitHub len server (neu chua co)
  6. Upload nhanh file khong can build (webshop, swf/xml/anh/css/js, script)
  0. Thoat (server van chay)
```

### 12.1. Chọn server

Mục 3, 4, 5, 6 đều hỏi server trước. Máy mới có danh sách trống: chọn **N** để nhập IP/domain, cổng SSH, user,
mật khẩu, thư mục game (vd. `DDTank41-Linux` trong home, hoặc đường dẫn tuyệt đối `/opt/DDTank41-Linux`) và tên server.
Menu kiểm tra kết nối, nhận loại CPU (ARM hay x64), hỏi có lưu lại không. Danh sách lưu trong
`deploy/local/servers.txt` **chỉ trên PC này** (không lên GitHub). Lần sau nhấn Enter là chọn server dùng lần trước.
Server mới chưa có Docker / code game thì menu tự cài (cần mật khẩu sudo).

### 12.2. Nên chọn mục nào?

| Đã sửa gì | Chọn | Game khởi động lại? |
|---|---|---|
| Code C# (`.cs`, `.csproj`), cấu hình server (`App.config`), file ngôn ngữ `.txt`, `start.sh`, Dockerfile, `docker-compose.yml`, `Tank.Request` | **Mục 3** | Có (người chơi bị ngắt 1–3 phút) |
| Chỉ webshop / trang GM (`deploy/webshop/src`: PHP, JS, CSS) | **Mục 6** | Không |
| Chỉ client hoặc file tĩnh: `Source Flash/FlashSV1` (swf, xml, `1.png`, `2.png`, ảnh), `Tank.Flash`, `GameAdmin` (css, js, ảnh, html) | **Mục 6** | Không |
| Script `deploy/*.sh`, `deploy/docker/*.sh` | **Mục 6** | Không |
| Không chắc | **Mục 3**, rồi **mục 6** | Có |

Nên chạy **mục 6 sau mỗi lần chạy mục 3**: mục 3 chỉ gửi file khác so với GitHub, nên file đã đẩy lên GitHub mà
chưa upload (vd. client `2.png` sau khi đồng bộ từ máy khác) sẽ bị bỏ qua; mục 6 so từng file với server nên bù được.

### 12.3. Mục 3: build và upload

1. Chọn server (12.1).
2. Chọn **kiểu build** (lựa chọn được nhớ cho lần sau):
   - **1. Build thường**: chỉ build service có mã thay đổi (nhanh). Kết quả được cache theo kiến trúc trong
     `deploy/local/build-cache/`.
   - **2. Build full**: build lại dll của tất cả service. Dùng khi build thường bị lỗi lạ, khi đổi máy/kiến trúc,
     hoặc khi không chắc service nào bị ảnh hưởng.
3. Menu build server trên PC cho đúng loại CPU, gom bản build + các file đã sửa (so với GitHub), nén (~60 MB),
   upload lên server.
4. Trên server chỉ **đóng gói image** (`deploy/docker/Dockerfile.prebuilt`, không biên dịch) và khởi động lại,
   hiện tiến độ ngay trong cửa sổ, đợi tới `All services are running`. Cuối cùng kiểm tra webshop (cổng 16210).

Đóng cửa sổ giữa chừng thì bước trên server **vẫn chạy tiếp** (xem lại bằng `tail -f ~/rebuild.log`).
Nếu lỗi xảy ra **lúc build trên PC** (chưa tới bước upload) thì server không đổi gì: sửa lỗi rồi chạy lại,
có thể chọn build full. Đừng chạy `dotnet build` khác cùng lúc với mục 3 (dễ khóa file).
Báo `Khong chep duoc ban build moi ... (file dang bi mo?)` hoặc `mv: ... Permission denied`: Windows đang giữ file
dll vừa build (phần mềm diệt virus đang quét, cửa sổ Explorer mở thư mục `deploy/local/build-cache`, hoặc một lần build
khác chưa tắt). Đợi vài giây, đóng các cửa sổ đó rồi chạy lại mục 3; service bị thiếu trong cache sẽ được build lại.

Mục **2** chọn loại CPU (ARM 64-bit cho Raspberry Pi / Orange Pi, x64 cho PC / VPS) và kiểu build mặc định,
có thể build thử trên PC mà không upload.

### 12.4. Mục 6: upload nhanh, không build

1. Chọn server (12.1).
2. Menu so **từng file** trên PC với file trên server và liệt kê:
   - `[webshop]` file trong `deploy/webshop/src`: container webshop đọc thẳng thư mục này, có hiệu lực ngay.
   - `[game web]` file tĩnh của client/trang web: ghi vào thư mục server **và** chép vào container game đang chạy
     (`docker cp`), có hiệu lực ngay; lần build sau vẫn giữ.
   - `[script]` script trên server: dùng từ lần chạy sau.
   - Danh sách **"CAN BUILD"**: file đã sửa nhưng phải dùng mục 3 (menu không upload các file này).
3. Gõ **Y** để upload. Menu kiểm tra cú pháp PHP, làm mới danh sách vật phẩm webshop, báo mã HTTP của webshop
   (16210) và game (16200).
4. Trên trình duyệt bấm **Ctrl+F5** để tải lại CSS/JS; người chơi tải lại trang game để nhận client mới.

Mục 6 **không bao giờ** gửi `Tank.Request`: game tự ghi lại các file XML trong đó khi đang chạy (bảng xếp hạng,
`LoadPVEItems.xml`, `QuestList.xml`), chép đè sẽ mất dữ liệu mới. Mục 6 cũng không xóa file trên server.

### 12.5. Lưu ý khác

- Sửa ActionScript trong `Source Flash/src`: phải chạy `deploy/patch-client.sh` (biến `FFDEC` trỏ tới `ffdec.jar`)
  để cập nhật `Source Flash/FlashSV1/2.png`, rồi upload bằng **mục 6**. Chỉ sửa file `.as` thì client chưa đổi.
- Các handler `.ashx.cs` trong `Tank.Request` được `Tank.Web` biên dịch khi publish; không cần build DLL riêng.
- Sửa xong và chạy ổn thì đẩy code lên GitHub bằng `dong_bo_github.cmd` (một nhánh `main` dùng chung nhiều máy).
- Server chạy nền: thoát menu hay khởi động lại Pi thì server vẫn chạy.

Muốn build trên Pi như cũ (không dùng PC):

```bash
cd ~/DDTank41-Linux/deploy/docker
docker compose up -d --build
```

---

## 13. Webshop (Apache + PHP, cổng 16210)

Webshop chạy trong container riêng `webshop` (code ở `deploy/webshop/`). Container đọc thẳng thư mục
`deploy/webshop/src` trên server, nên sửa PHP/JS/CSS chỉ cần **mục 6** (12.4), không cần build.

| Trang | Địa chỉ | Dùng cho |
|---|---|---|
| Webshop – tab **Người chơi** | `http://vlcm.ddns.net:16210/` | Đăng nhập bằng tài khoản game; duyệt vật phẩm theo loại (có hình), giới tính (Nam/Nữ/Dùng chung) hoặc tìm theo tên/ID, xem chỉ số và mô tả; chọn tối đa 5 món vào giỏ rồi nhận chung 1 thư (miễn phí) |
| Webshop – tab **GM** | `http://vlcm.ddns.net:16210/admin.php` | Mật khẩu = `DDTANK_ADMIN_PASSWORD`. Có cấu hình server, gửi thư/vật phẩm/tiền, thông báo máy chủ, hệ số Xu/Vàng/Kinh nghiệm/Lễ kim nhận từ trận đấu (mặc định x1, không còn trần x10; giới hạn theo số nguyên máy chủ), quản lý **vật phẩm nhiệm vụ** (sửa thưởng nhiệm vụ có sẵn hoặc tạo nhiệm vụ mới từ mẫu điều kiện), và cấu hình **rớt đồ phó bản** (danh sách đã cài nhóm theo phó bản, bấm để xem từng độ khó, tích chọn để xóa nhiều mục). Người chơi nhận quà sự kiện ở webshop hoặc trong game tại **Đặc sắc → Sự kiện**; mỗi tài khoản nhận một lần. Danh sách vật phẩm lọc được theo **nguồn** (Shop, Rơi đồ, Phó bản, Nhiệm vụ...) |

- Vật phẩm gửi vào **thư trong game**, vĩnh viễn, không trừ xu. Người đang online nhận thư ngay.
- Webshop chỉ cho nhận vật phẩm có trong game (bán ở shop, rơi ở phó bản, thưởng nhiệm vụ, sự kiện...) và
  **đủ 23 huy hiệu**. Sau khi sửa database game (thêm shop, phó bản...), vào tab GM **Cấu hình server** bấm cập nhật danh sách.
- Hình vật phẩm lấy từ chính server game (cổng 16200), **không cần NAT thêm cổng CDN**.
- Router: NAT thêm **TCP 16210 → 192.168.70.230:16210**.
- Tùy chọn trong `.env` (sửa xong chạy `docker compose up -d`):
  - `WEBSHOP_DAILY_LIMIT=20`: mỗi tài khoản nhận tối đa 20 lần/ngày (mặc định 0 = không giới hạn).
  - `WEBSHOP_MAX_STRENGTHEN=12`: cấp cường hóa cao nhất được chọn (0–15).
  - `DDTANK_WEBSHOP_BIND=127.0.0.1`: tắt webshop với bên ngoài.
- Lịch sử nhận đồ: bảng `Project_Player34.Webshop_Log`.

### 13.1. Tab GM: Nhiệm vụ

- **Chọn nhiệm vụ:** gõ tên hoặc ID vào ô **Lọc** bên trái combobox (không cần dấu, không phân biệt hoa thường),
  combobox chỉ còn các nhiệm vụ khớp. Ô lọc tương tự có ở **Mẫu điều kiện** và ở combobox **Phó bản** của tab Rớt đồ.
- **Thêm vật phẩm thưởng:** bấm "Chọn vật phẩm cho nhiệm vụ đang sửa", rồi bấm vật phẩm ở khung **Chọn vật phẩm**
  (tối đa 20 món). Bấm **Lưu vật phẩm thưởng**; máy chủ nạp lại nhiệm vụ, áp dụng cho lần nhận nhiệm vụ sau.
- Các cột của mỗi vật phẩm:

  | Cột | Ý nghĩa |
  |---|---|
  | SL | Số lượng |
  | Hạn ngày | Số ngày dùng, 0 = vĩnh viễn |
  | Cường hóa | Cấp cường hóa (0–15) |
  | Công / Thủ / Nhanh / May mắn | Chỉ số **hợp thành** cộng thêm (0–50), không đổi chỉ số gốc của vật phẩm |
  | Chọn lựa | Có tick: người chơi **chọn 1 món** trong các món có tick; món không tick thì nhận hết |
  | Tính SL, Khóa | Hiện game chưa dùng: vật phẩm thưởng nhiệm vụ luôn bị khóa và nhận đúng SL |

- **Thưởng riêng cho nam và nữ:** cho cả đồ nam và đồ nữ vào **cùng một danh sách**. Game tự lọc theo giới tính
  của vật phẩm: nhân vật nam chỉ thấy và nhận đồ nam, nhân vật nữ chỉ đồ nữ; đồ dùng chung (đạo cụ, đá, vũ khí...)
  thì ai cũng nhận. Ở khung Chọn vật phẩm, lọc giới tính **Nam** / **Nữ** để tìm đồ. Đồ dùng chung không chia
  riêng theo giới tính được.
- Sau khi lưu, nếu hiện "Chưa làm mới được resource QuestList.xml ... quyền IP quản trị": server đang chạy bản cũ,
  cần chạy **mục 3** một lần (bản mới cho phép container webshop làm mới file này). Tab Rớt đồ dùng chung cơ chế
  này cho `LoadPVEItems.xml`.
