# Bản đồ code — DDTank 4.1 Linux

Tra cứu nhanh: muốn sửa tính năng nào thì vào file nào, và những chỗ dễ sai. Cập nhật file này khi đổi cấu trúc.
Lịch sử thay đổi tính năng: `CHANGES.md`. Hướng dẫn cài/chạy Pi: `HUONG-DAN-RASPBERRY-PI.md`.

---

## 1. Các thành phần và cổng

Tất cả server .NET 8 chạy chung container `game` (`deploy/docker/start.sh` khởi động lần lượt), webshop và MariaDB là 2 container riêng
(`deploy/docker/docker-compose.yml`).

| Thành phần | Thư mục | Cổng | Vai trò |
|---|---|---|---|
| Tank.Web | `Tank.Web/` (+ handler `.ashx.cs` của `Tank.Request/`) | 16200 | Trang chơi (Ruffle), HTTP API cho client (`/Request/...`), file tĩnh `/flash`, `/resource`, WebSocket → socket game |
| GameAdmin.Web | `GameAdmin.Web/` (+ giao diện cũ `GameAdmin/`) | 16201 (chỉ 127.0.0.1) | RPC quản trị `POST /Admin/mainRequest.ashx/{method}` = các hàm static trong `AdminMethods.cs` |
| Game.Server (Road) | `Game.Server/`, chạy bằng `Road.Service/` | 16202 | Server game chính: nhân vật, túi đồ, phòng, phó bản (PVE chạy ở đây), guild |
| Center.Server | `Center.Server/`, `Center.Service/` | 16203, WCF 16205/16206 | Đăng nhập, điều phối, phát lệnh `Reload` (`eReloadType`) xuống các Game.Server |
| Fighting.Server | `Fighting.Server/`, `Fighting.Service/` | 16204 | Ghép trận PVP (`ProxyRoomMgr`), gọi AutoBot, chạy trận PVP (dùng `Game.Logic`) |
| Webshop + trang GM (PHP) | `deploy/webshop/src/` | 16210 | `index.php` cho người chơi, `admin.php` trang GM, `api.php` JSON API, `lib.php` hàm chung |
| MariaDB | `Database/mariadb/` | 16207 | `Project_Player34` (người chơi, `Server_Config`, bảng `Webshop_*`), `Project_Game34` (dữ liệu game), `Db_Membership` (tài khoản) |
| Client Flash | `Source Flash/src/` (AS3), bản đóng gói `Source Flash/FlashSV1/` | — | Patch vào client bằng `deploy/patch-client.sh` (cần FFDec) |
| App mobile | `mobile/GunnyApp/` | — | App Android/iOS mở trang game trong WebView (Ruffle) + phím bấm ảo; link server trong `AppSettings.cs` |

## 2. Thư viện dùng chung

- `Bussiness/GameProperties.cs`: mọi cấu hình đọc từ bảng `Server_Config` qua `[ConfigProperty(tên, mô tả, mặc định)]`,
  nạp bằng `GameProperties.Refresh()`. Thêm biến cấu hình mới ở đây.
  - Hệ số thưởng: `MatchMoneyRate`, `MatchGoldRate`, `MatchExperienceRate`, `MatchGiftTokenRate`, hàm `MatchRate()` (nhân 64-bit, chặn ở int.MaxValue).
  - `AutoBotWaitSeconds`: số giây chờ người thật trước khi gọi bot (0 = ngay).
- `Bussiness/ServiceBussiness.cs`: `GetServerPropertyByKey` / `UpdateServerPropertyByKey` → thủ tục `SP_Server_Config_Update`
  (tự INSERT nếu chưa có dòng, không cần migration khi thêm key mới).
- `Bussiness/Protocol/eReloadType.cs`: các loại reload (`gameproperties`, `quest`, `item`, `shop`...).
- `Game.Logic/`: chạy trong **cả** Game.Server (PVE) và Fighting.Server (PVP) → mọi cấu hình dùng trong Game.Logic phải được
  nạp ở cả hai tiến trình.
  - `PVEGame.cs`: phó bản nhiều ải, lật thẻ, thưởng cuối ải. `PVPGame.cs`: thưởng trận PVP. `BaseGame.cs`: hộp rơi trong trận.
  - `Phy/Object/Player.cs` (bắn hộp), `Phy/Object/SimpleNpc.cs` (hạ quái): Xu/Vàng/Lễ kim trong trận.
  - `Actions/CheckPVEGameStateAction.cs`: máy trạng thái phó bản.
  - `DungeonDropMgr.cs`: đồ rớt phó bản do GM cài (bảng `Project_Player34.Webshop_Dungeon_Drop`, đọc lại mỗi 60 giây).
  - `Protocol/eFightPackageType.cs`: mã gói tin Game.Server ↔ Fighting.Server.
