-- Synthetic fixture only. No account data or remote requests.
dofile("HeadlessWrapper.lua")
assert(type(newBuild) == "function", "headless initialization failed")
newBuild()
build.skillsTab:PasteSocketGroup("Fireball 20/0  1")
local function equip(text)
    build.itemsTab:CreateDisplayItemFromRaw(text)
    local item = assert(build.itemsTab.displayItem, "item could not be parsed")
    build.itemsTab:AddDisplayItem(true)
    local slot = assert(build.itemsTab.slots["Ring 1"])
    slot:SetSelItemId(assert(item.id))
    assert(slot.selItemId == item.id and build.itemsTab.slots["Ring 2"].selItemId == 0)
    build.buildFlag = true
    runCallback("OnFrame")
    build.calcsTab:BuildOutput()
    runCallback("OnFrame")
    return assert(build.calcsTab.mainOutput.TotalDPS), assert(build.calcsTab.mainOutput.Life)
end

local dps1, life1 = equip("Baseline Fixture\nIron Ring\n+50 to maximum Life")
local dps2, life2 = equip("Candidate Fixture\nIron Ring\n20% increased Spell Damage")
assert(dps1 > 0 and dps2 > dps1 and life2 < life1, "expected a positive DPS delta and a life trade-off")
print(string.format("Fireball: DPS %.6f -> %.6f (%+.4f%%); Life %g -> %g",dps1,dps2,100*(dps2/dps1-1),life1,life2))
