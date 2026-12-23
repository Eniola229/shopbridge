<table role="presentation" width="100%" cellpadding="0" cellspacing="0"
       style="margin:0 0 16px;background:#F7F8FB;border-left:3px solid #FF6B5B;border-radius:8px">
  <tr>
    <td style="padding:12px 16px;font-size:14px;color:#0F172A">
      @if (!empty($label))
        <strong style="display:block;font-size:12px;letter-spacing:.4px;color:#6B7280;text-transform:uppercase;margin-bottom:4px">
          {{ $label }}
        </strong>
      @endif
      {{ $slot ?? $text }}
    </td>
  </tr>
</table>