- `SqlDataProvider/`: MariaDB qua MySqlConnector, giả lập cách gọi stored procedure kiểu SQL Server.
- `Game.Server/GamePlayer.cs`: cộng tiền/exp cho người chơi (`AddMoney`, `AddGold`, `AddGiftToken`, `AddGP`), đều chặn
  ở giá trị tối đa (`AddCapped`, `ScaleCapped`).

## 3. Muốn sửa gì thì vào đâu

### A. Ghép trận PVP, bot, trận tự do
- `Fighting.Server/Rooms/ProxyRoomMgr.cs`: `PICK_UP_INTERVAL = 5000` (5 giây/lượt ghép), `AUTO_BOT_WAIT_TICKS`
  (tính từ `GameProperties.AutoBotWaitSeconds`), `PickUpRooms()` ghép người/bot, `RequestAutoBotUnsafe()`.
- `Fighting.Server/Rooms/AddRoomAction.cs`: phòng vừa vào hàng chờ → gọi bot ngay nếu chờ = 0.
- `Fighting.Server/FightServer.cs`: khởi động (nạp `GameProperties` trước `ProxyRoomMgr.Start()`).
- Bot phía game server: `Game.Server/RingStation/`, `Game.Server/Managers/RobotManager.cs`.

### B. Thưởng trận và hệ số nhân
- Hệ số đặt ở trang GM → `Server_Config`. Áp dụng tại: `PVPGame.cs`, `PVEGame.cs` (exp cuối ải, lật thẻ `TakeCard`),
  `Player.cs`, `SimpleNpc.cs`. Không có trần x10 (cả JS, `AdminMethods.cs` và `MatchRate`).

### C. Phó bản
- Luồng giữa các ải: hết ải → `PVEGame.GameOver()` đặt `Ready = false` → lật thẻ → trạng thái `SessionPrepared` chờ
  `IsAllReady()` → chủ phòng gửi gói **82** (`GameUserStartHandler` → `MissionStart`) hoặc người chơi gửi GAME_CMD **116**
  (`Game.Logic/Cmd/MissionPrepareCommand.cs`). Kẹt "0/1 ready" = gói 82/116 không tới được game.
- Đồ rớt GM: `DungeonDropMgr.cs` (thay hẳn đồ rớt gốc khi có cấu hình). Chia như bộ bài: mỗi bàn 21 lá xáo danh sách
  theo `PVEGame.m_cardDeal` (đổi sau `SendShowCards`), lá `index` nhận món `index` của thứ tự đó (lặp lại nếu < 21 món), rồi
  tung tỉ lệ của món. ≥ 21 món thì không lá nào trùng. Danh sách món chỉ nằm trong DB (tab GM `drop`), code không giữ ID món.
  Mỗi người lật 2 lá sau mỗi ải thắng còn ải sau, và 2 lá khi phá đảo (`CanTakeOut`); lá còn lại chỉ để xem.
- Vũ khí biến hình khi cường hóa: bảng `Project_Game34.Item_Strengthen_Goods` (`Level`, `CurrentEquip` → `GainEquip`,
  `OrginEquip`), vd. 7196 +12 → 71962. Bảng thiếu nhiều vũ khí, nhưng bản biến hình luôn có ID = ID gốc × 10 + 1..4 và
  trùng tên (vd. 7217 → 72172). Chỉ vũ khí (loại 7) có bản biến hình. Khi xếp hạng hoặc phát đồ +0 thì bỏ các bản này, chỉ
  dùng bản gốc; đồ +12 thì dùng bản +12 (`GainEquip` ở `Level` 12, nếu không có thì ID gốc × 10 + 2).
