<?php

declare(strict_types=1);

namespace App\Support\Survei;

use App\Enums\Survei\SubUnsurCee;

final class CeeKuesioner
{
    /**
     * Instrumen Form 1A: 37 pertanyaan dalam 8 sub-unsur lingkungan pengendalian.
     *
     * @return list<array{nomor: int, nomor_sub_unsur: int, sub_unsur: string, pertanyaan: string}>
     */
    public static function items(): array
    {
        return [
            ['nomor' => 1, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'A', 'pertanyaan' => 'Pegawai mendapatkan pesan integritas & nilai etika secara rutin dari pimpinan instansi (Misalnya keteladanan, pesan moral dll).'],
            ['nomor' => 2, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'A', 'pertanyaan' => 'Pemda telah memiliki aturan perilaku (misalnya kode etik, pakta integritas, dan aturan perilaku pegawai) yang telah dikomunikasikan kepada seluruh pegawai.'],
            ['nomor' => 3, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'A', 'pertanyaan' => 'Telah terdapat fungsi khusus di dalam instansi yang melayani pengaduan masyarakat atas pelanggaran aturan perilaku/kode etik.'],
            ['nomor' => 4, 'nomor_sub_unsur' => 4, 'sub_unsur' => 'A', 'pertanyaan' => 'Pelanggaran aturan perilaku/kode etik telah ditindaklanjuti.'],
            ['nomor' => 5, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'B', 'pertanyaan' => 'Standar kompetensi setiap pegawai/posisi jabatan telah ditentukan.'],
            ['nomor' => 6, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'B', 'pertanyaan' => 'Pegawai yang kompeten telah secara tepat mengisi posisi/jabatan.'],
            ['nomor' => 7, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'B', 'pertanyaan' => 'Pemda telah memiliki dan menerapkan strategi peningkatan kompetensi pegawai.'],
            ['nomor' => 8, 'nomor_sub_unsur' => 4, 'sub_unsur' => 'B', 'pertanyaan' => 'Terdapat pelatihan terkait pengelolaan risiko, baik pelatihan khusus maupun pelatihan terintegrasi secara berkala.'],
            ['nomor' => 9, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'C', 'pertanyaan' => 'Pimpinan telah menetapkan kebijakan pengelolaan risiko yang memberikan kejelasan arah pengelolaan risiko.'],
            ['nomor' => 10, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'C', 'pertanyaan' => 'Pimpinan menerapkan pengelolaan risiko dan pengendalian dalam pelaksanaan tugas dan pengambilan keputusan.'],
            ['nomor' => 11, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'C', 'pertanyaan' => 'Pimpinan membangun komunikasi yang baik dengan anggota organisasi untuk berani mengungkapkan risiko dan secara terbuka menerima/menggali pelaporan risiko/masalah.'],
            ['nomor' => 12, 'nomor_sub_unsur' => 4, 'sub_unsur' => 'C', 'pertanyaan' => 'Gaya pimpinan dapat mendorong pegawai untuk meningkatkan kinerja.'],
            ['nomor' => 13, 'nomor_sub_unsur' => 5, 'sub_unsur' => 'C', 'pertanyaan' => 'Pimpinan menetapkan sasaran strategis yang selaras dengan visi dan misi Pemda.'],
            ['nomor' => 14, 'nomor_sub_unsur' => 6, 'sub_unsur' => 'C', 'pertanyaan' => 'Rencana/sasaran strategis pemda telah dijabarkan ke dalam sasaran OPD dan tingkat operasional OPD.'],
            ['nomor' => 15, 'nomor_sub_unsur' => 7, 'sub_unsur' => 'C', 'pertanyaan' => 'Rencana strategis dan rencana kerja pemda telah menyajikan informasi mengenai risiko.'],
            ['nomor' => 16, 'nomor_sub_unsur' => 8, 'sub_unsur' => 'C', 'pertanyaan' => 'Pimpinan berperan serta dan mengikutsertakan pejabat dan pegawai terkait dalam proses pengelolaan risiko.'],
            ['nomor' => 17, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'D', 'pertanyaan' => 'Setiap urusan telah dilaksanakan oleh OPD dan unit kerja yang tepat.'],
            ['nomor' => 18, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'D', 'pertanyaan' => 'Masing-masing pihak dalam organisasi telah memperoleh kejelasan dan memahami peran dan tanggung jawab masing-masing dalam pengelolaan risiko.'],
            ['nomor' => 19, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'D', 'pertanyaan' => 'Pegawai yang bertugas di OPD merupakan pegawai tetap dan bukan pegawai yang bersifat adhoc (sementara).'],
            ['nomor' => 20, 'nomor_sub_unsur' => 4, 'sub_unsur' => 'D', 'pertanyaan' => 'Adanya transparansi dan ketepatan waktu pelaporan pelaksanaan peran dan tanggung jawab masing-masing dalam pengelolaan risiko.'],
            ['nomor' => 21, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'E', 'pertanyaan' => 'Kriteria pendelegasian wewenang telah ditentukan dengan tepat.'],
            ['nomor' => 22, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'E', 'pertanyaan' => 'Pendelegasian wewenang dan tanggung jawab dilaksanakan secara tepat.'],
            ['nomor' => 23, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'E', 'pertanyaan' => 'Kewenangan direviu secara periodik.'],
            ['nomor' => 24, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'F', 'pertanyaan' => 'Pemda telah memiliki kebijakan dan prosedur pengelolaan SDM yang lengkap (sejak rekrutmen sampai dengan pemberhentian pegawai).'],
            ['nomor' => 25, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'F', 'pertanyaan' => 'Rekrutmen, retensi, mutasi, maupun promosi pemilihan SDM telah dilakukan dengan baik.'],
            ['nomor' => 26, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'F', 'pertanyaan' => 'Insentif pegawai telah sesuai dengan tanggung jawab dan kinerja.'],
            ['nomor' => 27, 'nomor_sub_unsur' => 4, 'sub_unsur' => 'F', 'pertanyaan' => 'Pemda telah menginternalisasi budaya sadar risiko.'],
            ['nomor' => 28, 'nomor_sub_unsur' => 5, 'sub_unsur' => 'F', 'pertanyaan' => 'Adanya pemberian reward dan/atau punishment atas pengelolaan risiko (Misalnya mempertimbangkan pertanggungjawaban pengelolaan risiko dalam penilaian kinerja).'],
            ['nomor' => 29, 'nomor_sub_unsur' => 6, 'sub_unsur' => 'F', 'pertanyaan' => 'Terdapat evaluasi kinerja pegawai, dan telah dipertimbangkan dalam perhitungan penghasilan.'],
            ['nomor' => 30, 'nomor_sub_unsur' => 7, 'sub_unsur' => 'F', 'pertanyaan' => 'Instansi telah mengalokasikan anggaran yang memadai untuk pengembangan SDM.'],
            ['nomor' => 31, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'G', 'pertanyaan' => 'Inspektorat Daerah melakukan reviu atas efisiensi/efektivitas pelaksanaan setiap urusan/program secara periodik.'],
            ['nomor' => 32, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'G', 'pertanyaan' => 'Inspektorat Daerah melakukan reviu atas kepatuhan hukum dan aturan lainnya.'],
            ['nomor' => 33, 'nomor_sub_unsur' => 3, 'sub_unsur' => 'G', 'pertanyaan' => 'Inspektorat Daerah memberikan layanan fasilitasi penerapan pengelolaan risiko dan penyelenggaraan SPIP.'],
            ['nomor' => 34, 'nomor_sub_unsur' => 4, 'sub_unsur' => 'G', 'pertanyaan' => 'APIP telah melaksanakan pengawasan berbasis risiko.'],
            ['nomor' => 35, 'nomor_sub_unsur' => 5, 'sub_unsur' => 'G', 'pertanyaan' => 'Temuan dan saran/rekomendasi pengawasan APIP telah ditindaklanjuti.'],
            ['nomor' => 36, 'nomor_sub_unsur' => 1, 'sub_unsur' => 'H', 'pertanyaan' => 'Hubungan kerja yang baik dengan instansi/organisasi lain yang memiliki keterkaitan operasional telah terbangun.'],
            ['nomor' => 37, 'nomor_sub_unsur' => 2, 'sub_unsur' => 'H', 'pertanyaan' => 'Hubungan kerja yang baik dengan instansi yang terkait atas fungsi pengawasan/pemeriksaan (inspektorat, BPKP, dan BPK) telah terbangun.'],
        ];
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{kode: string, label: string, questions: list<array{nomor: int, nomor_sub_unsur: int, sub_unsur: string, pertanyaan: string}>}>
     */
    public static function grouped(array $labels = []): array
    {
        $items = self::items();

        return array_map(
            static function (SubUnsurCee $subUnsur) use ($items, $labels): array {
                $questions = array_values(array_filter(
                    $items,
                    static fn (array $item): bool => $item['sub_unsur'] === $subUnsur->value
                ));

                return [
                    'kode' => $subUnsur->value,
                    'label' => $labels[$subUnsur->value] ?? $subUnsur->label(),
                    'questions' => $questions,
                ];
            },
            SubUnsurCee::cases()
        );
    }

    /**
     * @return array<string, list<int>>
     */
    public static function subUnsurQuestionNumbers(): array
    {
        $result = [];
        foreach (SubUnsurCee::cases() as $case) {
            $result[$case->value] = [];
        }

        foreach (self::items() as $item) {
            $result[$item['sub_unsur']][] = $item['nomor'];
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    public static function subUnsurByNomor(): array
    {
        $result = [];
        foreach (self::items() as $item) {
            $result[$item['nomor']] = $item['sub_unsur'];
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    public static function nomorList(): array
    {
        return array_map(static fn (array $item): int => $item['nomor'], self::items());
    }

    public static function totalQuestions(): int
    {
        return count(self::items());
    }
}
