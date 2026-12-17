<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $emailSubject }}</title></head>
<body style="margin:0;padding:24px;background:#f7f8fa;font:15px/1.55 Geist,-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#0e1116;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e4e7ec;border-radius:12px;padding:24px;">
        <p style="margin:0 0 16px;font-weight:600;color:#0e1116;">Fort Vale</p>
        <div>{!! nl2br(e($text)) !!}</div>
        @if ($link)
            <p style="margin:24px 0 0;"><a href="{{ $link }}" style="display:inline-block;padding:9px 16px;background:#c2410c;color:#ffffff;border-radius:8px;font-weight:600;text-decoration:none;">Open in Fort Vale</a></p>
        @endif
    </div>
</body>
</html>
