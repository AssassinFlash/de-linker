"""Reviewed physical rows within independent technical sections of original manuals.

These are source coordinates, never model grants. A seal binds the entire ordered
cell grid, including the printed axis geometry, the PDF, numbered heading,
table and each inherited restriction in reading order. Any change needs review.
Only complete, individually checked rows may pass to the normal per-column,
product status, source binding, qualifier and runtime validation.
"""

from __future__ import annotations

import hashlib
import json
from collections.abc import Mapping, Sequence
from typing import Any

# Rows are the original Docling row indices. Earlier installation, accessory,
# wiring and network topics do not govern the manufacturer's later chapter of
# technical data. Page numbers refer to the physical PDF, including covers.
# fmt: off
_REVIEW: dict[str, dict[str,tuple[str,tuple[int,...]]]] = {
    # SAJ_ATS1-T63-A_User-Manual_EN_V3.0.pdf
    "770595217039312692a6cb1a908445195c5c9400f0b4735a11b6eff31553b5e3": {
        "docling:p31:#/tables/5": ("95f3b638d7a96fde7e4c2571eeddff9517b5216e551f3b04896eafdcdebb6e82", (2, 4, 5, 9, 10, 11, 12, 13, 15, 17, 18, 20, 22, 23, 24, 25, 26, 27, 28, 30, 31, 32)),
    },
    # SAJ_HS3_3-12K-T2_User-Manual_EN_V4.pdf
    "2c1dd5c1e2f7efd96eba4f24aa3804ee135936ac90bcccfd1a681f2188868f46": {
        "docling:p118:#/tables/47": ("a36ab9df0eebdd241b4ee843175cefa521ed18f7cb8eec4f8a7419b3c688b4fd", (2, 3, 5, 7, 8, 9, 12, 14, 15, 18, 19, 21, 23, 24)),
        "docling:p121:#/tables/51": ("daefe24ba8df59911c6678d23f7118afd1fcf446f8635afc337b8c6b87ee9773", (1, 2, 3, 5, 6, 8, 9)),
    },
    # SAJ_CB2_57.3-100.3-HV5_User-Manual_EN_V0.0.pdf
    "ee6b3a41b8250367c67e285e5d69c15f19981eda3d83fdd476226393cb38cff5": {
        "docling:p12:#/tables/6": ("440a85eab02862edf01c3ade9da916960f6d846b187dcf813571bdd959ea3aa7", (1, 2, 3, 4, 5, 7, 8, 9)),
    },
    # chint_dtsu666_dssu666_user_manual_en.pdf
    "4cc6c9d37afa6f50bd300c152aa759408dce34403b38e6c610c1ba693263c592": {
        "docling:p8:#/tables/9": ("182b30e1119acb27d1a9c22424eb460162300e36859e918d110aa039c26b087b", (2,)),
    },
    # GW_EzManager3000_User-Manual-EN_V1.3.pdf
    "91ceb16b37a9f18ed435e4fa8d8612c08ab7edd276a6d467896b4d5cc6ef9823": {
        "docling:p73:#/tables/46": ("cbb98ca5e273992736b429766cbd7fd32062b880978501a9f5af1a30f012b903", (2, 3, 4, 5, 6, 9, 10, 13, 14, 15, 17, 19, 20, 26)),
        "docling:p74:#/tables/47": ("f4b3b0aa6d179f748c9ed31551843b1fcd46734d224e3fae44f362a0bd36caed", (2, 3, 4, 5, 7)),
    },
    # GW_Smart-Meter_User-Manual-EN_V1.5.pdf
    "6fbecc0583033f303bfe27c992401d017b2549d09ab668090559db10fb72bffb": {
        "docling:p18:#/tables/5": ("92fc60bc32e80d7ebf244ecf20c249cbb4eb69044bd0331a23cf1ae4c1f9a9f4", (2, 4, 5, 7, 8, 9, 11, 15, 16, 17, 18)),
        "docling:p19:#/tables/6": ("5272cf1f42662371c9fb44f65d6babdfabceefae7336b8d60d3398c15778d2ed", (1, 3, 7)),
        "docling:p19:#/tables/7": ("60f0ce5bc8a06be73f8ddf6f3250c9cc9f405048deedf18430626ad1bc92f5c8", (2, 4)),
        "docling:p20:#/tables/8": ("fa2ea44de55c44f468673a01d3f7232782bfbca0c953c7a7a89cb70c6bcd904b", (1, 2, 3, 5, 9, 10, 11, 12, 13, 15, 19)),
    },
    # GW_HT_100-136K_User_Manual-DE.pdf
    "14658dc9400a218cd7bc0d2b13649c307a87520de465968e0884ee27349d79e0": {
        "docling:p58:#/tables/25": ("4b4c9729c4c2b29a910dd75b5deea30a91147a8d030a91cf1313181c35290ef0", (2, 3, 6, 7, 8, 11, 12, 22, 24)),
        "docling:p59:#/tables/26": ("169f827d865bf1d05963c1aef9e816e42cc3fd42196382086145d370c7b12b63", (3, 5, 8, 9)),
        "docling:p60:#/tables/27": ("dc42c86374aed60011e84d497718af4d764e2d54152c718c6db4b7d86bbc2f12", (1, 8)),
    },
    # GW_HT_100-136K_User_Manual-EN.pdf
    "18e4a28f2e30bc38c77694f5e29a3c3e719195cc1f30b7170d08334019b35810": {
        "docling:p53:#/tables/23": ("9a5c92708dc230d711aab27f4646b871240424139183b04b771f6b3fd7daf850", (2, 6, 7, 8, 11, 12, 22, 24, 27)),
        "docling:p54:#/tables/24": ("d38f5ce0eb1deddf0669057d60ec4938997f3ec8dedff4792603304bd01ac202", (2, 5, 6, 25)),
        "docling:p55:#/tables/25": ("ccd6d3bdaee851876af911ddc3e266f7fbc095a2d7da4ae6aca0becf0b3deccc", (1, 3)),
    },
    # GW_ESA-3-10kW_User-Manual-EN_V1.8.pdf
    "5cd104b9e006bd3b8265d0518dabdaaec01058f44ac065544da1d00d8cb4b619": {
        "docling:p269:#/tables/185": ("a7f63085dc23559dc2994b7af54638faffdb73191901b6e8270150093eba073d", (3, 4, 6, 7, 8, 9, 10, 12)),
        "docling:p270:#/tables/186": ("93461101db045645ac3f5b27620fa8f5616db6ed0ea39048e8a896e6c47094f7", (9,)),
        "docling:p271:#/tables/187": ("0fe4145bcab2a319f3ab8aa987d25dd1b80ebaf773a47759c2caae265ff62c8e", (4,)),
        "docling:p272:#/tables/188": ("0672a59befc7e86dc27e956590e3bdc893d6aeef8a86ae6c36be7c41a6ead546", (3, 5)),
        "docling:p273:#/tables/189": ("8e70d8c3a78eb78753626aaa97d43deaacb488d692817a49d9b151797433bb18", (8,)),
        "docling:p274:#/tables/190": ("99a47439307faf901134e86931f48358fcf24659528a41103b4f01eff4fd8553", (9, 10, 11, 15)),
        "docling:p275:#/tables/191": ("08938f86f5d3f28f9eb7418ed0e0a02162262143a3c11058bafacde25c8574e9", (2, 3, 7, 10, 13)),
        "docling:p276:#/tables/192": ("9c70fc55adb03efce5cb5ec25065ab51b563fe8371d8b098a23ddc49ddca1846", (3,)),
    },
    # GW_ESA-5-30kW_User-Manual-DE_V1.4.pdf
    "29bb252c549a77f14893ae7d8d45164f4906636269cf8b7a863e1109d91c6d20": {
        "docling:p311:#/tables/211": ("856e3114f19898a199a9aed5dbe27c6dbe8e5d101587cb3f9d4559048bab8dd8", (2, 3)),
        "docling:p312:#/tables/212": ("4323c5521dce6bdc65efc615dd62158fbbf0ed7b5e8e1fb484f01ed55ea88900", (10,)),
        "docling:p313:#/tables/213": ("3b45010d55573b2ac5d2f012d21a08cb41feba74e9d5c1fe50326597e30a7df9", (1, 2)),
        "docling:p314:#/tables/214": ("45b9f3b4206e33f6a902195af7e572a1825c555495c23dc603b49616f74b162d", (4, 6)),
        "docling:p315:#/tables/215": ("54f71d47cf2b78b1642bc4e34f96556c58cbc2e6c43e544cce72c79e9d069b22", (4, 5, 8, 9)),
        "docling:p316:#/tables/216": ("3676bf44eba549247cdd52c8a71e7bfc555ac7d7025027b5e252d914bad27ecd", (9, 12, 13, 14)),
        "docling:p317:#/tables/217": ("532a77b3ec92133c1dd878fc60778b49c50017d2531ee1f4ed52331bf8d90e27", (3, 4, 11, 13, 14)),
        "docling:p318:#/tables/218": ("8e3014683a218521d64341b39284080996fe8f6db0d7c5b9a46aefc9ac8152cd", (5, 8)),
        "docling:p328:#/tables/229": ("f28f732586458e0c61970c47254284d924aca00a44859cabf22428e5f81df639", (2, 3)),
        "docling:p329:#/tables/230": ("04d7632e93f7c6977f87eeb8b629cf3a0d3abe551ed22ea9013af814f66b5425", (8, 11, 12)),
        "docling:p330:#/tables/231": ("5c4b5ecc4669d4df6e08c7110189d2abedc991f439d23195ec53937008516bf8", (6, 7)),
        "docling:p331:#/tables/232": ("22f936b3e2dcca781099760e928dbddfa61eb6e7b84ec34fe735e2830523fb38", (2, 4)),
        "docling:p332:#/tables/233": ("53ed9424aa9454428666b8f72862fba280d3f7a87f648d262956a4728bd569a7", (2, 3)),
        "docling:p333:#/tables/234": ("3b800eedfcac254002aa7c6a389ad795be77950af368ea42e386ca90fe73e4f9", (7, 10, 11, 12)),
        "docling:p334:#/tables/235": ("05d54696432bd9727dc1de89d0d05542cf4031c42565e990f006069aa875dd78", (1, 2, 9, 11, 12)),
        "docling:p335:#/tables/236": ("63a2794a15b0f920b76e1c356dff19e5060eea76263dc41eadf22045d41ec3a8", (3, 6, 12)),
        "docling:p336:#/tables/238": ("76dc1e22264c8ade10b8ff6ac6516478dc0e74ee38e577b72e6b03de6a5a19e4", (2, 3, 4, 5, 6, 9, 10, 12)),
        "docling:p337:#/tables/239": ("d1a7a1c7beb19c6691e895fe1115d6d01bcb680e368816b76ec43360e04e29bd", (3, 4, 8, 9, 11, 12)),
        "docling:p338:#/tables/240": ("f9e6225d8d199e60864a3d82670000c7c3952caa0f71610029e5b947aaa6abd7", (4, 5, 12, 14)),
        "docling:p339:#/tables/241": ("a0ee29e18246cdfea5e80ba41d391fcb8d50225120742675bd51d873bd7aef63", (1, 4, 5, 10, 11, 14, 15)),
        "docling:p340:#/tables/242": ("14f731e334e2b70cd219a9250a7640e83d4fde3f9a6e98b6b5cfa661f1382584", (2, 4, 5, 6, 7, 8, 9, 10, 11, 13, 14, 15, 16)),
        "docling:p341:#/tables/243": ("ff4ecb41a5676f3bfcad9e58410ef61f6cac38967d60dad32f6709be5cc8a967", (2, 3, 4, 7, 8, 11, 13, 14)),
        "docling:p342:#/tables/244": ("a01dba16c8622eca4bea9c2229fa78184c2dc325e0f2476db1fa9bc6635cd100", (1, 3, 4, 5, 6, 7, 8, 10, 13)),
        "docling:p366:#/tables/272": ("9a2fd121649448e6cdb6844f2805ac2be7825d36ef74fbd238aec1a962ff6ea4", (1,)),
        "docling:p367:#/tables/273": ("d95514c19995fed5631023621cbb0a5a6223c50b05e996d24c517c2948d61d68", (14,)),
        "docling:p369:#/tables/276": ("efb2cac6fee63f7bc7d07e4d8044f6541c06b17ce58f746df12ac39705ca622d", (2, 3, 7, 10, 11)),
    },
    # GW_ESA-5-30kW_User-Manual-EN_V1.5.pdf
    "67a7f715ca9db734edba1b4f15b50d1a29c866b172ffd1909759e0abc66c8d2a": {
        "docling:p280:#/tables/174": ("22218fcf83b52fa981352d923550ed886797a0a562d8fa6601d8ca3f2446e458", (2, 4, 5)),
        "docling:p281:#/tables/175": ("720c5fb6d8aa357c8ca38e6a3ea668d32cfcbb77c01ce645439e0abef9d7dd60", (4, 9, 12, 13)),
        "docling:p282:#/tables/176": ("8733bed4ab41a341b45402c7e4095bcff7d02499b47269d0e8ec920332fb2014", (6, 7)),
        "docling:p283:#/tables/177": ("327bf23062e40722ef252be1828ceacebe055746fe94909ea284e7435fcb9d32", (2, 4)),
        "docling:p284:#/tables/178": ("ce49b54b6c4f47ed29befca4bd36f20e513619c3e2ba19b344dece831ff64f19", (6,)),
        "docling:p285:#/tables/179": ("a4dc71ab787ccc5517b3e61ffefc13342f6959479a5cfceb57dbd2ecac3744a0", (6, 9, 10, 11)),
        "docling:p286:#/tables/180": ("b1fe0c66b4b706780d5bf362742eac6dc76a82b473bc794ef81882e60923679d", (1, 3, 4, 8, 11)),
        "docling:p287:#/tables/181": ("0835e84008e78502ca8eb3f6039296d4d26e9a6e400472cb04cb1b35d2041eac", (1, 3, 5)),
        "docling:p296:#/tables/192": ("ae895069523b01845604ad9a246b470bb29c27efe5e951c41d2e33ee8026a6ac", (2, 4, 5)),
        "docling:p297:#/tables/193": ("b3c5840507fe50fc2b78d933775fc7dc6a88ee896f5c30c7d282a32463792936", (5, 10, 13, 14)),
        "docling:p298:#/tables/194": ("20c0ce45e42f561cd95e5d5e66d571ceee9da5f40c65e661fa670edda2487518", (7, 8)),
        "docling:p299:#/tables/195": ("a3860a8015e89b5fa026504c364d86d5203ec53f356791e6e3c37b6ff0a4a269", (3, 5)),
        "docling:p300:#/tables/196": ("988899feebc94b270c52f7cf8ec455a2399c97139671ac231823d5ad3783cd5c", (7,)),
        "docling:p301:#/tables/197": ("d0fbd24e873217e1ae5e63c2fa3d4c664d751de11ed97a9fdc4bb241d044336b", (7, 10, 11, 12)),
        "docling:p302:#/tables/198": ("4ec1ce546e1678b90f12cb51064cd44f96482ffd1cd656a444c27979f2a16d98", (2, 4, 5, 9, 12)),
        "docling:p303:#/tables/199": ("1f1c3c192d4498b9e273d6f582c525c3e0265547a2cf3c3c1a79ceb58bb2fdd9", (2, 4, 6)),
        "docling:p304:#/tables/201": ("b35979aee111961eccad21edc644c1e45fc0bc88d0e16379f603f61b69be2e1d", (2, 3, 4, 5, 6, 9, 10, 12)),
        "docling:p305:#/tables/202": ("cbd5222ec729d1bf846be33d1e8cb9a5244c7f0bed108b36819e99f2dc08ca39", (2, 3, 4, 7, 8, 10, 11)),
        "docling:p306:#/tables/203": ("43fe38f10ffa17afb8e1360a06e65197749f298f8dff6c3b73ea1814ead35afb", (2, 3, 10, 12, 14)),
        "docling:p307:#/tables/204": ("3dc7bc798bf089c56bcab56a57fb7e049f80077acdae1cec79b09329ee304a36", (2, 3, 9, 12, 13, 14, 16)),
        "docling:p308:#/tables/205": ("9249714b695c56d852cf001d155a76cabbf0437485a702bb94a896abf15d75ee", (2, 3, 5, 6, 7, 8, 9, 11, 12, 13, 14)),
        "docling:p309:#/tables/206": ("fd8810d224f0ea4a9346d8d02a53403e6d6d23c9adc5377e4e5977ec3d2e55f3", (1, 2, 3, 4, 5, 6, 9, 11, 12, 13, 14, 16)),
        "docling:p310:#/tables/207": ("04a4826bcd8f179bf006172b836d629dd2c314f8b16c135fd2c5bbe72794e389", (1, 2, 3, 4, 5, 7, 9, 10)),
        "docling:p334:#/tables/233": ("a5207a79ee8ddd0b3a9c8234186de060963fe6d8c293781a197a64f13052dd39", (1,)),
        "docling:p335:#/tables/234": ("395455561a48b0eeaf6a535f395058ff4a0b852ed72d7ec365d503a6011be17f", (3,)),
        "docling:p336:#/tables/235": ("f89d37ab537a771824e49822e3e99ed0aa792ddac256022e8ba190c4c69d2e9b", (3, 6, 20)),
    },
    # GW_BAT-C-60-112kWh_User-Manual-EN_V1.0.pdf
    "c29cbf257d51559ef53f5da36a46ca10b4e5738fbd4a0d06fd74fbaff4a7fcb7": {
        "docling:p81:#/tables/51": ("b7b06d5ffbfc9ba6bdeae9f83991be12fcac45f0022b390a6577ca6c9bd055b9", (9,)),
    },
    # GW_HCA-G2_User-Manual-DE.pdf
    "40681261da527253ab016f450f80c0ed9d5fd406e5d85bae8631c99dadeb6297": {
        "docling:p93:#/tables/29": ("631ad195270a3af8e0377e30bca1c4e7d4a862ce04b0b6fe489ac65449350ede", (4, 6, 7, 8, 9, 12, 14, 15)),
        "docling:p94:#/tables/30": ("91a38cc2c81524280a7433f552939142f4c5f37297c58614d09741da8be21701", (1, 7)),
        "docling:p95:#/tables/31": ("4bb13dbb5f7a01bad4358cdc3f1b9ed02559c56f9d1f18b1a94228bf865b313e", (2, 10, 11)),
        "docling:p96:#/tables/32": ("1fc4188d653dd4c7477fb79dfcf74e58b89bd31dd56b00f4569121dfe9430ed4", (2, 3)),
    },
    # GW_HCA-G2_User-Manual-EN.pdf
    "6a8d11d5afde6aa1840c6c8591a5c4dc379efc1c0953ef144a90d65f5a36e6a9": {
        "docling:p91:#/tables/23": ("e35ad66339967c5c089e449026a864aa4f7d817999c3789bba707990a0bf5fc1", (6, 7, 8, 14)),
        "docling:p92:#/tables/24": ("fc44663fd06b90e70e8a92b099f56568147c04eb17dc0f30d6c9ecf3661b95c8", (1, 7, 8)),
        "docling:p93:#/tables/25": ("6d02ae0bbc497fef96c6e69bfd39399ab05dd65ea4c0ede10eaea00b3baa333c", (3, 4, 11, 12)),
        "docling:p94:#/tables/26": ("e8acad3d790e59aec27fd4a143ab3a683f430f5e9591333cbf31a295db989af8", (3,)),
    },
    # GW_BAT-C-208-261kWh_User-Manual-DE_V1.0.pdf
    "6f2149de8cfe68a734d9d7e338edcf83fd203fa6e4ffca58be1d504e9bc17f2e": {
        "docling:p86:#/tables/50": ("df11dc5ba91e4af1405ceb6c557130dff2a336522574c6c8c4546fdc29b21eff", (8, 9, 10, 11)),
        "docling:p87:#/tables/51": ("46c5b15c98a5719921af63dbe2e7a9c622dfe1862c7d13a29c548e6ec4a78a87", (6, 15)),
        "docling:p88:#/tables/52": ("c9395328794df5998bcdc2c5068b2bf176a8fddcc26121002e7192e8c5f3bc52", (3,)),
    },
    # GW_BAT-C-208-261kWh_User-Manual-EN.pdf
    "ef85dd1a58fc06e52f2dff79dda228884b412d17db7035aa45d41c57840f3f10": {
        "docling:p76:#/tables/49": ("de6da77516b99a3555e373b1677a6ae448fe6d3c7564b10c8140c9404c4b22a5", (8, 9, 10, 11)),
        "docling:p77:#/tables/50": ("865a5d8e9ca89211608f18fb962b26470eb755298a946a48952e00716500b3fe", (6, 15)),
        "docling:p78:#/tables/51": ("c98f1cd3a756c6cc2e0556258ccbfbc4393ec2121184792daf38785898473c75", (3,)),
    },
    # GW_Commercial-Smart-Inverter-Solutions_User-Manual-ET50-DE.pdf
    "8a8ccff3ef4aed792ce8d07f2e959e7d4b77a126a9bb4264c4cd5d4a3d24be8e": {
        "docling:p333:#/tables/247": ("af6e057ac906db2249caf1b56e2155537b50a7f71a75a5b3c6d48b9fb67dbeca", (3, 5)),
        "docling:p334:#/tables/248": ("230ddf2ec4e92d8c8b1e3d0faa27ba26ee0a6f80c27436c38a8d0be04ddef032", (8,)),
    },
    # GW_Commercial-Smart-Inverter-Solutions_User-Manual-ET25-50kW-EN.pdf
    "0645c1ec940d1e5854b6cdeb0d0bbdefa75a40a3cc833389425e6329eabdd16f": {
        "docling:p298:#/tables/219": ("7733c3af0ffa749f4fd0caeca0ca6a6a41e3b17ebef3642b3c49355e3fdf8943", (3, 5)),
        "docling:p299:#/tables/220": ("a8ca2a45ccd772377acc3d45732ae20498369f2bfea9bba6e382128feab7bcc1", (8,)),
    },
    # GW_ESA-5-30kW_User-Manual-EN.pdf
    "894ef3bd6daca659dfb5b605d7fe52fc13f89262144d80be3387a8cd2efd0a75": {
        "docling:p340:#/tables/241": ("cb924fcc12fb5463a818c23a086c7d89e24a01c409077e5b783e943e418673cc", (3, 17)),
    },
    # GW_SEC3000C_User-Manual-EN.pdf
    "98bbe6f74e4d4d0e2437c3917e1fb2365c352ad01b5c46d26ad82876cb18850d": {
        "docling:p155:#/tables/96": ("62673ce0ea6505231f02ca9a3e2b717ded88ed0863c38cc20526e16cb8dc8d8a", (3, 5, 8, 13, 14, 17, 18, 22, 23, 24, 25)),
    },
}
# fmt: on


