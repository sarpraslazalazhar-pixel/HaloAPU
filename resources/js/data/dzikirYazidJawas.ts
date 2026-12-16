import type { DzikirItem, DzikirPeriod } from '@/types/ibadah';

export const DZIKIR_YAZID_JAWAS: readonly DzikirItem[] = [
  {
    id: 1,
    title: "Ta'awudz (Berlindung dari Setan)",
    shortTitle: "Ta'awudz",
    category: 'Perlindungan',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi: 'أَعُوذُ بِاللَّهِ مِنَ الشَّيْطَانِ الرَّجِيمِ',
    latinPagi: "A'uudzu billaahi minasy-syaithaanir-rajiim.",
    translationPagi: 'Aku berlindung kepada Allah dari godaan syaitan yang terkutuk.',
    reference: "QS. Al-Mu'minun: 97-98 • HR. Al-Hakim I/562 (Shahih)",
    virtue: "Membentengi diri dari gangguan syaitan sebelum membaca ayat-ayat Al-Qur'an dan dzikir.",
  },
  {
    id: 2,
    title: 'Ayat Kursi (QS. Al-Baqarah: 255)',
    shortTitle: 'Ayat Kursi',
    category: "Al-Qur'an",
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'اللَّهُ لَا إِلَٰهَ إِلَّا هُوَ الْحَيُّ الْقَيُّومُ ۚ لَا تَأْخُذُهُ سِنَةٌ وَلَا نَوْمٌ ۚ لَّهُ مَا فِي السَّمَاوَاتِ وَمَا فِي الْأَرْضِ ۗ مَن ذَا الَّذِي يَشْفَعُ عِندَهُ إِلَّا بِإِذْنِهِ ۚ يَعْلَمُ مَا بَيْنَ أَيْدِيهِمْ وَمَا خَلْفَهُمْ ۖ وَلَا يُحِيطُونَ بِشَيْءٍ مِّنْ عِلْمِهِ إِلَّا بِمَا شَاءَ ۚ وَسِعَ كُرْسِيُّهُ السَّمَاوَاتِ وَالْأَرْضَ ۖ وَلَا يَئُودُهُ حِفْظُهُمَا ۚ وَهُوَ الْعَلِيُّ الْعَظِيمُ',
    latinPagi:
      "Allaahu laa ilaaha illaa Huwal-Hayyul-Qayyuum, laa ta'khudzuhuu sinatuw-walaa nauum, lahuu maa fis-samaawaati wa maa fil-ardh, man dzalladzii yasyfa'u 'indahuu illaa bi-idznih, ya'lamu maa baina aidiihim wa maa khalfahum, wa laa yuhiithuuna bisyai-im-min 'ilmihii illaa bimaa syaa', wasi'a kursiyyuhus-samaawaati wal-ardh, wa laa ya-uuduhuu hifzhuhumaa wa Huwal-'Aliyyul-'Azhiim.",
    translationPagi:
      "Allah, tidak ada ilah yang berhak diibadahi dengan benar melainkan Dia Yang Hidup kekal lagi terus-menerus mengurus (makhluk-Nya); tidak mengantuk dan tidak tidur. Kepunyaan-Nya apa yang di langit dan di bumi. Tiada yang dapat memberi syafa'at di sisi Allah tanpa izin-Nya. Allah mengetahui apa-apa yang di hadapan mereka dan di belakang mereka, dan mereka tidak mengetahui apa-apa dari ilmu Allah melainkan apa yang dikehendaki-Nya. Kursi Allah meliputi langit dan bumi. Dan Allah tidak merasa berat memelihara keduanya, dan Allah Maha Tinggi lagi Maha Besar.",
    reference: "QS. Al-Baqarah: 255 • HR. An-Nasa-i ('Amalul Yaum wal Lailah no. 964) & Al-Hakim I/562",
    virtue:
      'Barangsiapa membacanya di waktu pagi maka ia dilindungi dari gangguan jin hingga petang, dan barangsiapa membacanya di waktu petang maka ia dilindungi hingga pagi.',
  },
  {
    id: 3,
    title: 'Surat Al-Ikhlas',
    shortTitle: 'Surat Al-Ikhlas',
    category: "Al-Qur'an",
    periodScope: 'both',
    targetCount: 3,
    arabicPagi:
      'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ ۝ قُلْ هُوَ اللَّهُ أَحَدٌ ۝ اللَّهُ الصَّمَدُ ۝ لَمْ يَلِدْ وَلَمْ يُولَدْ ۝ وَلَمْ يَكُن لَّهُ كُفُوًا أَحَدٌ',
    latinPagi:
      'Bismillaahir-rahmaanir-rahiim. Qul Huwallaahu ahad. Allaahush-shamad. Lam yalid wa lam yuulad. Wa lam yakul-lahuu kufuwan ahad.',
    translationPagi:
      'Dengan nama Allah Yang Maha Pengasih lagi Maha Penyayang. Katakanlah: Dialah Allah, Yang Maha Esa. Allah adalah Tuhan yang bergantung kepada-Nya segala sesuatu. Dia tiada beranak dan tidak pula diperanakkan, dan tidak ada seorang pun yang setara dengan Dia.',
    reference: 'QS. Al-Ikhlash: 1-4 • HR. Abu Dawud no. 5082, At-Tirmidzi no. 3575',
    virtue:
      'Dibaca 3 kali bersama Al-Falaq dan An-Naas pada pagi dan petang, maka akan mencukupkanmu dari segala sesuatu.',
  },
  {
    id: 4,
    title: 'Surat Al-Falaq',
    shortTitle: 'Surat Al-Falaq',
    category: "Al-Qur'an",
    periodScope: 'both',
    targetCount: 3,
    arabicPagi:
      'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ ۝ قُلْ أَعُوذُ بِرَبِّ الْفَلَقِ ۝ مِن شَرِّ مَا خَلَقَ ۝ وَمِن شَرِّ غَاسِقٍ إِذَا وَقَبَ ۝ وَمِن شَرِّ النَّفَّاثَاتِ فِي الْعُقَدِ ۝ وَمِن شَرِّ حَاسِدٍ إِذَا حَسَدَ',
    latinPagi:
      "Bismillaahir-rahmaanir-rahiim. Qul a'uudzu birabbil-falaq. Min syarri maa khalaq. Wa min syarri ghaasiqin idzaa waqab. Wa min syarrin-naffaatsaati fil-'uqad. Wa min syarri haasidin idzaa hasad.",
    translationPagi:
      'Dengan nama Allah Yang Maha Pengasih lagi Maha Penyayang. Katakanlah: Aku berlindung kepada Tuhan Yang Menguasai subuh, dari kejahatan makhluk-Nya, dan dari kejahatan malam apabila telah gelap gulita, dan dari kejahatan wanita-wanita tukang sihir yang menghembus pada buhul-buhul, dan dari kejahatan pendengki bila ia dengki.',
    reference: 'QS. Al-Falaq: 1-5 • HR. Abu Dawud no. 5082, At-Tirmidzi no. 3575',
    virtue:
      'Dibaca 3 kali bersama Al-Ikhlash dan An-Naas pada pagi dan petang untuk penjagaan menyeluruh dari segala keburukan.',
  },
  {
    id: 5,
    title: 'Surat An-Nas',
    shortTitle: 'Surat An-Nas',
    category: "Al-Qur'an",
    periodScope: 'both',
    targetCount: 3,
    arabicPagi:
      'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ ۝ قُلْ أَعُوذُ بِرَبِّ النَّاسِ ۝ مَلِكِ النَّاسِ ۝ إِلَٰهِ النَّاسِ ۝ مِن شَرِّ الْوَسْوَاسِ الْخَنَّاسِ ۝ الَّذِي يُوَسْوِسُ فِي صُدُورِ النَّاسِ ۝ مِنَ الْجِنَّةِ وَالنَّاسِ',
    latinPagi:
      "Bismillaahir-rahmaanir-rahiim. Qul a'uudzu birabbin-naas. Malikin-naas. Ilaahin-naas. Min syarril-waswaasil-khannaas. Alladzii yuwaswisu fii shuduurin-naas. Minal-jinnati wan-naas.",
    translationPagi:
      'Dengan nama Allah Yang Maha Pengasih lagi Maha Penyayang. Katakanlah: Aku berlindung kepada Tuhan (yang memelihara dan menguasai) manusia. Raja manusia. Sembahan manusia. Dari kejahatan (bisikan) syaitan yang biasa bersembunyi, yang membisikkan (kejahatan) ke dalam dada manusia, dari (golongan) jin dan manusia.',
    reference: 'QS. An-Naas: 1-6 • HR. Abu Dawud no. 5082, At-Tirmidzi no. 3575',
    virtue:
      'Dibaca 3 kali pada pagi dan petang sebagai perlindungan dari bisikan syaitan dan kejahatan jin maupun manusia.',
  },
  {
    id: 6,
    title: 'Doa Masuk Waktu Pagi & Perlindungan',
    titlePetang: 'Doa Masuk Waktu Petang & Perlindungan',
    shortTitle: 'Doa Masuk Pagi',
    shortTitlePetang: 'Doa Masuk Petang',
    category: 'Doa Masuk Waktu',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'أَصْبَحْنَا وَأَصْبَحَ الْمُلْكُ لِلَّهِ، وَالْحَمْدُ لِلَّهِ، لَا إِلَٰهَ إِلَّا اللَّهُ وَحْدَهُ لَا شَرِيكَ لَهُ، لَهُ الْمُلْكُ وَلَهُ الْحَمْدُ وَهُوَ عَلَىٰ كُلِّ شَيْءٍ قَدِيرٌ. رَبِّ أَسْأَلُكَ خَيْرَ مَا فِي هَٰذَا الْيَوْمِ وَخَيْرَ مَا بَعْدَهُ، وَأَعُوذُ بِكَ مِنْ شَرِّ مَا فِي هَٰذَا الْيَوْمِ وَشَرِّ مَا بَعْدَهُ، رَبِّ أَعُوذُ بِكَ مِنَ الْكَسَلِ وَسُوءِ الْكِبَرِ، رَبِّ أَعُوذُ بِكَ مِنْ عَذَابٍ فِي النَّارِ وَعَذَابٍ فِي الْقَبْرِ.',
    arabicPetang:
      'أَمْسَيْنَا وَأَمْسَى الْمُلْكُ لِلَّهِ، وَالْحَمْدُ لِلَّهِ، لَا إِلَٰهَ إِلَّا اللَّهُ وَحْدَهُ لَا شَرِيكَ لَهُ، لَهُ الْمُلْكُ وَلَهُ الْحَمْدُ وَهُوَ عَلَىٰ كُلِّ شَيْءٍ قَدِيرٌ. رَبِّ أَسْأَلُكَ خَيْرَ مَا فِي هَٰذِهِ اللَّيْلَةِ وَخَيْرَ مَا بَعْدَهَا، وَأَعُوذُ بِكَ مِنْ شَرِّ مَا فِي هَٰذِهِ اللَّيْلَةِ وَشَرِّ مَا بَعْدَهَا، رَبِّ أَعُوذُ بِكَ مِنَ الْكَسَلِ وَسُوءِ الْكِبَرِ، رَبِّ أَعُوذُ بِكَ مِنْ عَذَابٍ فِي النَّارِ وَعَذَابٍ فِي الْقَبْرِ.',
    latinPagi:
      "Ashbahnaa wa ashbahal-mulku lillaahi, wal-hamdulillaahi, laa ilaaha illallaahu wahdahuu laa syariika lah, lahul-mulku wa lahul-hamdu wa Huwa 'alaa kulli syai-in qadiir. Rabbi as-aluka khaira maa fii haadzal-yaumi wa khaira maa ba'dah, wa a'uudzu bika min syarri maa fii haadzal-yaumi wa syarri maa ba'dah, Rabbi a'uudzu bika minal-kasali wa suu-il-kibar, Rabbi a'uudzu bika min 'adzaabin fin-naari wa 'adzaabin fil-qabr.",
    latinPetang:
      "Amsainaa wa amsal-mulku lillaahi, wal-hamdulillaahi, laa ilaaha illallaahu wahdahuu laa syariika lah, lahul-mulku wa lahul-hamdu wa Huwa 'alaa kulli syai-in qadiir. Rabbi as-aluka khaira maa fii haadzihil-lailati wa khaira maa ba'dahaa, wa a'uudzu bika min syarri maa fii haadzihil-lailati wa syarri maa ba'dahaa, Rabbi a'uudzu bika minal-kasali wa suu-il-kibar, Rabbi a'uudzu bika min 'adzaabin fin-naari wa 'adzaabin fil-qabr.",
    translationPagi:
      'Kami telah memasuki waktu pagi dan kerajaan hanya milik Allah, segala puji bagi Allah. Tidak ada ilah yang berhak diibadahi dengan benar melainkan Allah Yang Maha Esa, tiada sekutu bagi-Nya. Bagi-Nya kerajaan dan bagi-Nya pujian. Dia-lah Yang Mahakuasa atas segala sesuatu. Wahai Rabbku, aku mohon kepada-Mu kebaikan di hari ini dan kebaikan sesudahnya. Aku berlindung kepada-Mu dari kejahatan hari ini dan kejahatan sesudahnya. Wahai Rabbku, aku berlindung kepada-Mu dari kemalasan dan kejelekan di hari tua. Wahai Rabbku, aku berlindung kepada-Mu dari siksaan di neraka dan siksaan di alam kubur.',
    translationPetang:
      'Kami telah memasuki waktu petang dan kerajaan hanya milik Allah, segala puji bagi Allah. Tidak ada ilah yang berhak diibadahi dengan benar melainkan Allah Yang Maha Esa, tiada sekutu bagi-Nya. Bagi-Nya kerajaan dan bagi-Nya pujian. Dia-lah Yang Mahakuasa atas segala sesuatu. Wahai Rabbku, aku mohon kepada-Mu kebaikan di malam ini dan kebaikan sesudahnya. Aku berlindung kepada-Mu dari kejahatan malam ini dan kejahatan sesudahnya. Wahai Rabbku, aku berlindung kepada-Mu dari kemalasan dan kejelekan di hari tua. Wahai Rabbku, aku berlindung kepada-Mu dari siksaan di neraka dan siksaan di alam kubur.',
    reference: 'HR. Muslim no. 2723',
    virtue:
      'Ikrar tauhid serta permohonan kebaikan hari atau malam ini dan perlindungan dari kemalasan, kepikunan, adzab neraka, dan adzab kubur.',
  },
  {
    id: 7,
    title: 'Doa Pertolongan di Waktu Pagi',
    titlePetang: 'Doa Pertolongan di Waktu Petang',
    shortTitle: 'Doa Pertolongan Pagi',
    shortTitlePetang: 'Doa Pertolongan Petang',
    category: 'Doa Harian',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi: 'اللَّهُمَّ بِكَ أَصْبَحْنَا، وَبِكَ أَمْسَيْنَا، وَبِكَ نَحْيَا، وَبِكَ نَمُوتُ، وَإِلَيْكَ النُّشُورُ.',
    arabicPetang: 'اللَّهُمَّ بِكَ أَمْسَيْنَا، وَبِكَ أَصْبَحْنَا، وَبِكَ نَحْيَا، وَبِكَ نَمُوتُ، وَإِلَيْكَ الْمَصِيرُ.',
    latinPagi:
      'Allaahumma bika ashbahnaa, wa bika amsainaa, wa bika nahyaa, wa bika namuutu, wa ilaikan-nusyuur.',
    latinPetang:
      'Allaahumma bika amsainaa, wa bika ashbahnaa, wa bika nahyaa, wa bika namuutu, wa ilaikal-mashiir.',
    translationPagi:
      'Ya Allah, dengan rahmat dan pertolongan-Mu kami memasuki waktu pagi, dengan rahmat dan pertolongan-Mu kami memasuki waktu petang, dengan rahmat dan pertolongan-Mu kami hidup, dengan kehendak-Mu kami mati, dan hanya kepada-Mu kebangkitan (semua makhluk).',
    translationPetang:
      'Ya Allah, dengan rahmat dan pertolongan-Mu kami memasuki waktu petang, dengan rahmat dan pertolongan-Mu kami memasuki waktu pagi, dengan rahmat dan pertolongan-Mu kami hidup, dengan kehendak-Mu kami mati, dan hanya kepada-Mu tempat kembali.',
    reference: 'HR. At-Tirmidzi no. 3391, Abu Dawud no. 5068, Ibnu Majah no. 3868',
    virtue:
      'Pengakuan bahwa seluruh kehidupan, kematian, dan kebangkitan berada di bawah kekuasaan Allah semata.',
  },
  {
    id: 8,
    title: 'Sayyidul Istighfar (Penghulu Istighfar)',
    shortTitle: 'Sayyidul Istighfar',
    category: 'Istighfar',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'اللَّهُمَّ أَنْتَ رَبِّي لَا إِلَٰهَ إِلَّا أَنْتَ، خَلَقْتَنِي وَأَنَا عَبْدُكَ، وَأَنَا عَلَىٰ عَهْدِكَ وَوَعْدِكَ مَا اسْتَطَعْتُ، أَعُوذُ بِكَ مِنْ شَرِّ مَا صَنَعْتُ، أَبُوءُ لَكَ بِنِعْمَتِكَ عَلَيَّ، وَأَبُوءُ بِذَنْبِي فَاغْفِرْ لِي فَإِنَّهُ لَا يَغْفِرُ الذُّنُوبَ إِلَّا أَنْتَ.',
    latinPagi:
      "Allaahumma Anta Rabbii laa ilaaha illaa Anta, khalaqtanii wa anaa 'abduka, wa anaa 'alaa 'ahdika wa wa'dika mastatha'tu, a'uudzu bika min syarri maa shana'tu, abuu-u laka bini'matika 'alayya, wa abuu-u bidzanbii faghfir lii fa-innahuu laa yaghfirudz-dzunuuba illaa Anta.",
    translationPagi:
      'Ya Allah, Engkau adalah Rabbku, tidak ada ilah yang berhak diibadahi dengan benar melainkan Engkau. Engkau-lah yang menciptakanku dan aku adalah hamba-Mu. Aku akan setia pada perjanjianku dengan-Mu semampuku. Aku berlindung kepada-Mu dari kejelekan yang kuperbuat. Aku mengakui nikmat-Mu kepadaku dan aku mengakui dosaku, oleh karena itu, ampunilah aku. Sesungguhnya tiada yang mengampuni dosa kecuali Engkau.',
    reference: 'HR. Al-Bukhari no. 6306',
    virtue:
      'Penghulu istighfar: barangsiapa membacanya dengan yakin di waktu pagi lalu meninggal sebelum petang, atau di waktu petang lalu meninggal sebelum pagi, maka ia termasuk penghuni surga.',
  },
  {
    id: 9,
    title: 'Doa Kesehatan Badan & Perlindungan dari Kekufuran',
    shortTitle: 'Doa Kesehatan Badan',
    category: 'Doa Perlindungan',
    periodScope: 'both',
    targetCount: 3,
    arabicPagi:
      'اللَّهُمَّ عَافِنِي فِي بَدَنِي، اللَّهُمَّ عَافِنِي فِي سَمْعِي، اللَّهُمَّ عَافِنِي فِي بَصَرِي، لَا إِلَٰهَ إِلَّا أَنْتَ. اللَّهُمَّ إِنِّي أَعُوذُ بِكَ مِنَ الْكُفْرِ وَالْفَقْرِ، وَأَعُوذُ بِكَ مِنْ عَذَابِ الْقَبْرِ، لَا إِلَٰهَ إِلَّا أَنْتَ.',
    latinPagi:
      "Allaahumma 'aafinii fii badanii, Allaahumma 'aafinii fii sam'ii, Allaahumma 'aafinii fii basharii, laa ilaaha illaa Anta. Allaahumma innii a'uudzu bika minal-kufri wal-faqri, wa a'uudzu bika min 'adzaabil-qabri, laa ilaaha illaa Anta.",
    translationPagi:
      'Ya Allah, selamatkanlah tubuhku (dari penyakit dan apa yang tidak kuinginkan). Ya Allah, selamatkanlah pendengaranku (dari penyakit dan maksiat). Ya Allah, selamatkanlah penglihatanku, tidak ada ilah yang berhak diibadahi dengan benar melainkan Engkau. Ya Allah, sesungguhnya aku berlindung kepada-Mu dari kekufuran dan kefakiran. Aku berlindung kepada-Mu dari siksa kubur, tidak ada ilah yang berhak diibadahi dengan benar melainkan Engkau.',
    reference: 'HR. Abu Dawud no. 5090, Ahmad V/42 (Hasan)',
    virtue:
      'Doa memohon kesehatan jasmani dan panca indera serta perlindungan dari kekufuran, kefakiran, dan adzab kubur.',
  },
  {
    id: 10,
    title: 'Doa Ampunan & Keselamatan Dunia Akhirat',
    shortTitle: 'Doa Keselamatan Dunia Akhirat',
    category: 'Doa Keselamatan',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'اللَّهُمَّ إِنِّي أَسْأَلُكَ الْعَفْوَ وَالْعَافِيَةَ فِي الدُّنْيَا وَالْآخِرَةِ، اللَّهُمَّ إِنِّي أَسْأَلُكَ الْعَفْوَ وَالْعَافِيَةَ فِي دِينِي وَدُنْيَايَ وَأَهْلِي وَمَالِي، اللَّهُمَّ اسْتُرْ عَوْرَاتِي وَآمِنْ رَوْعَاتِي، اللَّهُمَّ احْفَظْنِي مِنْ بَيْنِ يَدَيَّ وَمِنْ خَلْفِي وَعَنْ يَمِينِي وَعَنْ شِمَالِي وَمِنْ فَوْقِي، وَأَعُوذُ بِعَظَمَتِكَ أَنْ أُغْتَالَ مِنْ تَحْتِي.',
    latinPagi:
      "Allaahumma innii as-alukal-'afwa wal-'aafiyata fid-dunyaa wal-aakhirah. Allaahumma innii as-alukal-'afwa wal-'aafiyata fii diinii wa dunyaaya wa ahlii wa maalii. Allaahummastur 'auraatii wa aamin rau'aatii. Allaahummahfazhnii mim-baini yadayya wa min khalfii wa 'ay-yamiinii wa 'an syimaalii wa min fauqii, wa a'uudzu bi'azhamatika an ughtaala min tahtii.",
    translationPagi:
      'Ya Allah, sesungguhnya aku memohon kebajikan dan keselamatan di dunia dan akhirat. Ya Allah, sesungguhnya aku memohon kebajikan dan keselamatan dalam agama, dunia, keluarga, dan hartaku. Ya Allah, tutupilah auratku (aib dan sesuatu yang tidak layak dilihat orang) dan tenteramkanlah aku dari rasa takut. Ya Allah, peliharalah aku dari muka, belakang, kanan, kiri, dan atasku. Aku berlindung dengan kebesaran-Mu, agar aku tidak disambar dari bawahku (oleh ular atau ditenggelamkan ke dalam bumi dan lain-lain yang membuat aku jatuh).',
    reference: 'HR. Abu Dawud no. 5074, Ibnu Majah no. 3871 (Shahih)',
    virtue:
      "Rasulullah shallallahu 'alaihi wa sallam tidak pernah meninggalkan doa ini pada pagi dan petang sebagai penjagaan menyeluruh dari segala arah.",
  },
  {
    id: 11,
    title: 'Doa Perlindungan dari Keburukan Diri & Setan',
    shortTitle: 'Doa Perlindungan Diri & Setan',
    category: 'Doa Perlindungan',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'اللَّهُمَّ عَالِمَ الْغَيْبِ وَالشَّهَادَةِ، فَاطِرَ السَّمَاوَاتِ وَالْأَرْضِ، رَبَّ كُلِّ شَيْءٍ وَمَلِيكَهُ، أَشْهَدُ أَنْ لَا إِلَٰهَ إِلَّا أَنْتَ، أَعُوذُ بِكَ مِنْ شَرِّ نَفْسِي، وَمِنْ شَرِّ الشَّيْطَانِ وَشِرْكِهِ، وَأَنْ أَقْتَرِفَ عَلَىٰ نَفْسِي سُوءًا أَوْ أَجُرَّهُ إِلَىٰ مُسْلِمٍ.',
    latinPagi:
      "Allaahumma 'aalimal-ghaibi wasy-syahaadati faathiras-samaawaati wal-ardhi, Rabba kulli syai-in wa maliikahu, asyhadu allaa ilaaha illaa Anta, a'uudzu bika min syarri nafsii, wa min syarrisy-syaithaani wa syirkihi, wa an aqtarifa 'alaa nafsii suu-an au ajurrahuu ilaa muslim.",
    translationPagi:
      'Ya Allah, Yang Maha Mengetahui yang ghaib dan yang nyata, wahai Rabb Pencipta langit dan bumi, Rabb segala sesuatu dan yang merajainya. Aku bersaksi bahwa tidak ada ilah yang berhak diibadahi dengan benar melainkan Engkau. Aku berlindung kepada-Mu dari kejahatan diriku, setan dan balatentaranya (atau ajakannya kepada syirik), dan aku (berlindung kepada-Mu) dari berbuat kejelekan terhadap diriku atau menyeretnya kepada seorang muslim.',
    reference: 'HR. At-Tirmidzi no. 3392, Abu Dawud no. 5067 (Shahih)',
    virtue:
      "Diajarkan Nabi shallallahu 'alaihi wa sallam kepada Abu Bakr Ash-Shiddiq radhiyallahu 'anhu untuk dibaca di pagi, petang, dan hendak tidur.",
  },
  {
    id: 12,
    title: 'Doa Perlindungan dari Segala Bahaya',
    shortTitle: 'Doa Perlindungan dari Bahaya',
    category: 'Doa Perlindungan',
    periodScope: 'both',
    targetCount: 3,
    arabicPagi:
      'بِسْمِ اللَّهِ الَّذِي لَا يَضُرُّ مَعَ اسْمِهِ شَيْءٌ فِي الْأَرْضِ وَلَا فِي السَّمَاءِ وَهُوَ السَّمِيعُ الْعَلِيمُ.',
    latinPagi:
      "Bismillaahilladzii laa yadhurru ma'asmihii syai-un fil-ardhi wa laa fis-samaa-i wa Huwas-Samii'ul-'Aliim.",
    translationPagi:
      'Dengan nama Allah yang bila disebut, segala sesuatu di bumi dan langit tidak akan berbahaya, Dia-lah Yang Maha Mendengar lagi Maha Mengetahui.',
    reference: 'HR. Abu Dawud no. 5088, At-Tirmidzi no. 3388, Ibnu Majah no. 3869',
    virtue:
      'Barangsiapa membacanya tiga kali di waktu pagi, tidak akan ditimpa musibah mendadak hingga petang; dan bila dibaca di waktu petang, tidak akan ditimpa musibah mendadak hingga pagi.',
  },
  {
    id: 13,
    title: 'Doa Ridha kepada Allah, Islam & Nabi Muhammad ﷺ',
    shortTitle: 'Doa Ridha Allah & Islam',
    category: 'Ikrar Iman',
    periodScope: 'both',
    targetCount: 3,
    arabicPagi:
      'رَضِيتُ بِاللَّهِ رَبًّا، وَبِالْإِسْلَامِ دِينًا، وَبِمُحَمَّدٍ صَلَّى اللَّهُ عَلَيْهِ وَسَلَّمَ نَبِيًّا.',
    latinPagi:
      "Radhiitu billaahi Rabbaa, wa bil-Islaami diinaa, wa bi-Muhammadin shallallaahu 'alaihi wa sallama nabiyyaa.",
    translationPagi:
      "Aku ridha Allah sebagai Rabbku, Islam sebagai agamaku, dan Muhammad shallallahu 'alaihi wa sallam sebagai Nabiku.",
    reference: 'HR. Ahmad IV/337, Abu Dawud no. 5072, At-Tirmidzi no. 3389',
    virtue:
      'Barangsiapa membacanya tiga kali pada waktu pagi dan tiga kali pada waktu petang, maka menjadi hak atas Allah untuk meridhainya pada hari Kiamat.',
  },
  {
    id: 14,
    title: 'Doa Memohon Pertolongan & Perbaikan Urusan',
    shortTitle: 'Doa Perbaikan Urusan',
    category: 'Doa Harian',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'يَا حَيُّ يَا قَيُّومُ بِرَحْمَتِكَ أَسْتَغِيثُ، أَصْلِحْ لِي شَأْنِي كُلَّهُ، وَلَا تَكِلْنِي إِلَىٰ نَفْسِي طَرْفَةَ عَيْنٍ.',
    latinPagi:
      "Yaa Hayyu yaa Qayyuumu birahmatika astaghiitsu, ashlih lii sya'nii kullahu, wa laa takilnii ilaa nafsii tharfata 'ain.",
    translationPagi:
      'Wahai Rabb Yang Maha Hidup, wahai Rabb Yang Berdiri Sendiri (tidak butuh segala sesuatu), dengan rahmat-Mu aku meminta pertolongan, perbaikilah segala urusanku dan jangan Engkau serahkan diriku kepada diriku sendiri meski sekejap mata.',
    reference: "HR. An-Nasa-i ('Amalul Yaum wal Lailah no. 575), Al-Hakim I/545 (Shahih)",
    virtue:
      "Wasiat Rasulullah shallallahu 'alaihi wa sallam kepada Fatimah radhiyallahu 'anha agar membacanya pagi dan petang.",
  },
  {
    id: 15,
    title: 'Doa di Atas Fitrah Islam di Waktu Pagi',
    titlePetang: 'Doa di Atas Fitrah Islam di Waktu Petang',
    shortTitle: 'Doa Fitrah Islam Pagi',
    shortTitlePetang: 'Doa Fitrah Islam Petang',
    category: 'Ikrar Iman',
    periodScope: 'both',
    targetCount: 1,
    arabicPagi:
      'أَصْبَحْنَا عَلَىٰ فِطْرَةِ الْإِسْلَامِ، وَعَلَىٰ كَلِمَةِ الْإِخْلَاصِ، وَعَلَىٰ دِينِ نَبِيِّنَا مُحَمَّدٍ صَلَّى اللَّهُ عَلَيْهِ وَسَلَّمَ، وَعَلَىٰ مِلَّةِ أَبِينَا إِبْرَاهِيمَ حَنِيفًا مُسْلِمًا وَمَا كَانَ مِنَ الْمُشْرِكِينَ.',
    arabicPetang:
      'أَمْسَيْنَا عَلَىٰ فِطْرَةِ الْإِسْلَامِ، وَعَلَىٰ كَلِمَةِ الْإِخْلَاصِ، وَعَلَىٰ دِينِ نَبِيِّنَا مُحَمَّدٍ صَلَّى اللَّهُ عَلَيْهِ وَسَلَّمَ، وَعَلَىٰ مِلَّةِ أَبِينَا إِبْرَاهِيمَ حَنِيفًا مُسْلِمًا وَمَا كَانَ مِنَ الْمُشْرِكِينَ.',
    latinPagi:
      "Ashbahnaa 'alaa fithratil-Islaam, wa 'alaa kalimatil-ikhlaash, wa 'alaa diini nabiyyinaa Muhammadin shallallaahu 'alaihi wa sallam, wa 'alaa millati abiinaa Ibraahiima haniifam-muslimaw-wa maa kaana minal-musyrikiin.",
    latinPetang:
      "Amsainaa 'alaa fithratil-Islaam, wa 'alaa kalimatil-ikhlaash, wa 'alaa diini nabiyyinaa Muhammadin shallallaahu 'alaihi wa sallam, wa 'alaa millati abiinaa Ibraahiima haniifam-muslimaw-wa maa kaana minal-musyrikiin.",
    translationPagi:
      "Di waktu pagi kami memegang agama Islam, kalimat ikhlas (kalimat syahadat Laa ilaaha illallaah), agama Nabi kami Muhammad shallallahu 'alaihi wa sallam, dan agama bapak kami Ibrahim, yang berdiri di atas jalan yang lurus, muslim, dan tidak tergolong orang-orang musyrik.",
    translationPetang:
      "Di waktu petang kami memegang agama Islam, kalimat ikhlas (kalimat syahadat Laa ilaaha illallaah), agama Nabi kami Muhammad shallallahu 'alaihi wa sallam, dan agama bapak kami Ibrahim, yang berdiri di atas jalan yang lurus, muslim, dan tidak tergolong orang-orang musyrik.",
    reference: 'HR. Ahmad III/406-407, Ibnu Sunni no. 34 (Shahih)',
    virtue:
      "Meneguhkan diri setiap pagi dan petang di atas fitrah Islam, tauhid, dan sunnah Nabi Muhammad shallallahu 'alaihi wa sallam.",
  },
  {
    id: 16,
    title: 'Dzikir Tasbih & Tahmid',
    shortTitle: 'Tasbih & Tahmid',
    category: 'Dzikir & Tasbih',
    periodScope: 'both',
    targetCount: 100,
    arabicPagi: 'سُبْحَانَ اللَّهِ وَبِحَمْدِهِ.',
    latinPagi: 'Subhaanallaahi wa bihamdih.',
    translationPagi: 'Mahasuci Allah dan segala puji bagi-Nya.',
    reference: 'HR. Muslim no. 2692',
    virtue:
      'Barangsiapa mengucapkannya 100 kali pada waktu pagi dan 100 kali pada waktu petang, tidak ada seorang pun pada hari Kiamat yang datang membawa amalan lebih baik darinya kecuali orang yang membaca seperti itu atau lebih banyak.',
  },
  {
    id: 17,
    title: 'Dzikir Tauhid & Kemahakuasaan Allah',
    shortTitle: 'Dzikir Tauhid',
    category: 'Dzikir Tauhid',
    periodScope: 'both',
    targetCount: 10,
    arabicPagi:
      'لَا إِلَٰهَ إِلَّا اللَّهُ وَحْدَهُ لَا شَرِيكَ لَهُ، لَهُ الْمُلْكُ وَلَهُ الْحَمْدُ وَهُوَ عَلَىٰ كُلِّ شَيْءٍ قَدِيرٌ.',
    latinPagi:
      "Laa ilaaha illallaahu wahdahuu laa syariika lah, lahul-mulku wa lahul-hamdu wa Huwa 'alaa kulli syai-in qadiir.",
    translationPagi:
      'Tidak ada ilah yang berhak diibadahi dengan benar selain Allah Yang Maha Esa, tidak ada sekutu bagi-Nya. Bagi-Nya kerajaan dan bagi-Nya segala puji. Dan Dia Mahakuasa atas segala sesuatu.',
    reference: 'HR. Al-Bukhari no. 3293, Muslim no. 2691, Abu Dawud no. 5077',
    virtue:
      "Barangsiapa membacanya 10 kali (atau 100 kali pada pagi hari), baginya pahala membebaskan budak dari anak keturunan Nabi Isma'il, dicatat baginya 10 kebaikan, dihapus 10 keburukan, diangkat 10 derajat, dan terjaga dari syaitan hingga petang atau pagi.",
    countNote: 'Dibaca 10x di waktu pagi (atau 100x untuk keutamaan penuh dalam sehari)',
    countNotePetang: 'Dibaca 10x di waktu petang (keutamaan 100x khusus di waktu pagi)',
  },
  {
    id: 18,
    title: 'Dzikir Tasbih Sejumlah Makhluk-Nya',
    shortTitle: 'Tasbih Pagi',
    category: 'Dzikir & Tasbih',
    periodScope: 'pagi',
    targetCount: 3,
    arabicPagi:
      'سُبْحَانَ اللَّهِ وَبِحَمْدِهِ: عَدَدَ خَلْقِهِ، وَرِضَا نَفْسِهِ، وَزِنَةَ عَرْشِهِ، وَمِدَادَ كَلِمَاتِهِ.',
    latinPagi:
      "Subhaanallaahi wa bihamdih: 'adada khalqih, wa ridhaa nafsih, wa zinata 'arsyih, wa midaada kalimaatih.",
    translationPagi:
      "Mahasuci Allah, aku memuji-Nya sebanyak makhluk-Nya, sejauh keridhaan-Nya, seberat timbangan 'Arsy-Nya, dan sebanyak tinta tulisan kalimat-Nya.",
    reference: 'HR. Muslim no. 2726',
    virtue:
      'Dibaca 3 kali pada waktu pagi saja; nilainya lebih utama daripada berdzikir panjang sejak fajar hingga Dhuha.',
  },
  {
    id: 19,
    title: 'Doa Memohon Ilmu Bermanfaat, Rezeki Halal & Amal Diterima',
    shortTitle: 'Doa Ilmu & Rezeki',
    category: 'Doa Pagi',
    periodScope: 'pagi',
    targetCount: 1,
    arabicPagi: 'اللَّهُمَّ إِنِّي أَسْأَلُكَ عِلْمًا نَافِعًا، وَرِزْقًا طَيِّبًا، وَعَمَلًا مُتَقَبَّلًا.',
    latinPagi: "Allaahumma innii as-aluka 'ilman naafi'aa, wa rizqan thayyibaa, wa 'amalan mutaqabbalaa.",
    translationPagi:
      'Ya Allah, sesungguhnya aku memohon kepada-Mu ilmu yang bermanfaat, rezeki yang halal (baik), dan amal yang diterima.',
    reference: 'HR. Ibnu Majah no. 925, Ahmad VI/322 (Shahih)',
    virtue:
      'Dibaca pada waktu pagi saja (setelah salam shalat Shubuh) untuk memohon ilmu yang bermanfaat, rezeki yang halal, dan amal shaleh yang diterima.',
  },
  {
    id: 20,
    title: 'Istighfar & Taubat Harian',
    shortTitle: 'Istighfar & Taubat',
    category: 'Istighfar',
    periodScope: 'both',
    targetCount: 100,
    arabicPagi: 'أَسْتَغْفِرُ اللَّهَ وَأَتُوبُ إِلَيْهِ.',
    latinPagi: 'Astaghfirullaaha wa atuubu ilaih.',
    translationPagi: 'Aku memohon ampun kepada Allah dan bertobat kepada-Nya.',
    reference: 'HR. Al-Bukhari no. 6307, Muslim no. 2702',
    virtue:
      "Rasulullah shallallahu 'alaihi wa sallam beristighfar dan bertaubat kepada Allah lebih dari 70 hingga 100 kali dalam sehari.",
  },
  {
    id: 21,
    title: 'Doa Perlindungan dari Kejahatan Makhluk',
    shortTitle: 'Doa Perlindungan Malam',
    category: 'Doa Petang',
    periodScope: 'petang',
    targetCount: 3,
    arabicPagi: 'أَعُوذُ بِكَلِمَاتِ اللَّهِ التَّامَّاتِ مِنْ شَرِّ مَا خَلَقَ.',
    latinPagi: "A'uudzu bikalimaatillaahit-taammaati min syarri maa khalaq.",
    translationPagi:
      'Aku berlindung dengan kalimat-kalimat Allah yang sempurna dari kejahatan makhluk yang diciptakan-Nya.',
    reference: 'HR. Muslim no. 2708, 2709, At-Tirmidzi no. 3604',
    virtue:
      'Dibaca 3 kali pada waktu petang saja; barangsiapa membacanya maka ia tidak akan dimudharatkan oleh racun atau sengatan binatang berbisa pada malam itu.',
  },
  {
    id: 22,
    title: 'Shalawat kepada Nabi Muhammad ﷺ',
    shortTitle: 'Shalawat Nabi',
    category: 'Shalawat',
    periodScope: 'both',
    targetCount: 10,
    arabicPagi: 'اللَّهُمَّ صَلِّ وَسَلِّمْ عَلَىٰ نَبِيِّنَا مُحَمَّدٍ.',
    latinPagi: "Allaahumma shalli wa sallim 'alaa nabiyyinaa Muhammad.",
    translationPagi: 'Ya Allah, limpahkanlah shalawat dan salam kepada Nabi kami Muhammad.',
    reference: "HR. Ath-Thabrani dalam Al-Mu'jamul Kabir (Shahih At-Targhib no. 656)",
    virtue:
      "Barangsiapa bershalawat kepadaku 10 kali di waktu pagi dan 10 kali di waktu petang, maka ia akan mendapatkan syafa'atku pada hari Kiamat.",
  },
];