- Điều kiện nhiệm vụ loại 5 (`GameFightByRoomCondition`, "Tham gia N trận"): `Para1` 0 trận xếp hạng (Match), 1 phòng tự do,
  2 thám hiểm, 4 phó bản, -1 mọi trận; `Para2` = số trận. Loại 6 tương tự nhưng phải thắng. ID nhiệm vụ mới phải trong 1–1600
  (bitset `QuestSite`), webshop cấp từ 1600 trở xuống. Cột `Quest.QuestID` là nhóm hiển thị trong client
  (`QuestBubbleMode.as`): 0 [chính], 1 [phụ], 2 hằng ngày, 3 [Sự kiện], 4 VIP. Mỗi nhóm chỉ hiện 4 dòng, còn lại phải cuộn
  (`QuestCateListView.MAX_LIST_LENGTH`); [Sự kiện] và hằng ngày có hàng chục nhiệm vụ mở, nhiệm vụ mới dễ bị chìm → nên để
  nhiệm vụ tự tạo ở [phụ]. Server có giao mà không thấy: xem `QuestData` của người chơi (`IsComplete` 0 = đang mở). `QuestList.xml` trong `Tank.Request` nén zlib (`gzuncompress`).
  Độ khó: 0 Dễ, 1 Thường, 2 Khó, 3 Anh hùng, 4 Sử thi, -1 mọi độ khó.
- Danh sách đồ hiện trong phòng phó bản: client đọc `LoadPVEItems.xml` lúc vào game
  (`Source Flash/src/ddt/loader/StartupResourceLoader.as`), và đọc lại (tối đa 10 giây/lần) mỗi khi khung thông tin phòng
  hiện hoặc đổi phó bản/độ khó: `MapManager.refreshDungeonDrops` cập nhật tại chỗ các `DungeonInfo.*TemplateIds`,
  `MissionRoomBigMapInfoPanel.updateDropList` vẽ lại. URL thêm tham số `t` vì `LoaderManager` giữ loader theo URL.
  File do `Tank.Request/LoadPVEItems.ashx.cs` tạo (đã gộp đồ GM, chỉ độ khó 0–3 vì client không có ô Sử thi).
  Webshop gọi tạo lại sau khi lưu (`lib.php: rebuild_request_resource`). Không cần F5.

### D. Webshop và trang GM
- `admin.php`: các tab `config` (Cấu hình server: tùy chọn bật/tắt, hệ số thưởng, thời gian chờ bot, cập nhật danh sách vật phẩm),
  `mail`, `notice`, `quest`, `drop` (danh sách đã cài nhóm theo phó bản → độ khó bằng `<details>`, checkbox `dPick`
  gửi `ids[]` cho action `drop_delete` xóa nhiều dòng; không còn tab sự kiện). JS của mỗi tab nằm trong `page_foot('...')` là **chuỗi PHP nháy đơn**:
  không dùng dấu `'` trong JS ở đó.
- `api.php`: các `case` → `options`, `option_set`, `rates`, `rate_set` (dùng cho cả hệ số lẫn `AutoBotWaitSeconds`),
  `rebuild_items`, `item_stats`, `notices`, `notice_save`, `notice_delete`, `player`, `sendmail`,
  `quest_list`, `quest_get`, `quest_save_rewards`, `quest_create`, `drop_add`, `sendmoney`.
- `lib.php`: cấu hình từ biến môi trường (`cfg()`), tạo bảng `Webshop_*`, gửi đồ bằng `SendMailByAdmin` qua `admin_rpc()`,
  danh sách vật phẩm hợp lệ (`Webshop_Obtainable`, nguồn trong `ITEM_SOURCES`; đổi `ITEM_SOURCES` là danh sách tự dựng lại
  ở lần gọi sau nhờ `obtainable_version()`). Huy hiệu (CategoryID 40) được thêm thẳng vào `ITEM_SOURCES` vì chỉ 1/23 có nguồn rơi.
  Thẻ `<link>`/`<script>` trong `page_head`/`page_foot` có `style.css?v=N`, `app.js?v=N`: **tăng N** mỗi khi sửa 2 file đó.
- `app.js`: hàm chung `el`, `api`, `say`, `itemBrowser`, `filterSelect(input, select)` (ô lọc cho combobox, bỏ dấu; đổ lại
  option thì đặt `select.all = null`). Ô lọc dùng ở tab `quest` (`qExisting`, `qTemplate`, `qCopyFrom`) và `drop` (`dPve`), CSS `.filterPick`.
