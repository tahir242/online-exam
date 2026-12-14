<div class="grid gap-4 sm:grid-cols-2">
    <x-select name="options[existing]" label="When the username already exists" :options="['skip' => 'Skip the row', 'update' => 'Update the existing account']" value="skip" :required="true" />
    <x-select name="options[default_role]" label="Role when the Role column is empty" :options="$roles" value="student" :required="true" />
</div>
<x-checkbox name="options[send_welcome]" label="E-mail new users their username and a link to set their password" help="Requires e-mail to be configured under Settings → E-mail." />
