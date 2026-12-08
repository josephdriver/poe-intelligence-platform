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
    assert((item.requirements.level or 0) <= startingLevel, "level requirement")
    for _, lines in ipairs({item.explicitModLines or {}, item.implicitModLines or {}}) do
        for _, mod in ipairs(lines) do
            assert(not mod.extra or mod.extra == "", "unsupported modifier text")
        end
    end
    build.itemsTab:AddDisplayItem(true)
    slot:SetSelItemId(assert(item.id))
    assert(slot.selItemId == item.id, "equip failed")
    description = change.slot
elseif change.kind == "gem" or change.kind == "support" then
    local group = assert(build.skillsTab.socketGroupList[change.group], "unknown socket group")
    local gem = assert(group.gemList[change.index], "unknown gem")
    assert(type(change.name) == "string" and gem.nameSpec:lower() == change.name:lower(), "gem identity mismatch")
    if change.kind == "support" then
        assert(gem.gemData and gem.gemData.grantedEffect and gem.gemData.grantedEffect.support, "not a support")
        assert(type(change.enabled) == "boolean", "missing toggle")
        gem.enabled = change.enabled
        description = gem.nameSpec..(gem.enabled and " enabled" or " disabled")
    else
        assert(gem.enabled, "inactive gem")
        assert(type(change.level) == "number" and change.level % 1 == 0 and change.level >= 1 and change.level <= 20, "invalid level")
        gem.level = change.level
        description = gem.nameSpec.." level "..gem.level
    end
    build.skillsTab:ProcessSocketGroup(group)
elseif change.kind == "tree" or change.kind == "suggest" then
    local budget = change.points
    assert(type(budget) == "number" and budget % 1 == 0 and budget >= 1 and budget <= 6, "point budget")
    local function eligible(node)
        return node and node.path and #node.path <= budget and not node.alloc and not node.ascendancyName
            and not node.isMastery and not node.isMultipleChoiceOption and not node.expansionJewel
            and node.type ~= "Socket" and not node.isAscendancyStart and not node.isProxy
    end
    local function allocate(id)
        local node = build.spec.nodes[id]
        assert(eligible(node), "unsupported route")
        local old = {}
        for key in pairs(build.spec.allocNodes) do old[key] = true end
        build.spec:AllocNode(node)
        local added = {}
        for key in pairs(build.spec.allocNodes) do
            if not old[key] then table.insert(added, tostring(key)) end
        end
        for key in pairs(old) do assert(build.spec.allocNodes[key], "would require a refund") end
        assert(node.alloc and #added > 0 and #added <= budget, "route exceeds budget")
        table.sort(added)
        return node.dn.." ("..#added..(#added == 1 and " point" or " points")..", node IDs "..table.concat(added,", ")..")"
    end
    if change.kind == "tree" then
        description = allocate(change.node)
    else
        local metric = ({life="Life", defence="Life", damage="TotalDPS", shield="EnergyShield"})[change.goal]
        assert(metric, "unknown goal")
        local candidates = {}
        for id, node in pairs(build.spec.nodes) do
            if eligible(node) then table.insert(candidates, {id=id, cost=#node.path}) end
        end
        table.sort(candidates, function(a,b)
            if a.cost == b.cost then return a.id < b.id end
            return a.cost < b.cost
        end)
        local state = build.spec:CreateUndoState()
        local best, bestValue = nil, before[metric]
        local limit = math.min(#candidates, 12)
        for index = 1, limit do
            local id = candidates[index].id
            allocate(id)
            local current = stats()
            if current[metric] > bestValue then best, bestValue = id, current[metric] end
            build.spec:RestoreUndoState(state)
            stats()
        end
        if best then
            description = allocate(best).." for "..metric.." among "..limit.." nearby routes checked"
        else
            description = "Keep your points for now. None of "..limit.." nearby routes improved "..metric
        end
    end
else
    error("unknown comparison")
end
local after = stats()
assert(build.characterLevel == startingLevel, "character level changed during comparison")
print("COMPANION_RESULT "..json.encode({before=before, after=after, change=description, tree=build.spec.treeVersion, level=startingLevel, skill=skill}))
