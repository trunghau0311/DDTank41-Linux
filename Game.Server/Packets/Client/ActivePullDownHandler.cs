using Bussiness;
using Bussiness.Managers;
using Game.Base.Packets;
using log4net;
using MySqlConnector;
using SqlDataProvider.Data;
using System;
using System.Collections.Generic;
using System.Configuration;
using System.Reflection;

namespace Game.Server.Packets.Client
{
    [PacketHandler((byte)ePackageType.ACTIVE_PULLDOWN, "Redeem activity codes and webshop giftcodes")]
    public class ActivePullDownHandler : IPacketHandler
    {
        private static readonly ILog log = LogManager.GetLogger(MethodBase.GetCurrentMethod().DeclaringType);

        public int HandlePacket(GameClient client, GSPacketIn packet)
        {
            int activeId = packet.ReadInt();
            string code = packet.ReadString().Trim();
            bool success = false;
            string message;

            try
            {
                using PlayerBussiness business = new PlayerBussiness();
                message = "";
                if (business.PullDown(activeId, code, client.Player.PlayerCharacter.ID, ref message) == 0)
                {
                    success = true;
                }
                else
                {
                    (success, message) = RedeemWebshopGiftcode(client.Player.PlayerCharacter, code);
                }
            }
            catch (Exception e)
            {
                log.Error("Redeeming an in-game giftcode failed", e);
                message = "Không thể xử lý giftcode lúc này. Vui lòng thử lại sau.";
            }

            if (success)
            {
                client.Out.SendMailResponse(client.Player.PlayerCharacter.ID, eMailRespose.Receiver);
            }
            if (!string.IsNullOrEmpty(message))
            {
                client.Out.SendMessage(eMessageType.GM_NOTICE, message);
            }

            GSPacketIn response = new GSPacketIn((byte)ePackageType.ACTIVE_PULLDOWN, client.Player.PlayerCharacter.ID);
            response.WriteBoolean(success);
            client.Out.SendTCP(response);
            return 0;
        }

        private static (bool Success, string Message) RedeemWebshopGiftcode(PlayerInfo player, string input)
        {
            string code = input.ToUpperInvariant();
            if (!IsValidCode(code))
            {
                return (false, "Giftcode chỉ gồm chữ, số, dấu gạch ngang và gạch dưới (3-32 ký tự).");
            }

            string connectionString = ConfigurationManager.AppSettings["conString"];
            using MySqlConnection connection = new MySqlConnection(connectionString);
            connection.Open();
            using MySqlTransaction transaction = connection.BeginTransaction();

            string serializedItems;
            int maxUses;
            int used;
            DateTime? expiresAt;
            using (MySqlCommand command = new MySqlCommand(
                "SELECT Items, MaxUses, Used, ExpiresAt FROM Project_Player34.Webshop_Giftcode WHERE Code = @Code FOR UPDATE",
                connection, transaction))
            {
                command.Parameters.AddWithValue("@Code", code);
                using MySqlDataReader reader = command.ExecuteReader();
                if (!reader.Read())
                {
                    return (false, "Giftcode không tồn tại.");
                }
                serializedItems = reader.GetString("Items");
                maxUses = reader.GetInt32("MaxUses");
                used = reader.GetInt32("Used");
                expiresAt = reader.IsDBNull(reader.GetOrdinal("ExpiresAt")) ? null : reader.GetDateTime("ExpiresAt");
            }

            if (expiresAt.HasValue && expiresAt.Value < DateTime.Now)
            {
                return (false, "Giftcode đã hết hạn.");
            }
            if (maxUses > 0 && used >= maxUses)
            {
                return (false, "Giftcode đã hết lượt sử dụng.");
            }
            if (WasRedeemed(connection, transaction, code, player.UserName))
            {
                return (false, "Bạn đã dùng giftcode này rồi.");
            }

            List<ItemInfo> items = ParseItems(connection, transaction, serializedItems, out string itemError);
            if (items == null)
            {
                return (false, itemError);
            }

            using (MySqlCommand command = new MySqlCommand(
                "INSERT INTO Project_Player34.Webshop_Giftcode_Use (Code, UserName) VALUES (@Code, @UserName)",
                connection, transaction))
            {
                command.Parameters.AddWithValue("@Code", code);
                command.Parameters.AddWithValue("@UserName", player.UserName);
                command.ExecuteNonQuery();
            }
            using (MySqlCommand command = new MySqlCommand(
                "UPDATE Project_Player34.Webshop_Giftcode SET Used = Used + 1 WHERE Code = @Code",
                connection, transaction))
            {
                command.Parameters.AddWithValue("@Code", code);
                command.ExecuteNonQuery();
            }

            if (!WorldEventMgr.SendItemsToMail(items, player.ID, player.NickName, "Giftcode " + code, "Quà từ giftcode " + code + "."))
            {
                return (false, "Gửi quà thất bại. Bạn có thể thử nhập lại sau.");
            }

            transaction.Commit();
            return (true, "Nhập giftcode thành công! Quà đã gửi vào thư trong game.");
        }

