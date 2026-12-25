package chat.simplex.common.views

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import chat.simplex.common.model.*
import chat.simplex.common.platform.*
import chat.simplex.common.ui.theme.*
import chat.simplex.common.views.helpers.*
import chat.simplex.common.views.onboarding.OnboardingStage
import chat.simplex.common.views.usersettings.DeleteImageButton
import chat.simplex.common.views.usersettings.EditImageButton
import kotlinx.coroutines.launch
import java.net.URI

/** First local chat profile: no additional account, phone number or biography. */
@Composable
fun CarteTerrainJoinProfile(model: ChatModel) {
  val scope = rememberCoroutineScope()
  val sheet = rememberModalBottomSheetState(initialValue = ModalBottomSheetValue.Hidden)
  val chosenImage = rememberSaveable { mutableStateOf<URI?>(null) }
  val avatar = rememberSaveable { mutableStateOf<String?>(null) }
  val nickname = rememberSaveable { mutableStateOf("") }
  var submitting by remember { mutableStateOf(false) }
  var failed by remember { mutableStateOf(false) }
  val fr = java.util.Locale.getDefault().language == "fr"
  fun t(french: String, english: String) = if (fr) french else english
  val name = nickname.value.trim()
  val valid = name.isNotEmpty() && isValidDisplayName(name)
  ModalBottomSheetLayout(
    modifier = Modifier.imePadding(),
    sheetState = sheet,
    sheetShape = RoundedCornerShape(topStart = 18.dp, topEnd = 18.dp),
    scrimColor = Color.Black.copy(alpha = 0.12f),
    sheetContent = {
      GetImageBottomSheet(chosenImage,
        onImageChange = { bitmap -> avatar.value = resizeImageToStrSize(cropToSquare(bitmap), maxDataSize = 12500) },
        hideBottomSheet = { scope.launch { sheet.hide() } })
    }
  ) {
    Column(
      Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(24.dp),
      horizontalAlignment = Alignment.CenterHorizontally,
      verticalArrangement = Arrangement.spacedBy(16.dp)
    ) {
      Text(t("Ton profil de discussion", "Your chat profile"), style = MaterialTheme.typography.h5)
      Text(t("Choisis un pseudo. La photo est facultative.", "Choose a nickname. A photo is optional."))
      Box(contentAlignment = Alignment.TopEnd) {
        Box(contentAlignment = Alignment.Center) {
          ProfileImage(112.dp, image = avatar.value)
          EditImageButton { if (!submitting) scope.launch { sheet.show() } }
        }
        if (avatar.value != null && !submitting) DeleteImageButton { avatar.value = null }
      }
      OutlinedTextField(
        value = nickname.value,
        onValueChange = { nickname.value = it; failed = false },
        label = { Text(t("Pseudo", "Nickname")) },
        singleLine = true,
        enabled = !submitting,
        isError = name.isNotEmpty() && !valid,
        modifier = Modifier.fillMaxWidth()
      )
      if (failed) Text(t("Le profil n’a pas pu être créé. Réessaie.", "Could not create the profile. Try again."), color = MaterialTheme.colors.error)
      Button(
        enabled = valid && !submitting,
        modifier = Modifier.fillMaxWidth(),
        onClick = {
          submitting = true
          failed = false
          withBGApi {
            try {
              val user = model.currentUser.value ?: model.controller.apiCreateActiveUser(null, Profile(name, "", null, avatar.value))
              if (user == null) {
                failed = true
              } else {
                model.currentUser.value = user
                model.localUserCreated.value = true
                model.controller.appPrefs.privacyShowEncryption.set(false)
                // Keep the explicit network terms step; no consent is accepted silently.
                model.controller.appPrefs.onboardingStage.set(OnboardingStage.Step4_NetworkCommitments)
              }
            } finally {
              submitting = false
            }
          }
        }
      ) { Text(if (submitting) t("Préparation…", "Preparing…") else t("Continuer vers la discussion", "Continue to chat")) }
      Text(t("Le profil est conservé sur cet appareil. Aucun numéro de téléphone ni second compte n’est demandé.", "Your profile stays on this device. No phone number or second account is required."), style = MaterialTheme.typography.caption)
    }
  }
}
