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

## 12. Cập nhật code từ máy Windows lên Pi (upload_pi.cmd)

Sửa code trong thư mục `DDTank41-Linux` trên máy Windows, rồi **nhấp đúp `upload_pi.cmd`** (hoặc `quan_ly_server.cmd`):

1. **Chọn server để upload.** Máy mới sẽ hiện danh sách trống; chọn **N** để nhập IP/domain, cổng SSH, user,
   mật khẩu, thư mục game và tên server. Cấu hình được lưu trong `deploy/local/servers.txt` trên PC này
   (thư mục bị Git bỏ qua), không nằm trong GitHub. Các lần sau chỉ cần chọn server đã lưu.
2. **Build server trên PC** cho Pi. Trong `quan_ly_server.cmd`, mục **2** cho chọn build full hoặc chỉ build service
   có đầu vào thay đổi; kết quả được cache riêng theo kiến trúc trong `deploy/local/build-cache/`.
   Lần đầu hoặc khi đổi kiến trúc sẽ build full.
3. Chọn mục **3** để build và upload. Nếu cấu hình server chưa lưu, menu sẽ kiểm tra kết nối và hỏi có lưu thông tin
   vào PC để lần sau dùng lại không.
4. Gom bản build + các file đã sửa (so với code gốc GitHub), nén lại (~60 MB), rồi upload lên Pi.
5. Trên Pi chỉ **đóng gói image** (`deploy/docker/Dockerfile.prebuilt`, không biên dịch) và khởi động lại server,
   hiện tiến độ ngay trong cửa sổ, đợi tới `All services are running`.

Nếu sửa ActionScript trong `Source Flash/src`, cần chạy `deploy/patch-client.sh` với biến `FFDEC` trỏ tới
`ffdec.jar` trước khi upload; script cập nhật `Source Flash/FlashSV1/2.png`. Chỉ upload file `.as` thì client game
chưa nhận thay đổi giao diện.

Đóng cửa sổ giữa chừng thì bước trên Pi **vẫn chạy tiếp** (xem lại bằng `tail -f ~/rebuild.log`).
Server chạy nền: thoát ra hay khởi động lại Pi thì server vẫn chạy.

Thêm, sửa hoặc xóa server đã lưu: dùng mục upload trong menu quản lý server; danh sách này chỉ lưu trên PC.
Cần cài sẵn trên Windows: Git for Windows, .NET SDK 8 trở lên, PuTTY.
Các handler `.ashx.cs` trong `Tank.Request` được `Tank.Web` biên dịch khi publish; không cần build riêng DLL cũ của `Tank.Request`.

Muốn build trên Pi như cũ (không dùng PC):

```bash
cd ~/DDTank41-Linux/deploy/docker
docker compose up -d --build
```

---

## 13. Webshop (Apache + PHP, cổng 16210)

Webshop chạy trong container riêng `webshop` (code ở `deploy/webshop/`), tự build khi chạy `upload_pi.cmd`
hoặc `docker compose up -d --build`.

| Trang | Địa chỉ | Dùng cho |
|---|---|---|
| Webshop – tab **Người chơi** | `http://vlcm.ddns.net:16210/` | Đăng nhập bằng tài khoản game; duyệt vật phẩm theo loại (có hình), giới tính (Nam/Nữ/Dùng chung) hoặc tìm theo tên/ID, xem chỉ số và mô tả; chọn tối đa 5 món vào giỏ rồi nhận chung 1 thư (miễn phí) |
| Webshop – tab **GM** | `http://vlcm.ddns.net:16210/admin.php` | Mật khẩu = `DDTANK_ADMIN_PASSWORD`. Có cấu hình server, gửi thư/vật phẩm/tiền, thông báo máy chủ, hệ số Xu/Vàng/Kinh nghiệm/Lễ kim nhận từ trận đấu (mặc định x1, không còn trần x10; giới hạn theo số nguyên máy chủ), quản lý **vật phẩm nhiệm vụ** (sửa thưởng nhiệm vụ có sẵn hoặc tạo nhiệm vụ mới từ mẫu điều kiện), và cấu hình **rớt đồ phó bản** (danh sách đã cài nhóm theo phó bản, bấm để xem từng độ khó, tích chọn để xóa nhiều mục). Người chơi nhận quà sự kiện ở webshop hoặc trong game tại **Đặc sắc → Sự kiện**; mỗi tài khoản nhận một lần. Danh sách vật phẩm lọc được theo **nguồn** (Shop, Rơi đồ, Phó bản, Nhiệm vụ...) |

- Vật phẩm gửi vào **thư trong game**, vĩnh viễn, không trừ xu. Người đang online nhận thư ngay.
- Hình vật phẩm lấy từ chính server game (cổng 16200), **không cần NAT thêm cổng CDN**.
- Router: NAT thêm **TCP 16210 → 192.168.70.230:16210**.
- Tùy chọn trong `.env` (sửa xong chạy `docker compose up -d`):
  - `WEBSHOP_DAILY_LIMIT=20`: mỗi tài khoản nhận tối đa 20 lần/ngày (mặc định 0 = không giới hạn).
  - `WEBSHOP_MAX_STRENGTHEN=12`: cấp cường hóa cao nhất được chọn (0–15).
  - `DDTANK_WEBSHOP_BIND=127.0.0.1`: tắt webshop với bên ngoài.
- Lịch sử nhận đồ: bảng `Project_Player34.Webshop_Log`.