        private static bool WasRedeemed(MySqlConnection connection, MySqlTransaction transaction, string code, string userName)
        {
            using MySqlCommand command = new MySqlCommand(
                "SELECT 1 FROM Project_Player34.Webshop_Giftcode_Use WHERE Code = @Code AND UserName = @UserName LIMIT 1",
                connection, transaction);
            command.Parameters.AddWithValue("@Code", code);
            command.Parameters.AddWithValue("@UserName", userName);
            return command.ExecuteScalar() != null;
        }

        private static List<ItemInfo> ParseItems(MySqlConnection connection, MySqlTransaction transaction, string serializedItems, out string error)
        {
            List<ItemInfo> items = new List<ItemInfo>();
            foreach (string part in serializedItems.Split(';', StringSplitOptions.RemoveEmptyEntries))
            {
                string[] fields = part.Split(':');
                if (fields.Length != 3 || !int.TryParse(fields[0], out int templateId)
                    || !int.TryParse(fields[1], out int count) || !int.TryParse(fields[2], out int strengthen)
                    || templateId <= 0 || count <= 0 || strengthen < 0 || strengthen > 15)
                {
                    error = "Giftcode có danh sách vật phẩm không hợp lệ. Báo GM kiểm tra mã.";
                    return null;
                }

                ItemTemplateInfo template = ItemMgr.FindItemTemplate(templateId);
                if (template == null || !IsWebshopItem(connection, transaction, templateId))
                {
                    error = "Vật phẩm trong giftcode không còn được phép gửi. Báo GM kiểm tra mã.";
                    return null;
                }

                ItemInfo item = ItemInfo.CreateFromTemplate(template, count, 105);
                item.Count = Math.Min(count, Math.Max(1, template.MaxCount));
                item.StrengthenLevel = strengthen;
                items.Add(item);
            }

            if (items.Count == 0)
            {
                error = "Giftcode này chưa có vật phẩm.";
                return null;
            }

            error = null;
            return items;
        }

        private static bool IsWebshopItem(MySqlConnection connection, MySqlTransaction transaction, int templateId)
        {
            using MySqlCommand command = new MySqlCommand(
                "SELECT 1 FROM Project_Player34.Webshop_Obtainable WHERE TemplateID = @TemplateID LIMIT 1",
                connection, transaction);
            command.Parameters.AddWithValue("@TemplateID", templateId);
            return command.ExecuteScalar() != null;
        }

        private static bool IsValidCode(string code)
        {
            if (code.Length < 3 || code.Length > 32)
            {
                return false;
            }
            foreach (char character in code)
            {
                if ((character < 'A' || character > 'Z') && (character < '0' || character > '9')
                    && character != '-' && character != '_')
                {
                    return false;
                }
            }
            return true;
        }
    }
}
