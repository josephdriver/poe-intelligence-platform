<?php

// Curated snapshots, not an automatically updating build ranking.
return [
    'poe1' => [
        'league' => 'Covens', 'label' => 'Covens of Umbra', 'patch' => '3.30', 'review_before' => '2026-12-22T00:00:00Z',
        'guides' => [
            'RF Chieftain' => [
                'pitch' => 'A forgiving Marauder path if you like moving through packs rather than aiming at each enemy.',
                'start' => 'Follow the Marauder campaign setup in Pohx’s guide. Use its starter skill until the Righteous Fire swap is sustainable; take life and fire resistance on early gear.',
                'source' => 'https://pohx.net/',
                'switch' => 'Switch to Righteous Fire once regeneration and fire resistance can sustain its self-damage. Keep the levelling skill until then. Fire Trap helps on bosses.',
                'late' => 'Follow the Marauder life, regeneration and fire damage over time path in the campaign tree. Keep the RF and Fire Trap links from the guide and check resistances after Kitava.',
                'maps' => 'Start with life and capped elemental resistances on rares. Improve Fire Trap links for single targets and check sustain before changing defensive gear.',
                'bosses' => 'RF clears packs by proximity. Against one tough enemy, keep Fire Trap under it while you move.',
                'gear' => 'The first hurdle is sustaining RF. Check regeneration and fire resistance before switching; ordinary rares with life and resistances are useful into early maps.',
                'base' => 'Ruby Ring',
                'target' => 'Inspect a Ruby Ring for its fire resistance. Compare life and resistances against your equipped ring before swapping.',
                'next' => 'Check life regeneration and the Fire Trap links next.',
            ],
            'Cyclone Slayer' => [
                'pitch' => 'A melee Duelist path for spinning through packs later. You level with other skills first.',
                'start' => 'Follow the Act 1 loadout in the guide and keep your melee weapon current. The author uses Static Strike in Act 2 and lists the Cyclone switch at level 33 after the first Labyrinth.',
                'switch' => 'After the first Labyrinth, check the guide’s level 33 Cyclone gem links and weapon requirements. Keep Static Strike if your weapon or links are behind.',
                'late' => 'Follow the Duelist melee and life clusters in the campaign tree. Compare weapon physical damage and attack speed. Boss damage depends on staying in melee range.',
                'maps' => 'Restore elemental resistances after Kitava. Prioritise a stronger physical weapon and a linked chest for Cyclone before optional endgame items.',
                'bosses' => 'Cyclone keeps dealing damage while you move in melee range. A weak weapon or time spent disengaging is especially noticeable on bosses.',
                'gear' => 'Budget for a physical weapon upgrade as you level and keep usable links for Cyclone. Check the first Labyrinth and skill setup before making the switch.',
                'base' => 'Iron Ring',
                'target' => 'Inspect an Iron Ring for added physical damage to attacks. Compare life and resistances against your equipped ring before swapping.',
                'next' => 'Check the physical damage on your melee weapon and your Cyclone links next.',
                'source' => 'https://mobalytics.gg/poe/builds/cyclone-slayer-league-starter-to-endgame-step-by-step-guide-beginner-friendly',
            ],
            'Poison SRS Necromancer' => [
                'pitch' => 'You summon short-lived spirits that seek out enemies and attack while you reposition. This fits a minion player who enjoys directing the fight and regularly summoning replacements.',
                'gear' => 'Ordinary Summon Raging Spirit carries the campaign. Save the poison conversion for when you have its gear; keeping the spirits active is the main trade-off.',
                'start' => 'Start as a Witch. From level 8 try Summon Raging Spirit with Melee Splash for packs and Minion Damage in a linked socket.',
                'switch' => 'Keep raising spirits during the campaign. Follow the levelling tree for minion damage and duration before investing in poison.',
                'late' => 'Use the levelling tree and act-specific gem sets in the guide. Keep resummoning while moving between packs.',
                'maps' => 'At the end of the campaign, compare your gear to the league-start set in the guide before changing the tree or switching to poison.',
                'bosses' => 'Summon spirits while dodging. They pursue the boss, but their duration means you need to keep casting. Poison takes time to build up after the gear transition.',
                'base' => 'Sapphire Ring',
                'target' => 'Inspect a Sapphire Ring if you need cold resistance. Compare the actual resistance and life rolls with your current ring.',
                'next' => 'Check your Summon Raging Spirit links against the campaign setup.',
                'source' => 'https://www.poe-vault.com/guides/balormage-summon-raging-spirits-necromancer-build-guide',
            ],
        ],
    ],
    'poe2' => [
        'league' => 'Forbidden Rites', 'patch' => '0.5.5', 'review_before' => '2026-12-11T07:00:00Z',
        'guides' => [
            'Plant Oracle' => [
                'pitch' => 'Druid spell combos and area damage, with a dedicated campaign walkthrough.',
                'start' => 'Start as a Druid and use the guide’s early campaign setup, not the completed Oracle tree. Review its early spell combo and look for usable caster gear instead of chasing endgame rolls.',
                'source' => 'https://mobalytics.gg/poe-2/builds/plant-oracle-druid-leveling-build-guide',
            ],
            'Grenade Gemling' => [
                'pitch' => 'Mercenary explosives with a level-one progression track if you prefer ranged positioning.',
                'start' => 'Start as a Mercenary and use the earliest campaign loadout in the guide. Look for a crossbow you can equip and movement speed on boots; wait for the guide’s unlocks before copying the final setup.',
                'source' => 'https://mobalytics.gg/poe-2/builds/lolcohol-grenade-gemling-league-starter',
            ],
        ],
    ],
];
