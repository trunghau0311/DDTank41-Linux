using Bussiness;
using Game.Base.Packets;
using log4net;
using System;
using System.Reflection;

namespace Game.Server.Packets.Client
{
    [PacketHandler((byte)ePackageType.ACTIVE_PULLDOWN, "Redeem activity codes")]
    public class ActivePullDownHandler : IPacketHandler
    {
        private static readonly ILog log = LogManager.GetLogger(MethodBase.GetCurrentMethod().DeclaringType);

        public int HandlePacket(GameClient client, GSPacketIn packet)
        {
            int activeId = packet.ReadInt();
            string code = packet.ReadString().Trim();
            bool success = false;
            string message = "";

            try
            {
                if (activeId > 0)
                {
                    using PlayerBussiness business = new PlayerBussiness();
                    success = business.PullDown(activeId, code, client.Player.PlayerCharacter.ID, ref message) == 0;
                }
                else
                {
                    message = "Mã hoạt động không hợp lệ.";
                }
            }
            catch (Exception e)
            {
                log.Error("Redeeming an activity code failed", e);
                message = "Không thể xử lý mã hoạt động lúc này. Vui lòng thử lại sau.";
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
    }
}