# The original ruled cells have no model dividers below the split heading.
# Their text begins at the left of the common cell. Docling's colspan alone
# never proves this. Bind each reviewed row to the original PDF and full grid
# (including the printed header spans, their page and every cell's position).
FULL_WIDTH_CELLS: dict[tuple[str, str], tuple[str, tuple[int, ...]]] = {
    # GW BAT-C, both editions: only Ingress Protection, not certification.
    (
        "6f2149de8cfe68a734d9d7e338edcf83fd203fa6e4ffca58be1d504e9bc17f2e",
        "docling:p88:#/tables/52",
    ): ("b21cf0c26db5e501f9d232b99e9bbf0a83bee4463c6ae220b28e0c4fb2eb09af", (3,)),
    (
        "ef85dd1a58fc06e52f2dff79dda228884b412d17db7035aa45d41c57840f3f10",
        "docling:p78:#/tables/51",
    ): ("c8fd9e2ae246f4ca01fb8f040a4fa6ab8018970fe5b75118f181d8c0bcee5415", (3,)),
    # GW ESA DE: the module weight row (6) is split. It must still be
    # attributed by physical column, never shared between G10 and G11.
    (
        "5876178f27d0d899eb0742974b2fd0e7e7885a28638801424d698c9499104c27",
        "docling:p98:#/tables/57",
    ): (
        "498f6d5f6df7a9c839bb460f707fc607b2624063de53d58cc118d36da90b9cf1",
        (3, 4, 7, 8, 9, 10, 11, 12, 13, 15, 17, 18),
    ),
    (
        "5876178f27d0d899eb0742974b2fd0e7e7885a28638801424d698c9499104c27",
        "docling:p99:#/tables/58",
    ): (
        "c8aa10b5da19fd9b09281fe6b0d72db067357d8ead23a47e6842aa63772d5a8e",
        (1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12, 13),
    ),
}


def _digest(fields: object) -> str:
    return hashlib.sha256(
        json.dumps(fields, ensure_ascii=False, sort_keys=True).encode()
    ).hexdigest()


def review_context(
    section: str, boundaries: Sequence[Mapping[str, Any]]
) -> dict[str, str]:
    return {
        "heading": section,
        "restrictions": _digest(
            [(b["kind"], b["quote"], b["source_chunk_id"]) for b in boundaries]
        ),
    }


def reviewed_rows(
    sha: str, page: int, table: str, digest: str, context: Mapping[str, Any]
) -> tuple[int, ...] | None:
    record = _REVIEW.get(sha, {}).get(table)
    if not record:
        return None
    seal, rows = record
    if seal != _digest(
        [sha, page, table, digest, context.get("heading"), context.get("restrictions")]
    ):
        return ()
    return rows


def regional_label(sha: str, table: str) -> str:
    # The manual explicitly heads the inverter and pack data “Thailand
    # models” on p.118. Keep the regional limitation on every projected row.
    if (
        sha == "2c1dd5c1e2f7efd96eba4f24aa3804ee135936ac90bcccfd1a681f2188868f46"
        and table in _REVIEW[sha]
    ):
        return "Thailand models (p. 118)\n"
    return ""
