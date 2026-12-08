-- Run only inside the pinned, game-specific calculation worker.
-- Hosts send JSON data on stdin. This file is the only executable request handler.
local json = require("dkjson")
local raw = io.read(524289)
assert(raw and #raw <= 524288, "request size")
local request = assert(json.decode(raw))
assert(type(request.xml) == "string" and #request.xml <= 400000, "build size")
local root = ({poe1="PathOfBuilding", poe2="PathOfBuilding2"})[request.game]
assert(root and request.xml:find("<"..root.."[%s>]"), "game mismatch")
dofile("HeadlessWrapper.lua")
assert(type(loadBuildFromXML) == "function", "incomplete engine")
loadBuildFromXML(request.xml, "Private comparison")
local function stats()
    build.buildFlag = true
    runCallback("OnFrame")
    build.calcsTab:BuildOutput()
    local out = build.calcsTab.mainOutput
    local result = {}
    for _, key in ipairs({"TotalDPS","Life","EnergyShield","FireResist","ColdResist","LightningResist"}) do
        if type(out[key]) == "number" then result[key] = out[key] end
    end
    assert(result.Life and result.TotalDPS and result.TotalDPS > 0, "missing selected skill output")
    return result
end
local before = stats()
local expectedTree = request.game == "poe1" and "3_30" or "0_5"
assert(build.spec.treeVersion == expectedTree, "unsupported tree version")
-- Auto-level follows the number of allocated points. Freeze the current level for a fair comparison.
build.characterLevelAutoMode = false
local startingLevel = build.characterLevel
local skill = build.calcsTab.mainEnv.player.mainSkill.activeEffect.grantedEffect.name
local change = request.change
local description
if change.kind == "gear" then
    local slots = {Helmet=true, Gloves=true, Boots=true, Amulet=true, Belt=true, ["Ring 1"]=true, ["Ring 2"]=true, ["Body Armour"]=true}
    assert(slots[change.slot] and type(change.item) == "string" and #change.item <= 8000, "unsupported item or slot")
    build.itemsTab:CreateDisplayItemFromRaw(change.item)
    local item = assert(build.itemsTab.displayItem, "unknown item")
    local slot = assert(build.itemsTab.slots[change.slot])
    assert(build.itemsTab:IsItemValidForSlot(item, change.slot), "incompatible item")
    build.itemsTab:AddDisplayItem(true)
    slot:SetSelItemId(assert(item.id))
    assert(slot.selItemId == item.id, "equip failed")
    description = change.slot
elseif change.kind == "gem" then
    local group = assert(build.skillsTab.socketGroupList[change.group], "unknown socket group")
    local gem = assert(group.gemList[change.index], "unknown gem")
    assert(gem.enabled and gem.nameSpec == change.name, "gem identity mismatch")
    assert(type(change.level) == "number" and change.level % 1 == 0 and change.level >= 1 and change.level <= 20, "invalid level")
    gem.level = change.level
    build.skillsTab:ProcessSocketGroup(group)
    description = gem.nameSpec.." level "..gem.level
elseif change.kind == "tree" then
    local node = assert(build.spec.nodes[change.node], "unknown passive")
    assert(node.path and not node.alloc and not node.ascendancyName and not node.isMastery and not node.isMultipleChoiceOption, "unsupported passive")
    assert(type(change.points) == "number" and change.points % 1 == 0 and change.points >= 1 and change.points <= 6, "point budget")
    local old = {}
    for id in pairs(build.spec.allocNodes) do old[id] = true end
    build.spec:AllocNode(node)
    local added = {}
    for id in pairs(build.spec.allocNodes) do
        if not old[id] then table.insert(added, tostring(id)) end
    end
    for id in pairs(old) do assert(build.spec.allocNodes[id], "would require a refund") end
    assert(node.alloc and #added > 0 and #added <= change.points, "route exceeds budget")
    table.sort(added)
    description = node.dn.." ("..#added.." points, node IDs "..table.concat(added,", ")..")"
else
    error("unknown comparison")
end
local after = stats()
assert(build.characterLevel == startingLevel, "character level changed during comparison")
print("COMPANION_RESULT "..json.encode({before=before, after=after, change=description, tree=build.spec.treeVersion, level=startingLevel, skill=skill}))