- Tab `quest`: "Chép thưởng từ nhiệm vụ khác" (`qCopyFrom`, `questCopyRewards`) chỉ gọi `quest_get` của nhiệm vụ nguồn và đổ
  vào bảng thưởng đang sửa hoặc bảng nhiệm vụ mới; chưa ghi gì cho tới khi bấm lưu/tạo.
- `GameAdmin.Web/AdminMethods.cs`: backend RPC — `GetGameOptions`/`SetGameOption` (bool), `GetGameRates`/`SetGameRate`
  (số nguyên, mỗi key có khoảng min/max/mặc định trong từ điển `GameRates`), `SendMailByAdmin`, thông báo...
- File PHP được mount thẳng vào container (`../webshop/src:/var/www/html:ro`): upload là có hiệu lực, không cần build image.
- Bảng webshop (trong `Project_Player34`): `Webshop_Event`, `Webshop_Event_Claim`, `Webshop_Dungeon_Drop`,
  `Webshop_Obtainable`, `Webshop_Log`.

### E. Reload cấu hình khi GM lưu
1. `AdminMethods` lưu `Server_Config` → `ReloadGameProperties()` → `CenterServiceClient.Reload("gameproperties")`.
2. Center phát `eReloadType.gameproperties` xuống Game.Server.
3. `Game.Server/LoginServerConnector.cs`: `GameProperties.Refresh()` + `BattleMgr.ReloadGameProperties()` gửi gói
   `eFightPackageType.RELOAD_GAME_PROPERTIES = 90` sang Fighting.Server.
4. `Fighting.Server/ServerClient.cs` nhận gói 90 → `GameProperties.Refresh()`.

### F. Sự kiện trong game (Đặc sắc → Sự kiện)
- Server: `Game.Server/Packets/Client/SpecialEventHandler.cs`, gói `ePackageType.SPECIAL_EVENT = 207`.
- Client: `Source Flash/src/ddt/view/NovicePlatinumCard.as`, `GameSocketOut.as`, `SocketManager.as`, `ePackageType.as`.
- Dữ liệu: `Webshop_Event` / `Webshop_Event_Claim` (mỗi tài khoản nhận 1 lần, dùng chung với webshop; người chơi nhận
  ở `index.php`). Trang GM đã bỏ tab tạo/xóa sự kiện (theo yêu cầu 12/2026): muốn thêm sự kiện phải ghi thẳng vào DB.

### G. Hệ thống khác trong Game.Server
- Túi đồ, cường hóa, tăng bậc, dát vàng, thẻ: `Game.Server/Packets/Client/*Handler.cs`.
- Nhiệm vụ: `Game.Server/Quests/`; dữ liệu nhiệm vụ client `QuestList.xml` (webshop tạo lại sau khi sửa ở tab Nhiệm vụ).
  Phát thưởng: `QuestInventory.Finish()`. Vật phẩm thưởng (`Quest_Goods`) lọc theo `NeedSex` của vật phẩm (server và client
  `QuestRewardView.as`/`TaskMainFrame.as`) → 1 danh sách chứa cả đồ nam lẫn nữ, mỗi giới chỉ nhận đồ của mình. `IsSelect` = chọn
  1 món trong các món có cờ. Công/Thủ/Nhanh/May mắn = `AttackCompose`... (chỉ số hợp thành cộng thêm, không phải chỉ số gốc).
  Lỗi đã biết, chủ server bảo **không sửa**: `IsBind` bị bỏ qua (luôn `IsBinds = true`), `IsCount` không nhân số lượng
  (vòng lặp chia xấp dùng `award.RewardItemCount` thay vì `tempCount`).
- Kịch bản AI phó bản/boss: `Game.Server/GameServerScript/AI/`.

## 4. Mã gói tin — kiểm tra trùng trước khi thêm

