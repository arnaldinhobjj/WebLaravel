<details class="action-done">
    <summary class="link-btn">Mark done</summary>
    <form method="POST" action="{{ route('corrective-actions.done', $action) }}" class="action-done-form">
        @csrf
        <label class="field">
            <span>What was done</span>
            <input type="text" name="done_note" maxlength="300" required placeholder="Guard fitted, staff briefed…">
        </label>
        <button type="submit" class="btn btn-sm btn-primary"><x-icon name="check" :size="14" /> Done</button>
    </form>
</details>
