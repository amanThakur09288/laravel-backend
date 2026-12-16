
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Certificate - {{ $certificate->certificate_number }}</title>

    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 20px;
            background: #eef2f7;
            color: #172554;
            font-family: Georgia, "Times New Roman", serif;
        }

        .certificate {
            position: relative;
            width: 100%;
            max-width: 1100px;
            min-height: 700px;
            margin: auto;
            padding: 45px 65px;
            overflow: hidden;
            background: #fff;
            border: 12px solid #1e40af;
            outline: 2px solid #d4af37;
            outline-offset: -22px;
            text-align: center;
        }

        .top-brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            font-family: Arial, sans-serif;
        }

        .academy {
            color: #1e40af;
            font-size: 25px;
            font-weight: 800;
        }

        .company {
            color: #475569;
            font-size: 16px;
            font-weight: 700;
        }

        .eyebrow {
            margin-top: 55px;
            color: #64748b;
            font-family: Arial, sans-serif;
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 5px;
            text-transform: uppercase;
        }

        h1 {
            margin: 12px 0;
            color: #1e3a8a;
            font-size: 52px;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .intro {
            margin-top: 25px;
            color: #475569;
            font-size: 19px;
        }

        .student-name {
            display: inline-block;
            min-width: 450px;
            margin: 20px auto;
            padding-bottom: 10px;
            border-bottom: 2px solid #d4af37;
            color: #0f172a;
            font-size: 38px;
            font-weight: 700;
        }

        .course-text {
            margin: 15px 0;
            color: #475569;
            font-size: 18px;
        }

        .course-name {
            margin: 12px auto;
            max-width: 800px;
            color: #1e40af;
            font-size: 29px;
            font-weight: 700;
        }

        .details {
            margin-top: 35px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 25px;
            font-family: Arial, sans-serif;
        }

        .date-block,
        .signature {
            min-width: 190px;
            text-align: center;
            color: #334155;
            font-size: 13px;
        }

        .signature-line {
            width: 190px;
            margin: 0 auto 9px;
            border-top: 1px solid #334155;
        }

        .verification {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            font-family: Arial, sans-serif;
            font-size: 11px;
            color: #64748b;
        }

        .verification img {
            width: 95px;
            height: 95px;
        }

        .certificate-number {
            margin-top: 25px;
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #64748b;
        }

        .print-button {
            display: block;
            margin: 20px auto;
            padding: 12px 24px;
            border: 0;
            border-radius: 8px;
            background: #1e40af;
            color: white;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        @media print {
            body {
                padding: 0;
                background: white;
            }

            .certificate {
                max-width: none;
                min-height: 185mm;
                margin: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .print-button {
                display: none;
            }
        }

        @media (max-width: 700px) {
            .certificate {
                padding: 35px 20px;
            }

            .top-brand,
            .details {
                flex-wrap: wrap;
            }

            h1 {
                font-size: 34px;
            }

            .student-name {
                min-width: 0;
                font-size: 28px;
            }

            .course-name {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

    <button class="print-button" onclick="window.print()">
        Print / Save as PDF
    </button>

    <main class="certificate">

        <header class="top-brand">
            <div class="academy">
                LEARNING ACADEMY
            </div>

            <div class="company">
                NETWORX TECHNOLOGIES
            </div>
        </header>

        <div class="eyebrow">
            Certificate of Achievement
        </div>

        <h1>Certificate</h1>

        <p class="intro">
            This certificate is proudly presented to
        </p>

        <div class="student-name">
            {{ $certificate->user->name }}
        </div>

        <p class="course-text">
            For successfully completing the course
        </p>

        <div class="course-name">
            {{ $certificate->course->course_name }}
        </div>

        <p class="course-text">
            We recognize the dedication and effort demonstrated
            throughout the learning journey.
        </p>

        <section class="details">

            <div class="date-block">
                <div class="signature-line"></div>

                <strong>
                    {{ \Carbon\Carbon::parse($certificate->completion_date)->format('d M Y') }}
                </strong>

                <p>Completion Date</p>
            </div>

            <div class="verification">
                <img
                    src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data={{ urlencode($verificationUrl) }}"
                    alt="Certificate verification QR code"
                >

                <span>Scan to verify certificate</span>
            </div>

            <div class="signature">
                <div class="signature-line"></div>

                <strong>Authorized Signatory</strong>

                <p>Learning Academy</p>
            </div>

            <div class="date-block">
                <div class="signature-line"></div>

                <strong>
                    {{ \Carbon\Carbon::parse($certificate->issue_date)->format('d M Y') }}
                </strong>

                <p>Issue Date</p>
            </div>

        </section>

        <div class="certificate-number">
            Certificate Number:
            <strong>{{ $certificate->certificate_number }}</strong>
        </div>

    </main>

</body>
</html>