Gói tin client ↔ game dùng chung không gian mã 1 byte. Trước khi thêm mã mới phải kiểm tra **tất cả**:
- Server: `Game.Server/Packets/ePackageType.cs` và mọi `[PacketHandler(số, ...)]` trong `Game.Server/Packets/Client/`.
- Client: `Source Flash/src/ddt/data/socket/ePackageType.as`, `CrazyTankPackageType.as`, các `case` trong `SocketManager.as`.
- Mã đã gây lỗi: **82** là `GAME_MISSION_START` (bắt đầu ải tiếp theo), từng bị bảng Sự kiện chiếm → kẹt phó bản.
- Mã trống lúc kiểm tra (12/2026): 139, 140, 142, 143, 148–155, 157, 170, 208, 210, 211 (207 nay là SPECIAL_EVENT).
- Gói Game ↔ Fighting là không gian riêng (`eFightPackageType`), 90 = RELOAD_GAME_PROPERTIES.

## 5. Cache và file tĩnh (Tank.Web/Program.cs)

- `/flash` và `/Request` gửi `Cache-Control: no-cache` (trình duyệt hỏi lại, file không đổi chỉ nhận 304).
- `/Request` = thư mục `Tank.Request/` (`Web.RequestRoot`); `StaticsMgr.CurrentPath` trỏ cùng chỗ, các `.ashx` ghi XML vào đây.
- Các `.ashx` tạo XML chỉ chạy với IP trong danh sách AdminIP (`csFunction.ValidAdminIP`, danh sách trống = cho tất cả).
  `AdminIP` ở `Tank.Web/App.config` = `127.0.0.1|webshop`: mục là IP hoặc **tên máy** (phân giải mỗi lần kiểm tra, vì Docker có
  thể đổi IP container webshop). Webshop gọi sang `http://game:16200/Request/*.ashx` từ IP 172.x của mạng Docker;
  thiếu `webshop` thì trang GM báo "Chưa làm mới được resource ... quyền IP quản trị" (game trả "IP is not valid!").
- Các XML trong `Tank.Request/` trên container (bảng xếp hạng `CelebBy*`, `LoadPVEItems.xml`, `QuestList.xml`...) do game
  ghi lại khi chạy → **không chép đè** từ repo lên container đang chạy.
  Nhưng `Tank.Request/` nằm **trong image** (`Dockerfile.prebuilt` `COPY Tank.Request`): mỗi lần mục 3 tạo lại container,
  `LoadPVEItems.xml` và `QuestList.xml` trở về bản trong repo. Vì vậy Tank.Web khi khởi động tự tạo lại 2 file này từ DB
  (`Program.RebuildClientLists`, chạy nền, thử lại mỗi 10 s tối đa 30 lần khi DB chưa lên). Hai builder này **không ghi file
  khi đọc DB lỗi** (trả `Fail!`, giữ file cũ); các builder `.ashx` khác vẫn ghi danh sách rỗng khi lỗi DB. Làm mới bằng tay: nút
  "Làm mới dữ liệu hiển thị của client" ở tab GM **Cấu hình server** (`resource_status` / `resource_rebuild`,
  `CLIENT_RESOURCES` trong `lib.php`). Không chép 2 file từ server vào repo: bản trong repo là bản gốc, server tự tạo từ DB.

## 6. Client Flash dưới Ruffle — lưu ý khi sửa

- Client chạy bằng Ruffle 0.8.0 (trình giả lập Flash JS/WASM), cấu hình trong `Tank.Web/LegacyPages/PlayGamePage.cs`
  (`quality` low trên điện thoại / high trên PC, `deviceFontRenderer: canvas` cho chữ tiếng Việt), link Ruffle
  `DDTANK_RUFFLE_URL` / `Web.RuffleUrl`. Danh sách class đã patch và lý do: phần chú thích đầu `deploy/patch-client.sh`.
- Ruffle **bỏ qua `NetStream.soundTransform`**: không tắt/giảm nhạc bằng âm lượng. `ddt/manager/SoundManager.as`
  tắt nhạc bằng cách đóng stream (`pauseMusic`) và phát lại (`resumeMusic`); mỗi bài nhạc một NetStream mới.
  Âm lượng chung chỉnh bằng thanh trượt của trang chơi (player volume của Ruffle).
- Chậm nhất dưới Ruffle: `BitmapData.draw` (đọc ngược GPU), filter (Glow/Blur/ColorMatrix), hiệu ứng hạt.
  Hiệu ứng hạt khi bắn tắt mặc định (`SharedManager.showParticle = false`, lưu khóa `showParticleV2`); bật lại trong Cài đặt.
  Màn thưởng sau trận đã bỏ chụp bản đồ + motion blur (`GameView`, `ExpView`).