export function getDzikirItemsForPeriod(period: DzikirPeriod): DzikirItem[] {
  const items: DzikirItem[] = [];

  for (const item of DZIKIR_YAZID_JAWAS) {
    if (item.periodScope === 'both' || item.periodScope === period) {
      items.push(item);
    }
  }

  return items;
}

export interface DzikirPeriodText {
  title: string;
  shortTitle: string;
  arabic: string;
  latin: string;
  translation: string;
  countNote?: string;
}

export function getDzikirTextForPeriod(
  item: DzikirItem,
  period: DzikirPeriod,
): DzikirPeriodText {
  if (period === 'petang') {
    return {
      title: item.titlePetang ?? item.title,
      shortTitle: item.shortTitlePetang ?? item.shortTitle,
      arabic: item.arabicPetang ?? item.arabicPagi,
      latin: item.latinPetang ?? item.latinPagi,
      translation: item.translationPetang ?? item.translationPagi,
      countNote: item.countNotePetang ?? item.countNote,
    };
  }

  return {
    title: item.title,
    shortTitle: item.shortTitle,
    arabic: item.arabicPagi,
    latin: item.latinPagi,
    translation: item.translationPagi,
    countNote: item.countNote,
  };
}

export function isDzikirMilestone(current: number, target: number): boolean {
  if (current <= 0 || target <= 0) {
    return false;
  }

  if (current === target) {
    return true;
  }

  if (target >= 100 && (current === 33 || current === 66)) {
    return true;
  }

  return false;
}
