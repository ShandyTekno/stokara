<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode Verifikasi STOKARA</title>
</head>
<body style="margin:0;padding:0;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f8fafc;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#1d4ed8;padding:24px 28px;">
                            <p style="margin:0;font-size:18px;font-weight:700;letter-spacing:0.02em;color:#ffffff;">
                                STOKARA
                            </p>
                            <p style="margin:4px 0 0;font-size:12px;color:#dbeafe;">
                                Verifikasi Pendaftaran Pemilik Toko
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">
                                Halo <strong>{{ $ownerName }}</strong>,
                            </p>
                            <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#475569;">
                                Gunakan kode verifikasi berikut untuk menyelesaikan pendaftaran toko
                                <strong style="color:#0f172a;">{{ $storeName }}</strong> di STOKARA:
                            </p>

                            <div style="background-color:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:18px 20px;text-align:center;margin:0 0 20px;">
                                <p style="margin:0 0 6px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.12em;color:#1d4ed8;">
                                    Kode Verifikasi (OTP)
                                </p>
                                <p style="margin:0;font-family:'Courier New',Courier,monospace;font-size:32px;font-weight:700;letter-spacing:0.28em;color:#0f172a;">
                                    {{ $otpCode }}
                                </p>
                            </div>

                            <p style="margin:0 0 12px;font-size:13px;line-height:1.6;color:#475569;">
                                Kode ini berlaku selama <strong>{{ $expiresMinutes }} menit</strong> dan hanya dapat digunakan satu kali.
                                Jangan bagikan kode ini kepada siapa pun.
                            </p>
                            <p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;">
                                Jika Anda tidak merasa mendaftarkan toko di STOKARA, abaikan email ini. Akun tidak akan dibuat tanpa memasukkan kode verifikasi di atas.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e2e8f0;padding:16px 28px;text-align:center;">
                            <p style="margin:0;font-size:12px;color:#64748b;">
                                STOKARA &middot; Kelola Stok, Kendalikan Bisnis.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