- `LoaderManager` giữ loader theo URL: muốn tải lại file đã tải phải thêm tham số khác vào URL (xem `MapManager.refreshDungeonDrops`).
- FFDec `-replace` chỉ thay class **đã có** trong SWF: thêm code vào class sẵn có, không tạo class mới.
- **Không dùng `finally`** (nhất là `return` trong `try`/`catch` có `finally`) trong class sẽ patch: FFDec biên dịch ra
  bytecode lệch scope, Flash thật chạy nhưng Ruffle báo `VerifyError #1031: Scope depth is unbalanced` → client kẹt ở
  màn tải "1/13" (thanh tải chạy 0→100% lặp lại; `DDT_Loading.swf` không có lỗi nào hiện ra). Ruffle chỉ kiểm tra một
  hàm khi gọi lần đầu, nên lỗi có thể chỉ hiện khi mở đúng màn hình đó.
- Thử client bằng Ruffle desktop (bản trùng với trang web, `gh release download v0.8.0 -R ruffle-rs/ruffle`): chạy
  `ruffle.exe --storage memory "<site>/flash/Loading.swf?user=x&key=y&config=<site>/flash/config.xml"` với `RUST_LOG=warn`,
  lỗi AVM2 (VerifyError...) in ra stderr. Không cần tài khoản để qua bước tải 2.png và các UI module.
- Trang legacy chạy qua `Microsoft.AspNetCore.SystemWebAdapters`: **không gán `Response.ContentType = "text/html; charset=utf-8"`**
  (adapter ném `FormatException`, trang trả 500 → khung game trống sau đăng nhập). Gán `ContentType = "text/html"` rồi
  `Response.Charset = "utf-8"`. Lỗi trang legacy ghi trong `/var/log/ddtank/web.log` của container game.

## 6b. App mobile (`mobile/GunnyApp`, .NET MAUI)

- Phím ảo và co khung game: `Resources/Raw/overlay.js`, app chèn vào trang (`GamePage.InjectAsync`, base64 + eval) kèm
  `window.__gunnyCfg` từ `AppSettings.ToJs()`. Phím gửi KeyboardEvent vào cửa sổ của Ruffle (phím đổi: sửa `KEYS` và `build()`).
- Vị trí phím: mỗi phím có id (`up/left/right/down`, `space f c x z b`, `d1..d8`), tâm phím tính theo **tỉ lệ màn hình**.
  Mặc định ở `DEF`/`defaultPos` (mũi tên góc dưới trái, BẮN góc dưới phải, 1–8 hàng giữa phía trên). Bố trí kéo thả lưu ở
  `AppSettings.Layout` (Preferences, JSON `{vertical, sizes:{dpad,act,nums}, keys:{id:[x,y]}}`), không lưu trong trang web.
  Chế độ sắp xếp do app điều khiển (`GamePage.StartArrangeAsync`/`EndArrangeAsync`, thanh công cụ native + 3 slider cỡ cụm)
  gọi `__gunny.edit/rotateNums/resetLayout/setSize/layout`. `AppSettings.SaveLayout` kiểm tra JSON trước khi lưu, vì nó
  được chèn lại vào trang như code.
- Test bố trí phím (DOM giả, không cần trình duyệt): `node mobile/tests/overlay-layout.test.js`.
- Ô "Phím bấm" (native) ở giữa cạnh trái: góc trên trái che ô gió, giữa trên che hàng 1–8.
- Build APK: `dotnet publish -f net10.0-android -c Release -p:JavaSdkDirectory=...` — cần **JDK 21** (máy này:
  `%LOCALAPPDATA%\Android\jdk21x\jdk-21.0.13.1+2`; `JAVA_HOME` là JDK 25, bị từ chối `XA0030`). Sau khi cập nhật .NET SDK
  phải cài lại `dotnet workload install maui-android` (quyền Administrator). APK: `bin/Release/net10.0-android/publish/
  com.trunghau.gunny-Signed.apk` (khóa debug). Mỗi lần sửa nâng `ApplicationDisplayVersion` + `ApplicationVersion` trong csproj.

## 7. Build, deploy, git

