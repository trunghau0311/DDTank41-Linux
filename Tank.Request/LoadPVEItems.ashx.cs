using System;
using System.Collections;
using System.Collections.Generic;
using System.Data;
using System.Linq;
using System.Web;
using System.Web.Services;
using System.Web.Services.Protocols;
using System.Xml.Linq;
using log4net;
using System.Reflection;
using Bussiness;
using SqlDataProvider.Data;

namespace Tank.Request
{
    /// <summary>
    /// Summary description for $codebehindclassname$
    /// </summary>
    [WebService(Namespace = "http://tempuri.org/")]
    [WebServiceBinding(ConformsTo = WsiProfiles.BasicProfile1_1)]
    public class LoadPVEItems : IHttpHandler
    {
        private static readonly ILog log = LogManager.GetLogger(MethodBase.GetCurrentMethod().DeclaringType);

        public void ProcessRequest(HttpContext context)
        {
            if (csFunction.ValidAdminIP(context.Request.UserHostAddress))
            {
                context.Response.Write(Build(context));
            }
            else
            {
                context.Response.Write("IP is not valid!");
            }
        }

        public static string Build(HttpContext context)
        {
            bool value = false;
            string message = "Fail";

            XElement result = new XElement("Result");

            try
            {
                DataTable dungeonDrops;
                using (DungeonDropBussiness drops = new DungeonDropBussiness())
                {
                    dungeonDrops = drops.GetAll();
                }

                using (PveBussiness db = new PveBussiness())
                {
                    PveInfo[] infos = db.GetAllPveInfos();
                    foreach (var info in infos)
                    {
                        ApplyDungeonDropPreview(info, dungeonDrops);
                        result.Add(Road.Flash.FlashUtils.CreatePveInfo(info));
                    }
                }

                value = true;
                message = "Success!";
            }
            catch (Exception ex)
            {
                log.Error("LoadPVEItems", ex);
            }
            if (!value)
            {
                return "Build:LoadPVEItems.xml,Fail!";  // keep the last good file rather than an empty list
            }

            result.Add(new XAttribute("value", value));
            result.Add(new XAttribute("message", message));
            return csFunction.CreateCompressXml(context, result, "LoadPVEItems", true);
        }

        private static void ApplyDungeonDropPreview(PveInfo info, DataTable drops)
        {
            info.SimpleTemplateIds = GetPreviewTemplateIds(info.ID, 0, info.SimpleTemplateIds, drops);
            info.NormalTemplateIds = GetPreviewTemplateIds(info.ID, 1, info.NormalTemplateIds, drops);
            info.HardTemplateIds = GetPreviewTemplateIds(info.ID, 2, info.HardTemplateIds, drops);
            info.TerrorTemplateIds = GetPreviewTemplateIds(info.ID, 3, info.TerrorTemplateIds, drops);
        }

        private static string GetPreviewTemplateIds(int pveId, int hardLevel, string defaults, DataTable drops)
        {
            List<int> difficultyItems = new List<int>();
            List<int> allDifficultyItems = new List<int>();
            foreach (DataRow row in drops.Rows)
            {
                if (Convert.ToInt32(row["PveID"]) != pveId)
                {
                    continue;
                }

                int rowHardLevel = Convert.ToInt32(row["HardLevel"]);
                int templateId = Convert.ToInt32(row["TemplateID"]);
                if (templateId <= 0)
                {
                    continue;
                }
                if (rowHardLevel == hardLevel)
                {
                    difficultyItems.Add(templateId);
                }
                else if (rowHardLevel == -1)
                {
                    allDifficultyItems.Add(templateId);
                }
            }

            List<int> selectedItems = difficultyItems.Count > 0 ? difficultyItems : allDifficultyItems;
            return selectedItems.Count > 0
                ? string.Join(",", selectedItems.Distinct())
                : (defaults ?? "");
        }

        public bool IsReusable
        {
            get
            {
                return false;
            }
        }
    }
}
