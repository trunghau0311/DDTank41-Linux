using System.Data;

namespace Bussiness
{
    /// <summary>GM dungeon drop overrides in Project_Player34.Webshop_Dungeon_Drop.</summary>
    public class DungeonDropBussiness : BaseBussiness
    {
        /// <summary>PveID, HardLevel (-1 = every level), TemplateID, Count, Rate (percent); empty when the table does not exist yet.</summary>
        public DataTable GetAll()
        {
            return db.GetDataTableBySqlcomm(
                "Webshop_Dungeon_Drop",
                "SELECT PveID, HardLevel, TemplateID, Count, Rate FROM Project_Player34.Webshop_Dungeon_Drop");
        }
    }
}