- Build kiểm tra trên PC: `dotnet build Game.Server/Game.Server.csproj` (tương tự cho `Fighting.Service`, `GameAdmin.Web`,
  `Tank.Web`), hoặc cả solution `DDTank.Server.Linux.sln`. Máy PC không có PHP để kiểm tra cú pháp webshop.
- Deploy lên Pi: **người dùng tự chạy** `quan_ly_server.cmd` → mục 3 (build trên PC, upload, Pi chạy
  `docker compose up -d --build`). Server đích lưu trong `deploy/local/servers.txt` (không lên git; máy mới chọn N để thêm).
  **Không tự chạy build/deploy** (`upload-to-pi.sh`, mục 3): chỉ sửa code, chủ server tự build (khởi động lại game, người chơi
  bị ngắt). Script menu: `deploy/server-menu.sh`.
  - Mục 3 hỏi kiểu build mỗi lần: thường (`BUILD_MODE=changed`, chỉ service có mã đổi, theo dấu vân tay trong
    `deploy/local/build-cache/<rid>/*.sha256`) hoặc full (`all`). Chỉ gửi file **khác so với GitHub** (`git diff` từ merge-base
    với upstream): file đã push mà chưa upload (vd. `2.png` client) sẽ không được gửi → dùng mục 6.
  - Mục 6 (`upload_quick`): so git hash từng file với thư mục trên server (là bản git clone), gửi file khác, không build/không
    khởi động lại. Nhóm `W` webshop `deploy/webshop/src` (mount thẳng), `S` file tĩnh swf/xml/ảnh/css/js/html của
    `Source Flash/FlashSV1` → `/srv/ddtank/flash`, `Tank.Flash`, `GameAdmin` (ghi cả vào thư mục và `docker cp` vào container
    game đang chạy), `H` script `deploy/*.sh`, `deploy/docker/*.sh` (trừ `start.sh`, nằm trong image). Liệt kê file đổi còn cần
    mục 3. `Tank.Request` bị loại (xem mục 5).
    Mốc GitHub tính lại mỗi lần chạy mục 6 (menu có thể mở từ trước khi push); file `.md` không liệt kê vào "cần build".
  - `upload-to-pi.sh`: chuyển bản build vào `build-cache/<rid>/prebuilt/` bằng `move_dir` (thử lại `mv`, rồi `cp -a`;
    Windows không đổi tên được thư mục có file đang mở), `MSBUILDDISABLENODEREUSE=1` + `-nodeReuse:false
    -p:UseSharedCompilation=false` để không còn tiến trình MSBuild/VBCSCompiler giữ file. Service thiếu trong `prebuilt/`
    luôn được build lại dù dấu vân tay khớp.
  - Lệnh `plink` đọc stdin: trong menu, lệnh `remote` chạy giữa các câu hỏi phải có `</dev/null`, nếu không nó nuốt câu trả lời.
- Sửa ActionScript: phải chạy `deploy/patch-client.sh` (biến `FFDEC`); danh sách class được patch nằm trong script.
  Trên PC này đã có sẵn (ngoài repo): Java portable `D:\Gunny4.1 linux\tools\jdk-21.0.13.1+2-jre` và FFDec 26.6.0
  `D:\Gunny4.1 linux\tools\ffdec\ffdec.jar`. Chạy trong Git Bash:
  `PATH="/d/Gunny4.1 linux/tools/jdk-21.0.13.1+2-jre/bin:$PATH" FFDEC="D:/Gunny4.1 linux/tools/ffdec/ffdec.jar" bash deploy/patch-client.sh`
  (~3 phút, ghi đè `Source Flash/FlashSV1/2.png` và `1.png`). Kiểm tra lại bằng
  `java -jar ffdec.jar -selectclass <class> -export script <thư mục> "Source Flash/FlashSV1/2.png"`.
- Git: push vào upstream của nhánh `main` (`git rev-parse --abbrev-ref @{u}`): repo của chủ server `trunghau0311/DDTank41-Linux`.
  Tên remote khác nhau giữa các máy (máy này: `origin`; máy khác có thể là `github`, với `origin` = repo gốc upstream).
  Một nhánh `main` dùng chung 2 máy (`dong_bo_github.cmd`). Máy chưa cấu hình `user.name/email`: commit bằng
  `git -c user.name=trunghau0311 -c user.email=trunghau0311@users.noreply.github.com`, không sửa config.
